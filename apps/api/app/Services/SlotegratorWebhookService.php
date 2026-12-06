<?php

namespace App\Services;

use App\Exceptions\LedgerOperationException;
use App\Exceptions\SlotegratorWebhookException;
use App\Jobs\ProjectSlotegratorTransactionToBetJob;
use App\Models\Currency;
use App\Models\LedgerEntry;
use App\Models\Provider;
use App\Models\SlotegratorNonce;
use App\Models\SlotegratorRollbackItem;
use App\Models\SlotegratorTransaction;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Support\Events\EventRecorder;
use App\Support\Events\EventType;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class SlotegratorWebhookService
{
    public function __construct(
        private readonly LedgerService $ledgerService,
        private readonly ExchangeRateService $exchangeRateService,
        private readonly EventRecorder $eventRecorder,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function handle(Request $request): array
    {
        $payload = $request->post();
        $action = strtolower((string) ($payload['action'] ?? ''));
        $headers = $this->extractHeaders($request);
        $config = $this->getProviderConfig();

        $this->validateSecurity(payload: $payload, headers: $headers, merchantId: (string) $config['merchant_id'], merchantKey: (string) $config['merchant_key']);

        return match ($action) {
            SlotegratorTransaction::ACTION_BALANCE => $this->handleBalance($payload),
            SlotegratorTransaction::ACTION_BET => $this->handleTransactionAction($payload, SlotegratorTransaction::ACTION_BET),
            SlotegratorTransaction::ACTION_WIN => $this->handleTransactionAction($payload, SlotegratorTransaction::ACTION_WIN),
            SlotegratorTransaction::ACTION_REFUND => $this->handleRefund($payload),
            SlotegratorTransaction::ACTION_ROLLBACK => $this->handleRollback($payload),
            default => throw SlotegratorWebhookException::internal('Unsupported action.'),
        };
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function handleBalance(array $payload): array
    {
        $validated = Validator::make($payload, [
            'action' => ['required', 'in:balance'],
            'player_id' => ['required', 'string', 'max:191'],
            'currency' => ['required', 'string', 'max:16'],
            'session_id' => ['nullable', 'string', 'max:191'],
        ])->validate();

        [$user, $currency, $wallet, $walletCurrency] = $this->resolveWalletContext(
            playerId: (string) $validated['player_id'],
            currencyCode: (string) $validated['currency'],
        );

        return [
            'balance' => $this->presentBalanceForPayloadCurrency(
                walletBalanceMinor: (int) $wallet->balance_minor,
                walletCurrency: $walletCurrency,
                payloadCurrency: $currency,
            ),
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function handleTransactionAction(array $payload, string $action): array
    {
        $validated = Validator::make($payload, [
            'action' => ['required', 'in:'.$action],
            'amount' => ['required'],
            'currency' => ['required', 'string', 'max:16'],
            'game_uuid' => ['required', 'string', 'max:191'],
            'player_id' => ['required', 'string', 'max:191'],
            'transaction_id' => ['required', 'string', 'max:191'],
            'session_id' => ['nullable', 'string', 'max:191'],
            'type' => ['required', 'string', 'max:64'],
            'round_id' => ['nullable', 'string', 'max:191'],
            'finished' => ['nullable'],
            'transaction_datetime' => ['nullable', 'string', 'max:64'],
            'casino_request_retry_count' => ['nullable', 'integer', 'min:0', 'max:33'],
        ])->validate();

        [$user, $currency, $wallet, $walletCurrency] = $this->resolveWalletContext(
            playerId: (string) $validated['player_id'],
            currencyCode: (string) $validated['currency'],
        );

        $payloadAmountMinor = $this->amountToMinor($validated['amount'], (int) $currency->precision);

        $webhookTransaction = $this->lockOrCreateTransaction(
            action: $action,
            providerTransactionId: (string) $validated['transaction_id'],
            payload: $payload,
            playerId: (string) $validated['player_id'],
            currencyCode: (string) $validated['currency'],
            amountMinor: $payloadAmountMinor,
            rawAmount: (string) $validated['amount'],
            gameUuid: (string) $validated['game_uuid'],
            sessionId: isset($validated['session_id']) ? (string) $validated['session_id'] : null,
            transactionType: (string) $validated['type'],
            roundId: isset($validated['round_id']) ? (string) $validated['round_id'] : null,
            betTransactionId: null,
        );

        if ($webhookTransaction->status === SlotegratorTransaction::STATUS_PROCESSED && is_array($webhookTransaction->response_payload)) {
            return $webhookTransaction->response_payload;
        }

        try {
            $pinnedFxContext = $action === SlotegratorTransaction::ACTION_WIN
                ? $this->pinnedFxContextForWin(
                    playerId: (string) $validated['player_id'],
                    roundId: isset($validated['round_id']) ? (string) $validated['round_id'] : null,
                )
                : null;

            [$ledgerAmountMinor, $fxContext] = $this->resolveLedgerAmountMinor(
                rawAmount: (string) $validated['amount'],
                payloadCurrency: $currency,
                walletCurrency: $walletCurrency,
                pinnedFxContext: $pinnedFxContext,
            );

            $ledgerResult = $action === SlotegratorTransaction::ACTION_BET
                ? $this->ledgerService->withdrawal(
                    userId: $user->id,
                    currencyId: $walletCurrency->id,
                    walletType: Wallet::TYPE_FUNDS,
                    amountMinor: $ledgerAmountMinor,
                    idempotencyKey: $this->idempotencyKey($action, (string) $validated['transaction_id']),
                    meta: $this->ledgerMeta($payload, $action, (string) $validated['transaction_id'], $fxContext),
                    transactionScope: Transaction::SCOPE_GAME,
                )
                : $this->ledgerService->deposit(
                    userId: $user->id,
                    currencyId: $walletCurrency->id,
                    walletType: Wallet::TYPE_FUNDS,
                    amountMinor: $ledgerAmountMinor,
                    idempotencyKey: $this->idempotencyKey($action, (string) $validated['transaction_id']),
                    meta: $this->ledgerMeta($payload, $action, (string) $validated['transaction_id'], $fxContext),
                    transactionScope: Transaction::SCOPE_GAME,
                );

            $this->persistFxContext($webhookTransaction, $fxContext);
        } catch (LedgerOperationException $exception) {
            if ($exception->errorCode() === LedgerOperationException::INSUFFICIENT_FUNDS) {
                $this->failTransaction($webhookTransaction, SlotegratorWebhookException::INSUFFICIENT_FUNDS, 'Not enough money to continue playing');

                throw SlotegratorWebhookException::insufficientFunds();
            }

            $this->failTransaction($webhookTransaction, SlotegratorWebhookException::INTERNAL_ERROR, $exception->getMessage());

            throw SlotegratorWebhookException::internal('');
        } catch (Throwable $exception) {
            $this->failTransaction($webhookTransaction, SlotegratorWebhookException::INTERNAL_ERROR, $exception->getMessage());
            $this->reportFailure($action, $payload, $exception, SlotegratorWebhookException::INTERNAL_ERROR);

            throw SlotegratorWebhookException::internal('');
        }

        $response = [
            'balance' => $this->presentBalanceForPayloadCurrency(
                walletBalanceMinor: (int) $ledgerResult['balance_after_minor'],
                walletCurrency: $walletCurrency,
                payloadCurrency: $currency,
            ),
            'transaction_id' => $this->integratorTransactionId((int) $ledgerResult['transaction']->id),
        ];

        $this->completeTransaction($webhookTransaction, $ledgerResult['transaction'], $ledgerResult['entry'], $response);
        $this->resolvePendingReferences((string) $validated['transaction_id']);

        return $response;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function handleRefund(array $payload): array
    {
        $validated = Validator::make($payload, [
            'action' => ['required', 'in:refund'],
            'amount' => ['required'],
            'currency' => ['required', 'string', 'max:16'],
            'game_uuid' => ['required', 'string', 'max:191'],
            'player_id' => ['required', 'string', 'max:191'],
            'transaction_id' => ['required', 'string', 'max:191'],
            'bet_transaction_id' => ['required', 'string', 'max:191'],
            'session_id' => ['nullable', 'string', 'max:191'],
            'type' => ['nullable', 'string', 'max:64'],
            'round_id' => ['nullable', 'string', 'max:191'],
            'finished' => ['nullable'],
            'transaction_datetime' => ['nullable', 'string', 'max:64'],
            'casino_request_retry_count' => ['nullable', 'integer', 'min:0', 'max:33'],
        ])->validate();

        [$user, $currency, $wallet, $walletCurrency] = $this->resolveWalletContext(
            playerId: (string) $validated['player_id'],
            currencyCode: (string) $validated['currency'],
        );

        $payloadAmountMinor = $this->amountToMinor($validated['amount'], (int) $currency->precision);
        $webhookTransaction = $this->lockOrCreateTransaction(
            action: SlotegratorTransaction::ACTION_REFUND,
            providerTransactionId: (string) $validated['transaction_id'],
            payload: $payload,
            playerId: (string) $validated['player_id'],
            currencyCode: (string) $validated['currency'],
            amountMinor: $payloadAmountMinor,
            rawAmount: (string) $validated['amount'],
            gameUuid: (string) $validated['game_uuid'],
            sessionId: isset($validated['session_id']) ? (string) $validated['session_id'] : null,
            transactionType: isset($validated['type']) ? (string) $validated['type'] : null,
            roundId: isset($validated['round_id']) ? (string) $validated['round_id'] : null,
            betTransactionId: (string) $validated['bet_transaction_id'],
        );

        if ($webhookTransaction->status === SlotegratorTransaction::STATUS_PROCESSED && is_array($webhookTransaction->response_payload)) {
            return $webhookTransaction->response_payload;
        }

        $existingRefund = SlotegratorTransaction::query()
            ->where('action', SlotegratorTransaction::ACTION_REFUND)
            ->where('bet_transaction_id', (string) $validated['bet_transaction_id'])
            ->where('id', '!=', $webhookTransaction->id)
            ->where('status', SlotegratorTransaction::STATUS_PROCESSED)
            ->orderBy('id')
            ->first();

        if ($existingRefund && is_array($existingRefund->response_payload)) {
            $this->mirrorProcessedTransaction($webhookTransaction, $existingRefund);

            return $existingRefund->response_payload;
        }

        $originalBet = SlotegratorTransaction::query()
            ->where('provider_transaction_id', (string) $validated['bet_transaction_id'])
            ->where('action', SlotegratorTransaction::ACTION_BET)
            ->first();

        if ($originalBet === null || $originalBet->status !== SlotegratorTransaction::STATUS_PROCESSED) {
            $balanceResponse = [
                'balance' => $this->presentBalanceForPayloadCurrency(
                    walletBalanceMinor: (int) $wallet->balance_minor,
                    walletCurrency: $walletCurrency,
                    payloadCurrency: $currency,
                ),
                'transaction_id' => $this->integratorWebhookId('refund', $webhookTransaction->id),
            ];

            $webhookTransaction->forceFill([
                'integrator_transaction_id' => $balanceResponse['transaction_id'],
                'status' => SlotegratorTransaction::STATUS_PENDING_RESOLUTION,
                'response_payload' => $balanceResponse,
                'processed_at' => now(),
            ])->save();

            $this->dispatchBetProjectionJob($webhookTransaction);

            return $balanceResponse;
        }

        try {
            [$ledgerAmountMinor, $fxContext] = $this->resolveLedgerAmountMinor(
                rawAmount: (string) $validated['amount'],
                payloadCurrency: $currency,
                walletCurrency: $walletCurrency,
                pinnedFxContext: $this->extractPinnedFxContext($originalBet),
            );

            $ledgerResult = $this->ledgerService->deposit(
                userId: $user->id,
                currencyId: $walletCurrency->id,
                walletType: Wallet::TYPE_FUNDS,
                amountMinor: $ledgerAmountMinor,
                idempotencyKey: $this->idempotencyKey(SlotegratorTransaction::ACTION_REFUND, (string) $validated['transaction_id']),
                meta: $this->ledgerMeta($payload, SlotegratorTransaction::ACTION_REFUND, (string) $validated['transaction_id']) + [
                    'refund_bet_transaction_id' => (string) $validated['bet_transaction_id'],
                ] + $fxContext,
                transactionScope: Transaction::SCOPE_GAME,
            );

            $this->persistFxContext($webhookTransaction, $fxContext);
        } catch (Throwable $exception) {
            $this->failTransaction($webhookTransaction, SlotegratorWebhookException::INTERNAL_ERROR, $exception->getMessage());
            $this->reportFailure('refund', $payload, $exception, SlotegratorWebhookException::INTERNAL_ERROR);

            throw SlotegratorWebhookException::internal('');
        }

        $response = [
            'balance' => $this->presentBalanceForPayloadCurrency(
                walletBalanceMinor: (int) $ledgerResult['balance_after_minor'],
                walletCurrency: $walletCurrency,
                payloadCurrency: $currency,
            ),
            'transaction_id' => $this->integratorTransactionId((int) $ledgerResult['transaction']->id),
        ];

        $this->completeTransaction($webhookTransaction, $ledgerResult['transaction'], $ledgerResult['entry'], $response);
        $this->resolvePendingReferences((string) $validated['transaction_id']);

        return $response;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function handleRollback(array $payload): array
    {
        $validated = Validator::make($payload, [
            'action' => ['required', 'in:rollback'],
            'currency' => ['required', 'string', 'max:16'],
            'game_uuid' => ['required', 'string', 'max:191'],
            'player_id' => ['required', 'string', 'max:191'],
            'transaction_id' => ['required', 'string', 'max:191'],
            'session_id' => ['nullable', 'string', 'max:191'],
            'type' => ['required', 'in:rollback'],
            'provider_round_id' => ['nullable', 'string', 'max:191'],
            'round_id' => ['nullable', 'string', 'max:191'],
            'rollback_transactions' => ['required', 'array', 'min:1'],
            'rollback_transactions.*.action' => ['required', 'string', 'max:32'],
            'rollback_transactions.*.amount' => ['required'],
            'rollback_transactions.*.transaction_id' => ['required', 'string', 'max:191'],
            'rollback_transactions.*.type' => ['nullable', 'string', 'max:64'],
            'transaction_datetime' => ['nullable', 'string', 'max:64'],
            'casino_request_retry_count' => ['nullable', 'integer', 'min:0', 'max:33'],
        ])->validate();

        [$user, $currency, $wallet, $walletCurrency] = $this->resolveWalletContext(
            playerId: (string) $validated['player_id'],
            currencyCode: (string) $validated['currency'],
        );

        $parent = $this->lockOrCreateTransaction(
            action: SlotegratorTransaction::ACTION_ROLLBACK,
            providerTransactionId: (string) $validated['transaction_id'],
            payload: $payload,
            playerId: (string) $validated['player_id'],
            currencyCode: (string) $validated['currency'],
            amountMinor: null,
            rawAmount: null,
            gameUuid: (string) $validated['game_uuid'],
            sessionId: isset($validated['session_id']) ? (string) $validated['session_id'] : null,
            transactionType: 'rollback',
            roundId: isset($validated['provider_round_id'])
                ? (string) $validated['provider_round_id']
                : (isset($validated['round_id']) ? (string) $validated['round_id'] : null),
            betTransactionId: null,
        );

        if ($parent->status === SlotegratorTransaction::STATUS_PROCESSED && is_array($parent->response_payload)) {
            return $parent->response_payload;
        }

        $rollbackIds = [];

        foreach ($validated['rollback_transactions'] as $item) {
            $itemPayloadAmountMinor = $this->amountToMinor($item['amount'], (int) $currency->precision);

            $rollbackItem = SlotegratorRollbackItem::query()->firstOrCreate(
                [
                    'slotegrator_webhook_transaction_id' => $parent->id,
                    'provider_transaction_id' => (string) $item['transaction_id'],
                ],
                [
                    'action' => (string) $item['action'],
                    'transaction_type' => isset($item['type']) ? (string) $item['type'] : null,
                    'raw_amount' => (string) $item['amount'],
                    'amount_minor' => $itemPayloadAmountMinor,
                    'status' => SlotegratorRollbackItem::STATUS_PROCESSING,
                    'payload' => $item,
                ]
            );

            if ($rollbackItem->status === SlotegratorRollbackItem::STATUS_PROCESSED && $rollbackItem->integrator_transaction_id !== null) {
                $rollbackIds[] = $rollbackItem->integrator_transaction_id;

                continue;
            }

            $originalTransaction = SlotegratorTransaction::query()
                ->where('provider_transaction_id', (string) $item['transaction_id'])
                ->first();

            if ($originalTransaction === null) {
                $rollbackItem->forceFill([
                    'status' => SlotegratorRollbackItem::STATUS_PENDING_RESOLUTION,
                    'integrator_transaction_id' => $this->integratorWebhookId('rollback-item', $rollbackItem->id),
                    'processed_at' => now(),
                ])->save();

                $rollbackIds[] = (string) $rollbackItem->integrator_transaction_id;

                continue;
            }

            $existingProcessedItem = SlotegratorRollbackItem::query()
                ->where('provider_transaction_id', (string) $item['transaction_id'])
                ->where('status', SlotegratorRollbackItem::STATUS_PROCESSED)
                ->where('id', '!=', $rollbackItem->id)
                ->first();

            if ($existingProcessedItem && $existingProcessedItem->integrator_transaction_id !== null) {
                $rollbackItem->forceFill([
                    'status' => SlotegratorRollbackItem::STATUS_PROCESSED,
                    'integrator_transaction_id' => $existingProcessedItem->integrator_transaction_id,
                    'ledger_entry_id' => $existingProcessedItem->ledger_entry_id,
                    'processed_at' => now(),
                ])->save();

                $rollbackIds[] = (string) $rollbackItem->integrator_transaction_id;

                continue;
            }

            $itemFxContext = $this->extractPinnedFxContext($originalTransaction);

            try {
                [$itemLedgerAmountMinor, $normalizedFxContext] = $this->resolveLedgerAmountMinor(
                    rawAmount: (string) $item['amount'],
                    payloadCurrency: $currency,
                    walletCurrency: $walletCurrency,
                    pinnedFxContext: $itemFxContext,
                );

                $ledgerResult = $this->applyRollbackItem(
                    userId: $user->id,
                    currencyId: $walletCurrency->id,
                    item: $item,
                    amountMinor: $itemLedgerAmountMinor,
                    fxContext: $normalizedFxContext,
                );
            } catch (LedgerOperationException $exception) {
                $rollbackItem->forceFill([
                    'status' => SlotegratorRollbackItem::STATUS_FAILED,
                    'processed_at' => now(),
                ])->save();

                throw $exception->errorCode() === LedgerOperationException::INSUFFICIENT_FUNDS
                    ? SlotegratorWebhookException::insufficientFunds()
                    : SlotegratorWebhookException::internal('');
            } catch (Throwable $exception) {
                $rollbackItem->forceFill([
                    'status' => SlotegratorRollbackItem::STATUS_FAILED,
                    'processed_at' => now(),
                ])->save();
                $this->reportFailure('rollback', $payload, $exception, SlotegratorWebhookException::INTERNAL_ERROR);

                throw SlotegratorWebhookException::internal('');
            }

            $rollbackItem->forceFill([
                'status' => SlotegratorRollbackItem::STATUS_PROCESSED,
                'ledger_entry_id' => (int) $ledgerResult['entry']->id,
                'integrator_transaction_id' => $this->integratorTransactionId((int) $ledgerResult['transaction']->id),
                'processed_at' => now(),
            ])->save();

            $rollbackIds[] = (string) $rollbackItem->integrator_transaction_id;
        }

        $currentWallet = $wallet->fresh();
        $response = [
            'balance' => $this->presentBalanceForPayloadCurrency(
                walletBalanceMinor: (int) $currentWallet->balance_minor,
                walletCurrency: $walletCurrency,
                payloadCurrency: $currency,
            ),
            'transaction_id' => $this->integratorWebhookId('rollback', $parent->id),
            'rollback_transactions' => array_values($rollbackIds),
        ];

        $parent->forceFill([
            'integrator_transaction_id' => $response['transaction_id'],
            'status' => SlotegratorTransaction::STATUS_PROCESSED,
            'response_payload' => $response,
            'processed_at' => now(),
        ])->save();

        $this->dispatchBetProjectionJob($parent);

        return $response;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, string>
     */
    private function extractHeaders(Request $request): array
    {
        return [
            'X-Merchant-Id' => (string) $request->header('X-Merchant-Id', ''),
            'X-Timestamp' => (string) $request->header('X-Timestamp', ''),
            'X-Nonce' => (string) $request->header('X-Nonce', ''),
            'X-Sign' => (string) $request->header('X-Sign', ''),
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, string> $headers
     */
    private function validateSecurity(array $payload, array $headers, string $merchantId, string $merchantKey): void
    {
        foreach (['X-Merchant-Id', 'X-Timestamp', 'X-Nonce', 'X-Sign'] as $requiredHeader) {
            if (($headers[$requiredHeader] ?? '') === '') {
                throw SlotegratorWebhookException::internal('Missing auth header.');
            }
        }

        if (! hash_equals($merchantId, $headers['X-Merchant-Id'])) {
            throw SlotegratorWebhookException::internal('Invalid merchant id.');
        }

        $timestamp = (int) $headers['X-Timestamp'];
        if ($timestamp <= 0 || abs(now()->timestamp - $timestamp) > 30) {
            throw SlotegratorWebhookException::internal('Expired request timestamp.');
        }

        $mergedParams = array_merge($payload, Arr::except($headers, ['X-Sign']));
        ksort($mergedParams);
        $hashString = http_build_query($mergedParams);
        $expectedSign = hash_hmac('sha1', $hashString, $merchantKey);

        if (! hash_equals($expectedSign, $headers['X-Sign'])) {
            throw SlotegratorWebhookException::internal('Invalid sign.');
        }

        try {
            SlotegratorNonce::query()->create([
                'merchant_id' => $headers['X-Merchant-Id'],
                'nonce' => $headers['X-Nonce'],
                'action' => isset($payload['action']) ? (string) $payload['action'] : null,
                'received_at' => now(),
            ]);
        } catch (QueryException $exception) {
            throw SlotegratorWebhookException::internal('Duplicated nonce.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function getProviderConfig(): array
    {
        $provider = Provider::query()
            ->where('slug', 'slotegrator')
            ->where('type', Provider::TYPE_GAME)
            ->where('is_active', true)
            ->first();

        if (! $provider || ! is_array($provider->config) || ! is_array($provider->config['slotegrator'] ?? null)) {
            throw SlotegratorWebhookException::internal('Slotegrator provider config is not available.');
        }

        $config = $provider->config['slotegrator'];

        if (! isset($config['merchant_id'], $config['merchant_key'])) {
            throw SlotegratorWebhookException::internal('Slotegrator merchant credentials are missing.');
        }

        return $config;
    }

    /**
    * @return array{0: User, 1: Currency, 2: Wallet, 3: Currency}
     */
    private function resolveWalletContext(string $playerId, string $currencyCode): array
    {
        if (! ctype_digit($playerId)) {
            throw SlotegratorWebhookException::internal('Player not found.');
        }

        $user = User::query()->find((int) $playerId);
        if (! $user) {
            throw SlotegratorWebhookException::internal('Player not found.');
        }

        $currency = Currency::query()->where('code', strtoupper($currencyCode))->first();
        if (! $currency) {
            throw SlotegratorWebhookException::internal('Currency not found.');
        }

        $wallet = $user->selectedWallet()->with('currency')->first();

        if (! $wallet || (int) $wallet->user_id !== (int) $user->id || $wallet->type !== Wallet::TYPE_FUNDS) {
            throw SlotegratorWebhookException::internal('Wallet not found.');
        }

        $walletCurrency = $wallet->currency;
        if (! $walletCurrency) {
            throw SlotegratorWebhookException::internal('Wallet currency not found.');
        }

        return [$user, $currency, $wallet, $walletCurrency];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function ledgerMeta(array $payload, string $action, string $providerTransactionId, array $extraMeta = []): array
    {
        return [
            'provider' => 'slotegrator',
            'external_tx_id' => $providerTransactionId,
            'slotegrator_action' => $action,
            'game_uuid' => isset($payload['game_uuid']) ? (string) $payload['game_uuid'] : null,
            'session_id' => isset($payload['session_id']) ? (string) $payload['session_id'] : null,
            'round_id' => isset($payload['provider_round_id'])
                ? (string) $payload['provider_round_id']
                : (isset($payload['round_id']) ? (string) $payload['round_id'] : null),
        ] + $extraMeta;
    }

    private function idempotencyKey(string $action, string $providerTransactionId): string
    {
        return sprintf('slotegrator:%s:%s', $action, $providerTransactionId);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function lockOrCreateTransaction(
        string $action,
        string $providerTransactionId,
        array $payload,
        string $playerId,
        string $currencyCode,
        ?int $amountMinor,
        ?string $rawAmount,
        ?string $gameUuid,
        ?string $sessionId,
        ?string $transactionType,
        ?string $roundId,
        ?string $betTransactionId,
    ): SlotegratorTransaction {
        $createAttributes = [
            'action' => $action,
            'provider_transaction_id' => $providerTransactionId,
            'bet_transaction_id' => $betTransactionId,
            'player_id' => $playerId,
            'currency_code' => strtoupper($currencyCode),
            'game_uuid' => $gameUuid,
            'session_id' => $sessionId,
            'round_id' => $roundId,
            'transaction_type' => $transactionType,
            'raw_amount' => $rawAmount,
            'amount_minor' => $amountMinor,
            'status' => SlotegratorTransaction::STATUS_PROCESSING,
            'request_payload' => $payload,
        ];

        return DB::connection('slotegrator')->transaction(function () use (
            $providerTransactionId,
            $payload,
            $createAttributes,
        ): SlotegratorTransaction {
            $transaction = SlotegratorTransaction::query()
                ->where('provider_transaction_id', $providerTransactionId)
                ->lockForUpdate()
                ->first();

            if (! $transaction) {
                return $this->createWebhookTransaction($createAttributes);
            }

            $this->updateWebhookTransactionRequest($transaction, $payload);

            return $transaction->fresh();
        }, 3);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createWebhookTransaction(array $attributes): SlotegratorTransaction
    {
        return SlotegratorTransaction::query()->create($attributes);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function updateWebhookTransactionRequest(SlotegratorTransaction $transaction, array $payload): void
    {
        $transaction->forceFill([
            'request_payload' => $payload,
            'status' => $transaction->status === SlotegratorTransaction::STATUS_PROCESSED
                ? $transaction->status
                : SlotegratorTransaction::STATUS_PROCESSING,
        ])->save();
    }

    /**
     * @param array<string, mixed> $response
     */
    private function completeTransaction(
        SlotegratorTransaction $webhookTransaction,
        Transaction $transaction,
        LedgerEntry $entry,
        array $response,
    ): void {
        $webhookTransaction->forceFill([
            'ledger_entry_id' => $entry->id,
            'integrator_transaction_id' => $response['transaction_id'],
            'status' => SlotegratorTransaction::STATUS_PROCESSED,
            'response_payload' => $response,
            'processed_at' => now(),
            'error_code' => null,
            'error_description' => null,
        ])->save();

        $this->eventRecorder->record(EventType::slotegratorProcessed($webhookTransaction->action), [
            'user_id' => $this->normalizePlayerId($webhookTransaction->player_id),
            'provider_name' => 'slotegrator',
            'source' => 'slotegrator_webhook',
            'event_details' => [
                'action' => $webhookTransaction->action,
                'provider_transaction_id' => $webhookTransaction->provider_transaction_id,
                'ledger_entry_id' => $entry->id,
                'integrator_transaction_id' => $response['transaction_id'] ?? null,
                'session_id' => $webhookTransaction->session_id,
                'round_id' => $webhookTransaction->round_id,
                'game_uuid' => $webhookTransaction->game_uuid,
            ],
        ]);

        $this->dispatchBetProjectionJob($webhookTransaction);
    }

    private function failTransaction(SlotegratorTransaction $transaction, string $errorCode, string $description): void
    {
        $transaction->forceFill([
            'status' => SlotegratorTransaction::STATUS_FAILED,
            'error_code' => $errorCode,
            'error_description' => $description,
            'processed_at' => now(),
        ])->save();

        $this->eventRecorder->record(EventType::slotegratorFailed($transaction->action), [
            'user_id' => $this->normalizePlayerId($transaction->player_id),
            'error_code' => $errorCode,
            'provider_name' => 'slotegrator',
            'source' => 'slotegrator_webhook',
            'event_details' => [
                'action' => $transaction->action,
                'provider_transaction_id' => $transaction->provider_transaction_id,
                'session_id' => $transaction->session_id,
                'round_id' => $transaction->round_id,
                'game_uuid' => $transaction->game_uuid,
                'description' => $description,
            ],
        ]);
    }

    private function mirrorProcessedTransaction(
        SlotegratorTransaction $target,
        SlotegratorTransaction $source,
    ): void {
        $target->forceFill([
            'ledger_entry_id' => $source->ledger_entry_id,
            'integrator_transaction_id' => $source->integrator_transaction_id,
            'status' => SlotegratorTransaction::STATUS_PROCESSED,
            'response_payload' => $source->response_payload,
            'processed_at' => now(),
        ])->save();

        $this->dispatchBetProjectionJob($target);
    }

    private function dispatchBetProjectionJob(SlotegratorTransaction $transaction): void
    {
        if ($transaction->id === null) {
            return;
        }

        ProjectSlotegratorTransactionToBetJob::dispatch((int) $transaction->id)
            ->onQueue('slotegrator-transactions');
    }

    private function minorToDecimal(int $amountMinor, int $precision): float
    {
        return round($amountMinor / (10 ** $precision), $precision);
    }

    private function amountToMinor(mixed $rawAmount, int $precision): int
    {
        $amount = trim((string) $rawAmount);
        if ($amount === '' || ! preg_match('/^\d+(?:\.\d+)?$/', $amount)) {
            throw SlotegratorWebhookException::internal('Invalid amount format.');
        }

        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');

        if (strlen($fraction) > $precision) {
            throw SlotegratorWebhookException::internal('Invalid amount precision.');
        }

        $fractionMinor = (int) str_pad($fraction, $precision, '0');

        return ((int) $whole * (10 ** $precision)) + $fractionMinor;
    }

    private function integratorTransactionId(int $transactionId): string
    {
        return sprintf('wallet-tx:%d', $transactionId);
    }

    private function integratorWebhookId(string $prefix, int $id): string
    {
        return sprintf('slotegrator-%s:%d', $prefix, $id);
    }

    /**
     * @param array<string, mixed> $item
     * @return array{transaction: Transaction, entry: LedgerEntry, balance_after_minor: int, idempotent_replay: bool}
     */
    private function applyRollbackItem(int $userId, int $currencyId, array $item, int $amountMinor, array $fxContext = []): array
    {
        $action = (string) $item['action'];
        $providerTransactionId = (string) $item['transaction_id'];
        $idempotencyKey = $this->idempotencyKey('rollback:'.$action, $providerTransactionId);

        return match ($action) {
            SlotegratorTransaction::ACTION_BET => $this->ledgerService->deposit(
                userId: $userId,
                currencyId: $currencyId,
                walletType: Wallet::TYPE_FUNDS,
                amountMinor: $amountMinor,
                idempotencyKey: $idempotencyKey,
                meta: [
                    'provider' => 'slotegrator',
                    'external_tx_id' => sprintf('rollback:%s', $providerTransactionId),
                ] + $fxContext,
                transactionScope: Transaction::SCOPE_GAME,
            ),
            SlotegratorTransaction::ACTION_WIN,
            SlotegratorTransaction::ACTION_REFUND => $this->ledgerService->withdrawal(
                userId: $userId,
                currencyId: $currencyId,
                walletType: Wallet::TYPE_FUNDS,
                amountMinor: $amountMinor,
                idempotencyKey: $idempotencyKey,
                meta: [
                    'provider' => 'slotegrator',
                    'external_tx_id' => sprintf('rollback:%s', $providerTransactionId),
                ] + $fxContext,
                transactionScope: Transaction::SCOPE_GAME,
            ),
            default => throw new RuntimeException('Unsupported rollback action.'),
        };
    }

    private function presentBalanceForPayloadCurrency(int $walletBalanceMinor, Currency $walletCurrency, Currency $payloadCurrency): float
    {
        if (strtoupper((string) $walletCurrency->code) === strtoupper((string) $payloadCurrency->code)) {
            return $this->minorToDecimal($walletBalanceMinor, (int) $payloadCurrency->precision);
        }

        $walletAmount = $this->minorToDecimal($walletBalanceMinor, (int) $walletCurrency->precision);

        try {
            return (float) $this->exchangeRateService->getCurrencyValue(
                fromCode: (string) $walletCurrency->code,
                toCode: (string) $payloadCurrency->code,
                amount: (string) $walletAmount,
            );
        } catch (Throwable) {
            throw SlotegratorWebhookException::internal('Exchange rate not found.');
        }
    }

    /**
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function resolveLedgerAmountMinor(
        string $rawAmount,
        Currency $payloadCurrency,
        Currency $walletCurrency,
        ?array $pinnedFxContext,
    ): array {
        $payloadAmountMinor = $this->amountToMinor($rawAmount, (int) $payloadCurrency->precision);

        if (strtoupper((string) $payloadCurrency->code) === strtoupper((string) $walletCurrency->code)) {
            return [$payloadAmountMinor, []];
        }

        $rate = $this->resolveFxRate(
            payloadCurrencyCode: (string) $payloadCurrency->code,
            walletCurrencyCode: (string) $walletCurrency->code,
            pinnedFxContext: $pinnedFxContext,
        );

        $payloadAmountDecimal = $this->minorToDecimal($payloadAmountMinor, (int) $payloadCurrency->precision);
        $walletAmountDecimal = round($payloadAmountDecimal * (float) $rate, (int) $walletCurrency->precision);
        $walletAmount = number_format($walletAmountDecimal, (int) $walletCurrency->precision, '.', '');

        return [
            $this->amountToMinor($walletAmount, (int) $walletCurrency->precision),
            [
                'fx_from_currency' => strtoupper((string) $payloadCurrency->code),
                'fx_to_currency' => strtoupper((string) $walletCurrency->code),
                'fx_rate' => $rate,
                'fx_pinned' => $pinnedFxContext !== null,
                'fx_source' => 'exchange_rates',
            ],
        ];
    }

    private function resolveFxRate(string $payloadCurrencyCode, string $walletCurrencyCode, ?array $pinnedFxContext): string
    {
        $payloadCode = strtoupper($payloadCurrencyCode);
        $walletCode = strtoupper($walletCurrencyCode);

        if ($pinnedFxContext !== null) {
            $pinnedFrom = strtoupper((string) ($pinnedFxContext['fx_from_currency'] ?? ''));
            $pinnedTo = strtoupper((string) ($pinnedFxContext['fx_to_currency'] ?? ''));
            $pinnedRate = (string) ($pinnedFxContext['fx_rate'] ?? '');

            if ($pinnedFrom === $payloadCode && $pinnedTo === $walletCode && is_numeric($pinnedRate) && (float) $pinnedRate > 0) {
                return $pinnedRate;
            }
        }

        $rate = $this->exchangeRateService->getLatestRate($payloadCode, $walletCode);
        if ($rate === null || ! is_numeric($rate) || (float) $rate <= 0) {
            throw SlotegratorWebhookException::internal('Exchange rate not found.');
        }

        return $rate;
    }

    private function persistFxContext(SlotegratorTransaction $transaction, array $fxContext): void
    {
        if ($fxContext === []) {
            return;
        }

        $requestPayload = is_array($transaction->request_payload) ? $transaction->request_payload : [];
        $requestPayload['_fx'] = $fxContext;

        $transaction->forceFill([
            'request_payload' => $requestPayload,
        ])->save();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function extractPinnedFxContext(?SlotegratorTransaction $transaction): ?array
    {
        if (! $transaction || ! is_array($transaction->request_payload)) {
            return null;
        }

        $fxContext = $transaction->request_payload['_fx'] ?? null;

        return is_array($fxContext) ? $fxContext : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function pinnedFxContextForWin(string $playerId, ?string $roundId): ?array
    {
        if ($roundId === null || $roundId === '') {
            return null;
        }

        $betTransaction = SlotegratorTransaction::query()
            ->where('action', SlotegratorTransaction::ACTION_BET)
            ->where('status', SlotegratorTransaction::STATUS_PROCESSED)
            ->where('player_id', $playerId)
            ->where('round_id', $roundId)
            ->orderByDesc('id')
            ->first();

        return $this->extractPinnedFxContext($betTransaction);
    }

    private function resolvePendingReferences(string $providerTransactionId): void
    {
        $pendingRefunds = SlotegratorTransaction::query()
            ->where('action', SlotegratorTransaction::ACTION_REFUND)
            ->where('bet_transaction_id', $providerTransactionId)
            ->where('status', SlotegratorTransaction::STATUS_PENDING_RESOLUTION)
            ->get();

        foreach ($pendingRefunds as $refund) {
            if ($refund->provider_transaction_id === null || ! is_array($refund->request_payload)) {
                continue;
            }

            try {
                $this->handleRefund($refund->request_payload);
            } catch (Throwable) {
                // Keep pending item for manual reconciliation if deferred replay still fails.
            }
        }

        $pendingRollbackItems = SlotegratorRollbackItem::query()
            ->where('provider_transaction_id', $providerTransactionId)
            ->where('status', SlotegratorRollbackItem::STATUS_PENDING_RESOLUTION)
            ->get();

        foreach ($pendingRollbackItems as $rollbackItem) {
            $parent = $rollbackItem->parentTransaction;
            if (! $parent || ! is_array($parent->request_payload)) {
                continue;
            }

            try {
                $this->handleRollback($parent->request_payload);
            } catch (Throwable) {
                // Keep pending item for manual reconciliation if deferred replay still fails.
            }
        }
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function reportFailure(string $action, array $payload, Throwable $exception, string $errorCode): void
    {
        $incidentId = (string) Str::uuid();
        $context = [
            'incident_id' => $incidentId,
            'provider' => 'slotegrator',
            'action' => $action,
            'error_code' => $errorCode,
            'player_id' => $payload['player_id'] ?? null,
            'game_uuid' => $payload['game_uuid'] ?? null,
            'session_id' => $payload['session_id'] ?? null,
            'round_id' => $payload['round_id'] ?? null,
            'transaction_id' => $payload['transaction_id'] ?? null,
        ];

        Log::warning('slotegrator.webhook.failed', $context + [
            'message' => $exception->getMessage(),
        ]);

        $this->eventRecorder->record(EventType::SLOTEGRATOR_WEBHOOK_FAILED, [
            'user_id' => $this->normalizePlayerId(isset($payload['player_id']) ? (string) $payload['player_id'] : null),
            'incident_id' => $incidentId,
            'error_code' => $errorCode,
            'provider_name' => 'slotegrator',
            'source' => 'slotegrator_webhook',
            'event_details' => $context + [
                'message' => $exception->getMessage(),
            ],
        ]);

        if (! app()->bound('sentry')) {
            return;
        }

        $sentry = app('sentry');
        if (! method_exists($sentry, 'withScope') || ! method_exists($sentry, 'captureException')) {
            return;
        }

        $sentry->withScope(function ($scope) use ($context, $errorCode): void {
            if (method_exists($scope, 'setTag')) {
                $scope->setTag('feature', 'slotegrator-webhook');
                $scope->setTag('provider', 'slotegrator');
                $scope->setTag('error_code', $errorCode);
                $scope->setTag('action', (string) ($context['action'] ?? 'unknown'));
            }

            if (method_exists($scope, 'setContext')) {
                $scope->setContext('slotegrator_webhook', $context);
            }

            if (method_exists($scope, 'setFingerprint')) {
                $scope->setFingerprint(['slotegrator-webhook', (string) ($context['action'] ?? 'unknown'), $errorCode]);
            }
        });

        $sentry->captureException($exception);
    }

    private function normalizePlayerId(?string $playerId): ?int
    {
        if (! is_string($playerId) || ! ctype_digit($playerId)) {
            return null;
        }

        return (int) $playerId;
    }
}
