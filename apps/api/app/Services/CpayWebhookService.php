<?php

namespace App\Services;

use App\Exceptions\CpayWebhookException;
use App\Models\Payment;
use App\Models\ProviderCurrencyRoute;
use App\Models\Transaction;
use App\Models\Wallet;
use App\Models\WalletAddress;
use App\Models\WebhookInboxEvent;
use App\Models\WithdrawalRequest;
use App\Support\Events\EventRecorder;
use App\Support\Events\EventType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CpayWebhookService
{
    private const PAYMENT_REFERENCE_TYPE = 'payment';

    private const WITHDRAWAL_FAILURE_REFUND_REASON = 'cpay_webhook_fail';

    public function __construct(
        private readonly EventRecorder $eventRecorder,
    ) {}

    /**
     * @return array{status: string}
     */
    public function handle(Request $request): array
    {
        $claims = $this->parseAuthorizationToken((string) $request->header('Authorization', ''));
        $encryptedBody = $request->input('data');

        if (! is_string($encryptedBody) || trim($encryptedBody) === '') {
            throw CpayWebhookException::invalidPayload('Data not found.');
        }

        $walletId = trim((string) ($claims['id'] ?? ''));
        $encryptedSalt = trim((string) ($claims['salt'] ?? ''));
        $exp = $claims['exp'] ?? null;

        if ($walletId === '' || $encryptedSalt === '' || ! is_numeric($exp)) {
            throw CpayWebhookException::unauthorized('Token is not valid.');
        }

        if ((int) $exp < time()) {
            throw CpayWebhookException::unauthorized('Token is expired.');
        }

        $finalSalt = $this->decryptCryptoJsAes($encryptedSalt, $walletId);
        $decryptedBody = $this->decryptCryptoJsAes($encryptedBody, $finalSalt);
        $payload = json_decode($decryptedBody, true);

        if (! is_array($payload)) {
            throw CpayWebhookException::invalidPayload('Body is not valid JSON.');
        }

        $validated = $this->validatePayload($payload);

        if ((string) $validated['wallet']['id'] !== $walletId) {
            throw CpayWebhookException::unauthorized('Token wallet id does not match payload.');
        }

        $inboxEvent = $this->storeInboxEvent($walletId, $payload, $validated, $request);

        if (! in_array($inboxEvent->status, [
            WebhookInboxEvent::STATUS_PROCESSED,
            WebhookInboxEvent::STATUS_UNMATCHED,
        ], true)) {
            $this->processInboxEvent($inboxEvent, $walletId, $validated, $request);
        }

        return ['status' => 'ok'];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $validated
     */
    private function storeInboxEvent(
        string $walletId,
        array $payload,
        array $validated,
        Request $request,
    ): WebhookInboxEvent {
        $now = now();
        $deduplicationKey = $this->webhookDeduplicationKey($validated);

        $inserted = DB::table('webhook_inbox_events')->insertOrIgnore([
            'provider' => 'cpay',
            'deduplication_key' => $deduplicationKey,
            'external_event_id' => (string) $validated['orderId'],
            'event_type' => (string) $validated['typeTransaction'],
            'external_wallet_id' => $walletId,
            'provider_transaction_id' => $this->providerTransactionId($validated),
            'status' => WebhookInboxEvent::STATUS_PENDING,
            'receipt_count' => 1,
            'processing_attempts' => 0,
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            'source_ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'first_received_at' => $now,
            'last_received_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return DB::transaction(function () use (
            $payload,
            $request,
            $now,
            $deduplicationKey,
            $inserted,
        ): WebhookInboxEvent {
            $event = WebhookInboxEvent::query()
                ->where('provider', 'cpay')
                ->where('deduplication_key', $deduplicationKey)
                ->lockForUpdate()
                ->firstOrFail();

            if ($inserted === 0) {
                $event->forceFill([
                    'receipt_count' => $event->receipt_count + 1,
                    'payload' => $payload,
                    'source_ip' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                    'last_received_at' => $now,
                ])->save();
            }

            return $event->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function processInboxEvent(
        WebhookInboxEvent $inboxEvent,
        string $walletId,
        array $validated,
        Request $request,
    ): void {
        $inboxEvent->forceFill([
            'status' => WebhookInboxEvent::STATUS_PROCESSING,
            'processing_attempts' => $inboxEvent->processing_attempts + 1,
            'processing_started_at' => now(),
            'processed_at' => null,
            'result' => null,
            'last_error' => null,
        ])->save();

        try {
            $result = $this->processPayload($walletId, $validated, $request);

            $inboxEvent->forceFill([
                'status' => WebhookInboxEvent::STATUS_PROCESSED,
                'result' => $result,
                'last_error' => null,
                'processed_at' => now(),
            ])->save();

            Log::info('cpay.webhook.received', [
                'inbox_event_id' => $inboxEvent->id,
                'wallet_id' => $walletId,
                'payment_id' => $result['payment_id'],
                'ledger_transaction_id' => $result['ledger_transaction_id'],
                'payload' => $inboxEvent->payload,
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
        } catch (CpayWebhookException $exception) {
            $status = $exception->getMessage() === 'Wallet address not found.'
                ? WebhookInboxEvent::STATUS_UNMATCHED
                : WebhookInboxEvent::STATUS_FAILED;

            $inboxEvent->forceFill([
                'status' => $status,
                'last_error' => $exception->getMessage(),
                'processed_at' => now(),
            ])->save();

            Log::warning('cpay.webhook.processing_rejected', [
                'inbox_event_id' => $inboxEvent->id,
                'wallet_id' => $walletId,
                'status' => $status,
                'error' => $exception->getMessage(),
            ]);
        } catch (\Throwable $exception) {
            $inboxEvent->forceFill([
                'status' => WebhookInboxEvent::STATUS_FAILED,
                'last_error' => $exception->getMessage(),
                'processed_at' => now(),
            ])->save();

            report($exception);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function validatePayload(array $payload): array
    {
        $validator = Validator::make($payload, [
            'orderId' => ['required', 'string', 'max:191'],
            'typeTransaction' => ['required', 'string', 'max:64'],
            'incomingTxHash' => ['nullable', 'string', 'max:191'],
            'hash' => ['nullable', 'string', 'max:191'],
            'payer' => ['nullable', 'string', 'max:191'],
            'status' => ['required', 'boolean'],
            'systemStatus' => ['required', 'string', 'max:64'],
            'amount' => ['required'],
            'currency' => ['required', 'string', 'max:32'],
            'wallet.id' => ['required', 'string', 'max:191'],
            'blockchain' => ['nullable', 'string', 'max:64'],
            'fee' => ['nullable'],
            'amountUSD' => ['nullable'],
            'originalAmount' => ['nullable'],
            'originalAmountUSD' => ['nullable'],
            'price' => ['nullable'],
        ]);

        if ($validator->fails()) {
            throw CpayWebhookException::invalidPayload($validator->errors()->first());
        }

        return $validator->validated();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function webhookDeduplicationKey(array $payload): string
    {
        return hash('sha256', implode("\n", [
            'cpay',
            (string) $payload['orderId'],
            (string) $payload['typeTransaction'],
            (string) ($this->providerTransactionId($payload) ?? ''),
            (bool) $payload['status'] ? '1' : '0',
            strtolower((string) $payload['systemStatus']),
        ]));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{payment_id: int, ledger_transaction_id: ?int}
     */
    private function processPayload(string $walletId, array $payload, Request $request): array
    {
        $validated = $payload;

        $orderId = (string) $validated['orderId'];
        $providerTransactionId = $this->providerTransactionId($validated);
        $targetStatus = $this->resolveIncomingStatus(
            type: Payment::TYPE_WITHDRAWAL,
            typeTransaction: (string) $validated['typeTransaction'],
            status: (bool) $validated['status'],
            systemStatus: (string) $validated['systemStatus'],
        );

        $existingWithdrawalPayment = $this->resolveWithdrawalPayment($orderId, $providerTransactionId);

        if ($existingWithdrawalPayment !== null) {
            return $this->processWithdrawalPayload(
                payment: $existingWithdrawalPayment,
                validated: $validated,
                targetStatus: $targetStatus,
                providerTransactionId: $providerTransactionId,
            );
        }

        $walletAddress = WalletAddress::query()
            ->with(['provider', 'providerCurrencyRoute', 'wallet.user', 'wallet.currency'])
            ->where('reference', $walletId)
            ->first();

        if ($walletAddress === null) {
            throw CpayWebhookException::invalidPayload('Wallet address not found.');
        }

        if ($walletAddress->provider?->slug !== 'cpay') {
            throw CpayWebhookException::invalidPayload('Wallet address does not belong to CPAY.');
        }

        $wallet = $walletAddress->wallet;
        $currency = $wallet?->currency;
        $user = $wallet?->user;
        $route = $walletAddress->providerCurrencyRoute;

        if ($wallet === null || $currency === null || $user === null || $route === null) {
            throw CpayWebhookException::invalidPayload('Wallet context is incomplete.');
        }

        if (strtoupper((string) $validated['currency']) !== strtoupper((string) $currency->code)) {
            throw CpayWebhookException::invalidPayload('Currency does not match wallet.');
        }

        if (! in_array($route->direction, [ProviderCurrencyRoute::DIRECTION_DEPOSIT, ProviderCurrencyRoute::DIRECTION_BOTH], true)) {
            throw CpayWebhookException::invalidPayload('Provider route does not support deposits.');
        }

        $amount = trim((string) $validated['amount']);
        $amountMinor = $this->amountToMinor($amount, (int) $currency->precision);
        $idempotencyKey = $this->paymentIdempotencyKey($validated);
        $targetStatus = $this->resolveIncomingStatus(
            type: Payment::TYPE_DEPOSIT,
            typeTransaction: (string) $validated['typeTransaction'],
            status: (bool) $validated['status'],
            systemStatus: (string) $validated['systemStatus'],
        );
        $ledgerTransactionId = null;

        $payment = DB::transaction(function () use (
            $walletAddress,
            $wallet,
            $currency,
            $user,
            $route,
            $validated,
            $amount,
            $amountMinor,
            $idempotencyKey,
            $providerTransactionId,
            $targetStatus,
            $request,
            &$ledgerTransactionId,
        ): Payment {
            $payment = Payment::query()
                ->where('provider_id', $walletAddress->provider_id)
                ->where('type', Payment::TYPE_DEPOSIT)
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            $status = $this->resolveNextStatus($payment?->status, $targetStatus);

            if ($payment === null) {
                $payment = new Payment([
                    'provider_id' => $walletAddress->provider_id,
                    'wallet_id' => $wallet->id,
                    'user_id' => $user->id,
                    'currency_id' => $currency->id,
                    'wallet_address_id' => $walletAddress->id,
                    'provider_currency_route_id' => $route->id,
                    'type' => Payment::TYPE_DEPOSIT,
                    'idempotency_key' => $idempotencyKey,
                ]);
            }

            $payment->fill([
                'status' => $status,
                'amount' => $amount,
                'amount_minor' => $amountMinor,
                'provider_payment_id' => (string) $validated['orderId'],
                'provider_transaction_id' => $providerTransactionId,
                'requested_network_code' => isset($validated['blockchain']) ? strtoupper((string) $validated['blockchain']) : null,
                'tx_hash' => $providerTransactionId,
                'from_address' => isset($validated['payer']) ? (string) $validated['payer'] : null,
                'to_address' => $walletAddress->address,
                'callback_payload' => $validated,
                'meta' => [
                    'provider' => 'cpay',
                    'type_transaction' => (string) $validated['typeTransaction'],
                    'system_status' => (string) $validated['systemStatus'],
                    'status' => (bool) $validated['status'],
                    'incoming_tx_hash' => $validated['incomingTxHash'] ?? null,
                    'original_amount' => isset($validated['originalAmount']) ? (string) $validated['originalAmount'] : null,
                    'original_amount_usd' => isset($validated['originalAmountUSD']) ? (string) $validated['originalAmountUSD'] : null,
                    'amount_usd' => isset($validated['amountUSD']) ? (string) $validated['amountUSD'] : null,
                    'fee' => isset($validated['fee']) ? (string) $validated['fee'] : null,
                    'price' => isset($validated['price']) ? (string) $validated['price'] : null,
                    'blockchain' => $validated['blockchain'] ?? null,
                ],
            ]);

            if ($status === Payment::STATUS_CONFIRMED && $payment->confirmed_at === null) {
                $payment->confirmed_at = now();
            }

            if ($status === Payment::STATUS_FAILED && $payment->failed_at === null) {
                $payment->failed_at = now();
            }

            $payment->save();

            $walletAddress->forceFill([
                'last_used_at' => now(),
            ])->save();

            if ($targetStatus === Payment::STATUS_CONFIRMED) {
                $ledgerResult = app(LedgerService::class)->postCustom(
                    userId: $user->id,
                    currencyId: $currency->id,
                    walletType: Wallet::TYPE_FUNDS,
                    transactionType: Transaction::TYPE_DEPOSIT,
                    direction: 'credit',
                    amountMinor: $amountMinor,
                    idempotencyKey: $idempotencyKey,
                    meta: [
                        'provider' => 'cpay',
                        'ip' => $request->ip(),
                        'user_agent' => $request->userAgent(),
                        'external_tx_id' => $providerTransactionId,
                        'payment_id' => $payment->id,
                        'wallet_address_id' => $walletAddress->id,
                        'blockchain' => $validated['blockchain'] ?? null,
                        'payer' => $validated['payer'] ?? null,
                    ],
                    referenceType: self::PAYMENT_REFERENCE_TYPE,
                    referenceId: $payment->id,
                    entryType: Transaction::TYPE_DEPOSIT,
                    transactionScope: Transaction::SCOPE_CASH,
                );

                $ledgerTransactionId = (int) $ledgerResult['transaction']->id;
            }

            return $payment;
        });

        return [
            'payment_id' => (int) $payment->id,
            'ledger_transaction_id' => $ledgerTransactionId,
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{payment_id: int, ledger_transaction_id: ?int}
     */
    private function processWithdrawalPayload(
        Payment $payment,
        array $validated,
        string $targetStatus,
        ?string $providerTransactionId,
    ): array {
        $refundLedgerTransactionId = null;

        $updatedPayment = DB::transaction(function () use ($payment, $validated, $targetStatus, $providerTransactionId, &$refundLedgerTransactionId): Payment {
            /** @var Payment|null $lockedPayment */
            $lockedPayment = Payment::query()
                ->with(['withdrawalRequest.wallet', 'withdrawalRequest.transaction', 'provider'])
                ->whereKey($payment->id)
                ->lockForUpdate()
                ->first();

            if ($lockedPayment === null) {
                throw CpayWebhookException::invalidPayload('Withdrawal payment not found.');
            }

            $nextStatus = $this->resolveNextStatus($lockedPayment->status, $targetStatus);

            $lockedPayment->forceFill([
                'status' => $nextStatus,
                'provider_transaction_id' => $providerTransactionId,
                'tx_hash' => $providerTransactionId,
                'callback_payload' => $validated,
            ]);

            if ($nextStatus === Payment::STATUS_CONFIRMED && $lockedPayment->confirmed_at === null) {
                $lockedPayment->confirmed_at = now();
            }

            if ($nextStatus === Payment::STATUS_FAILED && $lockedPayment->failed_at === null) {
                $lockedPayment->failed_at = now();
            }

            $lockedPayment->save();

            $withdrawalRequest = $lockedPayment->withdrawalRequest;

            if ($withdrawalRequest !== null) {
                if ($nextStatus === Payment::STATUS_CONFIRMED) {
                    $withdrawalRequest->forceFill([
                        'status' => WithdrawalRequest::STATUS_CONFIRMED,
                        'processed_at' => now(),
                    ])->save();

                    $this->eventRecorder->record(EventType::WITHDRAWAL_REQUEST_WEBHOOK_CONFIRMED, [
                        'user_id' => (int) $withdrawalRequest->user_id,
                        'provider_name' => 'cpay',
                        'source' => 'cpay.webhook',
                        'event_details' => [
                            'withdrawal_request_id' => (int) $withdrawalRequest->id,
                            'payment_id' => (int) ($withdrawalRequest->payment_id ?? 0),
                            'transaction_id' => (int) ($withdrawalRequest->transaction_id ?? 0),
                            'provider_transaction_id' => $providerTransactionId,
                            'system_status' => (string) ($validated['systemStatus'] ?? ''),
                        ],
                    ]);

                    if ($withdrawalRequest->transaction !== null) {
                        $withdrawalRequest->transaction->forceFill([
                            'status' => Transaction::STATUS_CONFIRMED,
                        ])->save();
                    }
                }

                if ($nextStatus === Payment::STATUS_FAILED) {
                    $withdrawalRequest->forceFill([
                        'status' => WithdrawalRequest::STATUS_FAILED,
                        'processed_at' => now(),
                        'meta' => array_merge(
                            is_array($withdrawalRequest->meta) ? $withdrawalRequest->meta : [],
                            [
                                'failure_reason' => (string) ($validated['systemStatus'] ?? 'failed'),
                            ],
                        ),
                    ])->save();

                    $incidentId = (string) Str::uuid();

                    $this->eventRecorder->record(EventType::WITHDRAWAL_REQUEST_WEBHOOK_FAILED, [
                        'user_id' => (int) $withdrawalRequest->user_id,
                        'incident_id' => $incidentId,
                        'error_code' => 'cpay_webhook_withdrawal_failed',
                        'provider_name' => 'cpay',
                        'source' => 'cpay.webhook',
                        'event_details' => [
                            'withdrawal_request_id' => (int) $withdrawalRequest->id,
                            'payment_id' => (int) ($withdrawalRequest->payment_id ?? 0),
                            'transaction_id' => (int) ($withdrawalRequest->transaction_id ?? 0),
                            'provider_transaction_id' => $providerTransactionId,
                            'system_status' => (string) ($validated['systemStatus'] ?? ''),
                        ],
                    ]);

                    if ($withdrawalRequest->transaction !== null) {
                        $withdrawalRequest->transaction->forceFill([
                            'status' => Transaction::STATUS_FAILED,
                        ])->save();
                    }

                    if ($withdrawalRequest->wallet !== null) {
                        $refundResult = app(LedgerService::class)->deposit(
                            userId: (int) $withdrawalRequest->user_id,
                            currencyId: (int) $withdrawalRequest->currency_id,
                            walletType: (string) $withdrawalRequest->wallet->type,
                            amountMinor: (int) $withdrawalRequest->amount_minor,
                            idempotencyKey: 'wr:webhook-fail:'.$withdrawalRequest->id,
                            meta: [
                                'provider' => 'cpay',
                                'reason' => self::WITHDRAWAL_FAILURE_REFUND_REASON,
                                'withdrawal_request_id' => $withdrawalRequest->id,
                                'system_status' => (string) ($validated['systemStatus'] ?? ''),
                            ],
                            transactionScope: Transaction::SCOPE_CASH,
                        );

                        $refundLedgerTransactionId = (int) ($refundResult['transaction']?->id ?? 0);

                        $this->eventRecorder->record(EventType::WITHDRAWAL_REQUEST_REFUND_ISSUED, [
                            'user_id' => (int) $withdrawalRequest->user_id,
                            'provider_name' => 'cpay',
                            'source' => 'cpay.webhook',
                            'event_details' => [
                                'withdrawal_request_id' => (int) $withdrawalRequest->id,
                                'amount_minor' => (int) $withdrawalRequest->amount_minor,
                                'ledger_transaction_id' => $refundLedgerTransactionId,
                                'reason' => self::WITHDRAWAL_FAILURE_REFUND_REASON,
                            ],
                        ]);
                    }
                }
            }

            return $lockedPayment;
        });

        return [
            'payment_id' => (int) $updatedPayment->id,
            'ledger_transaction_id' => $refundLedgerTransactionId,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function parseAuthorizationToken(string $authorizationHeader): array
    {
        if (! preg_match('/Bearer\s+([^,\s]+)/i', $authorizationHeader, $matches)) {
            throw CpayWebhookException::unauthorized('No token auth sent.');
        }

        $segments = explode('.', $matches[1]);

        if (count($segments) !== 3) {
            throw CpayWebhookException::unauthorized('Token is not parsed.');
        }

        $payloadJson = $this->base64UrlDecode($segments[1]);
        $claims = json_decode($payloadJson, true);

        if (! is_array($claims)) {
            throw CpayWebhookException::unauthorized('Token is not parsed.');
        }

        return $claims;
    }

    private function base64UrlDecode(string $value): string
    {
        $decoded = base64_decode(strtr($value, '-_', '+/').str_repeat('=', (4 - strlen($value) % 4) % 4), true);

        if ($decoded === false) {
            throw CpayWebhookException::unauthorized('Token is not parsed.');
        }

        return $decoded;
    }

    private function decryptCryptoJsAes(string $encodedCiphertext, string $password): string
    {
        $ciphertext = base64_decode($encodedCiphertext, true);

        if ($ciphertext === false || substr($ciphertext, 0, 8) !== 'Salted__') {
            throw CpayWebhookException::invalidPayload('Encrypted payload is not valid.');
        }

        $salt = substr($ciphertext, 8, 8);
        $encrypted = substr($ciphertext, 16);
        ['key' => $key, 'iv' => $iv] = $this->evpKdf($password, $salt);

        $decrypted = openssl_decrypt($encrypted, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);

        if (! is_string($decrypted) || $decrypted === '') {
            throw CpayWebhookException::invalidPayload('Encrypted payload could not be decrypted.');
        }

        return $decrypted;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function paymentIdempotencyKey(array $payload): string
    {
        $stableKey = trim((string) ($payload['incomingTxHash'] ?? $payload['hash'] ?? $payload['orderId'] ?? ''));

        if ($stableKey === '') {
            throw CpayWebhookException::invalidPayload('Unable to resolve payment idempotency key.');
        }

        return 'cpay:deposit:'.$stableKey;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function providerTransactionId(array $payload): ?string
    {
        $value = trim((string) ($payload['hash'] ?? $payload['incomingTxHash'] ?? ''));

        return $value !== '' ? $value : null;
    }

    private function mapPaymentStatus(string $typeTransaction, bool $status, string $systemStatus): string
    {
        return match ($typeTransaction) {
            'InitialReplenishmentDetect' => Payment::STATUS_PROCESSING,
            'Replenishment' => $status && strcasecmp($systemStatus, 'Done') === 0
                ? Payment::STATUS_CONFIRMED
                : (strcasecmp($systemStatus, 'Pending') === 0
                    ? Payment::STATUS_PENDING
                    : Payment::STATUS_FAILED),
            default => throw CpayWebhookException::invalidPayload('Unsupported CPAY transaction type.'),
        };
    }

    private function mapWithdrawalStatus(bool $status, string $systemStatus): string
    {
        if ($status && strcasecmp($systemStatus, 'Done') === 0) {
            return Payment::STATUS_CONFIRMED;
        }

        if (strcasecmp($systemStatus, 'Pending') === 0) {
            return Payment::STATUS_PROCESSING;
        }

        if (in_array(strtolower($systemStatus), ['failed', 'error', 'rejected', 'cancelled', 'canceled'], true)) {
            return Payment::STATUS_FAILED;
        }

        return $status ? Payment::STATUS_PROCESSING : Payment::STATUS_FAILED;
    }

    private function resolveIncomingStatus(string $type, string $typeTransaction, bool $status, string $systemStatus): string
    {
        if ($type === Payment::TYPE_WITHDRAWAL) {
            return $this->mapWithdrawalStatus($status, $systemStatus);
        }

        return $this->mapPaymentStatus($typeTransaction, $status, $systemStatus);
    }

    private function resolveWithdrawalPayment(string $orderId, ?string $providerTransactionId): ?Payment
    {
        if (trim($orderId) === '' && trim((string) $providerTransactionId) === '') {
            return null;
        }

        return Payment::query()
            ->where('type', Payment::TYPE_WITHDRAWAL)
            ->where(function ($query) use ($orderId, $providerTransactionId): void {
                if (trim($orderId) !== '') {
                    $query->where('provider_payment_id', $orderId)
                        ->orWhere('idempotency_key', $orderId);
                }

                if (trim((string) $providerTransactionId) !== '') {
                    $query->orWhere('provider_transaction_id', $providerTransactionId)
                        ->orWhere('tx_hash', $providerTransactionId);
                }
            })
            ->whereHas('provider', fn ($query) => $query->where('slug', 'cpay'))
            ->first();
    }

    private function resolveNextStatus(?string $currentStatus, string $incomingStatus): string
    {
        if ($currentStatus === Payment::STATUS_CONFIRMED && $incomingStatus !== Payment::STATUS_CONFIRMED) {
            return $currentStatus;
        }

        if ($currentStatus === Payment::STATUS_FAILED && $incomingStatus !== Payment::STATUS_CONFIRMED) {
            return $currentStatus;
        }

        return $incomingStatus;
    }

    private function amountToMinor(mixed $rawAmount, int $precision): int
    {
        $amount = trim((string) $rawAmount);

        if ($amount === '' || ! preg_match('/^\d+(?:\.\d+)?$/', $amount)) {
            throw CpayWebhookException::invalidPayload('Invalid amount format.');
        }

        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
        $normalizedFraction = str_pad($fraction, $precision + 1, '0');
        $keptFraction = $precision > 0 ? substr($normalizedFraction, 0, $precision) : '';
        $roundingDigit = (int) substr($normalizedFraction, $precision, 1);
        $amountMinor = ((int) $whole * (10 ** $precision)) + ($keptFraction === '' ? 0 : (int) $keptFraction);

        if ($roundingDigit >= 5) {
            $amountMinor++;
        }

        return $amountMinor;
    }

    /**
     * @return array{key: string, iv: string}
     */
    private function evpKdf(string $password, string $salt, int $keySizeWords = 8, int $ivSizeWords = 4): array
    {
        $targetSize = ($keySizeWords + $ivSizeWords) * 4;
        $derivedBytes = '';
        $block = '';

        while (strlen($derivedBytes) < $targetSize) {
            $block = md5($block.$password.$salt, true);
            $derivedBytes .= $block;
        }

        return [
            'key' => substr($derivedBytes, 0, $keySizeWords * 4),
            'iv' => substr($derivedBytes, $keySizeWords * 4, $ivSizeWords * 4),
        ];
    }
}
