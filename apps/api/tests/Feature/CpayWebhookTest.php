<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\Provider;
use App\Models\ProviderCurrencyRoute;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletAddress;
use App\Models\WebhookInboxEvent;
use App\Models\WithdrawalRequest;
use App\Support\Events\EventType;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;
use Tests\Traits\RefreshAllDatabases;

class CpayWebhookTest extends TestCase
{
    use RefreshAllDatabases;

    public function test_cpay_hook_creates_processing_payment_for_initial_detect(): void
    {
        Log::spy();

        $context = $this->createCpayWalletContext();
        $walletId = 'cpay-wallet-123';
        $finalSalt = 'salt-for-body';
        $payload = [
            'orderId' => '0x564d6f726f816f46d5da18ab13aec1fac4fe98b3aa0e263783e557c464a915e6',
            'typeTransaction' => 'InitialReplenishmentDetect',
            'incomingTxHash' => '0x564d6f726f816f46d5da18ab13aec1fac4fe98b3aa0e263783e557c464a915e6',
            'payer' => '0x400841c8dF2dba63D4130D2c9f1e217c809840FA',
            'status' => true,
            'systemStatus' => 'Done',
            'amount' => '2.433997',
            'price' => '1',
            'amountUSD' => '2.433997',
            'originalAmount' => '2.433997',
            'originalAmountUSD' => '2.433997',
            'fee' => '0.000010506864564879',
            'currency' => 'USDT',
            'wallet' => ['id' => $walletId],
            'blockchain' => 'eth',
        ];

        $token = $this->makeJwt([
            'id' => $walletId,
            'salt' => $this->encryptCryptoJsAes($finalSalt, $walletId),
            'exp' => time() + 300,
        ]);

        $response = $this->postJson('/api/hooks/cpay', [
            'data' => $this->encryptCryptoJsAes(json_encode($payload, JSON_THROW_ON_ERROR), $finalSalt),
        ], [
            'Authorization' => 'Bearer '.$token,
        ]);

        $response->assertOk();
        $response->assertJson([
            'status' => 'ok',
        ]);

        $payment = Payment::query()->sole();

        $this->assertSame(Payment::STATUS_PROCESSING, $payment->status);
        $this->assertSame('2.433997', $payment->amount);
        $this->assertSame(243399700, $payment->amount_minor);
        $this->assertSame($context['wallet']->id, $payment->wallet_id);
        $this->assertSame($context['walletAddress']->id, $payment->wallet_address_id);
        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('ledger_entries', 0);

        $inboxEvent = WebhookInboxEvent::query()->sole();

        $this->assertSame(WebhookInboxEvent::STATUS_PROCESSED, $inboxEvent->status);
        $this->assertSame('cpay', $inboxEvent->provider);
        $this->assertSame($payload['orderId'], $inboxEvent->external_event_id);
        $this->assertSame($payload['typeTransaction'], $inboxEvent->event_type);
        $this->assertSame($walletId, $inboxEvent->external_wallet_id);
        $this->assertSame(1, $inboxEvent->receipt_count);
        $this->assertSame(1, $inboxEvent->processing_attempts);
        $this->assertSame($payload, $inboxEvent->payload);
        $this->assertSame([
            'payment_id' => $payment->id,
            'ledger_transaction_id' => null,
        ], $inboxEvent->result);
        $this->assertNotNull($inboxEvent->processed_at);

        Log::shouldHaveReceived('info')
            ->once()
            ->withArgs(function (string $message, array $context) use ($walletId, $payload): bool {
                return $message === 'cpay.webhook.received'
                    && $context['wallet_id'] === $walletId
                    && $context['payload'] === $payload;
            });
    }

    public function test_cpay_hook_confirms_payment_and_credits_wallet_once(): void
    {
        $context = $this->createCpayWalletContext();
        $walletId = 'cpay-wallet-123';

        $pendingPayload = [
            'orderId' => '69d4b706cb700c382dba6c8d',
            'typeTransaction' => 'Replenishment',
            'hash' => '0xc6037a6f10e2c7f489b9e144ac74c3ef09c279cc4ce2891cdb36d9ae4e4c06e4',
            'payer' => '0x400841c8dF2dba63D4130D2c9f1e217c809840FA',
            'incomingTxHash' => '0x564d6f726f816f46d5da18ab13aec1fac4fe98b3aa0e263783e557c464a915e6',
            'status' => false,
            'systemStatus' => 'Pending',
            'amount' => '2.433997',
            'amountUSD' => '2.433997',
            'originalAmount' => '2.433997',
            'originalAmountUSD' => '2.433997',
            'price' => '1',
            'fee' => '0.000138866224420896',
            'currency' => 'USDT',
            'wallet' => ['id' => $walletId],
            'blockchain' => 'eth',
        ];

        $donePayload = [
            'orderId' => '69d4b706cb700c382dba6c8d',
            'typeTransaction' => 'Replenishment',
            'hash' => '0xc6037a6f10e2c7f489b9e144ac74c3ef09c279cc4ce2891cdb36d9ae4e4c06e4',
            'payer' => '0x400841c8dF2dba63D4130D2c9f1e217c809840FA',
            'incomingTxHash' => '0x564d6f726f816f46d5da18ab13aec1fac4fe98b3aa0e263783e557c464a915e6',
            'status' => true,
            'systemStatus' => 'Done',
            'amount' => '2.433997',
            'amountUSD' => '2.43',
            'originalAmount' => '2.433997',
            'originalAmountUSD' => '2.43',
            'price' => '1',
            'fee' => '0.000128098950707756',
            'currency' => 'USDT',
            'wallet' => ['id' => $walletId],
            'blockchain' => 'eth',
        ];

        $this->sendEncryptedPayload($walletId, $pendingPayload)->assertOk();
        $this->sendEncryptedPayload($walletId, $donePayload)->assertOk();
        $this->sendEncryptedPayload($walletId, $donePayload)->assertOk();

        $payment = Payment::query()->sole();
        $transaction = Transaction::query()->sole();
        $ledgerEntry = LedgerEntry::query()->sole();

        $this->assertSame(Payment::STATUS_CONFIRMED, $payment->status);
        $this->assertSame('2.433997', $payment->amount);
        $this->assertSame(243399700, $payment->amount_minor);
        $this->assertSame('0xc6037a6f10e2c7f489b9e144ac74c3ef09c279cc4ce2891cdb36d9ae4e4c06e4', $payment->provider_transaction_id);
        $this->assertNotNull($payment->confirmed_at);

        $this->assertSame(Transaction::TYPE_DEPOSIT, $transaction->type);
        $this->assertSame(243399700, (int) $transaction->amount);
        $this->assertSame('cpay:deposit:0x564d6f726f816f46d5da18ab13aec1fac4fe98b3aa0e263783e557c464a915e6', $transaction->idempotency_key);

        $this->assertSame('payment', $ledgerEntry->reference_type);
        $this->assertSame($payment->id, $ledgerEntry->reference_id);
        $this->assertSame(243399700, (int) $ledgerEntry->amount_minor);
        $this->assertSame(243399700, (int) $context['wallet']->fresh()->balance_minor);

        $inboxEvents = WebhookInboxEvent::query()->orderBy('id')->get();

        $this->assertCount(2, $inboxEvents);
        $this->assertSame([1, 2], $inboxEvents->pluck('receipt_count')->all());
        $this->assertSame(
            [WebhookInboxEvent::STATUS_PROCESSED, WebhookInboxEvent::STATUS_PROCESSED],
            $inboxEvents->pluck('status')->all(),
        );
    }

    public function test_cpay_hook_rejects_expired_token(): void
    {
        $token = $this->makeJwt([
            'id' => 'wallet-123',
            'salt' => $this->encryptCryptoJsAes('salt-for-body', 'wallet-123'),
            'exp' => time() - 5,
        ]);

        $response = $this->postJson('/api/hooks/cpay', [
            'data' => $this->encryptCryptoJsAes('{"status":"completed"}', 'salt-for-body'),
        ], [
            'Authorization' => 'Bearer '.$token,
        ]);

        $response->assertUnauthorized();
        $response->assertJson([
            'status' => 'error',
            'message' => 'Token is expired.',
        ]);
        $this->assertDatabaseCount('webhook_inbox_events', 0);
    }

    public function test_cpay_hook_persists_unknown_wallet_and_returns_ok(): void
    {
        $walletId = 'cpay-admin-wallet-123';
        $payload = [
            'orderId' => 'cpay-admin-deposit-1',
            'typeTransaction' => 'Replenishment',
            'hash' => '0xadminwalletdeposit',
            'payer' => '0xAdminWalletPayer',
            'status' => true,
            'systemStatus' => 'Done',
            'amount' => '50',
            'amountUSD' => '16.625',
            'price' => '0.3325',
            'fee' => '1.1',
            'currency' => 'TRX',
            'wallet' => ['id' => $walletId],
            'blockchain' => 'trx',
        ];

        $this->sendEncryptedPayload($walletId, $payload)
            ->assertOk()
            ->assertJson(['status' => 'ok']);
        $this->sendEncryptedPayload($walletId, $payload)
            ->assertOk()
            ->assertJson(['status' => 'ok']);

        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('ledger_entries', 0);

        $inboxEvent = WebhookInboxEvent::query()->sole();

        $this->assertSame(WebhookInboxEvent::STATUS_UNMATCHED, $inboxEvent->status);
        $this->assertSame($walletId, $inboxEvent->external_wallet_id);
        $this->assertSame('0xadminwalletdeposit', $inboxEvent->provider_transaction_id);
        $this->assertSame(2, $inboxEvent->receipt_count);
        $this->assertSame(1, $inboxEvent->processing_attempts);
        $this->assertSame('Wallet address not found.', $inboxEvent->last_error);
        $this->assertNotNull($inboxEvent->processed_at);
    }

    public function test_cpay_hook_confirms_processing_withdrawal(): void
    {
        $context = $this->createCpayWalletContext();
        $withdrawal = $this->createProcessingWithdrawalFixture($context);
        $walletId = 'cpay-wallet-123';

        $donePayload = [
            'orderId' => 'cpay-withdraw-order-1',
            'typeTransaction' => 'Withdrawal',
            'hash' => '0xwithdrawhashconfirmed',
            'incomingTxHash' => '0xwithdrawhashconfirmed',
            'payer' => '0xMerchantWallet',
            'status' => true,
            'systemStatus' => 'Done',
            'amount' => '3.00000000',
            'currency' => 'USDT',
            'wallet' => ['id' => $walletId],
            'blockchain' => 'eth',
        ];

        $this->sendEncryptedPayload($walletId, $donePayload)->assertOk();

        $payment = $withdrawal['payment']->fresh();
        $request = $withdrawal['request']->fresh();
        $transaction = $withdrawal['transaction']->fresh();

        $this->assertSame(Payment::STATUS_CONFIRMED, $payment->status);
        $this->assertSame('0xwithdrawhashconfirmed', $payment->provider_transaction_id);
        $this->assertNotNull($payment->confirmed_at);

        $this->assertSame(WithdrawalRequest::STATUS_CONFIRMED, $request->status);
        $this->assertNotNull($request->processed_at);

        $this->assertSame(Transaction::STATUS_CONFIRMED, $transaction->status);
        $this->assertSame(700, (int) $withdrawal['wallet']->fresh()->balance_minor);
    }

    public function test_cpay_hook_fails_processing_withdrawal_and_refunds_wallet(): void
    {
        $context = $this->createCpayWalletContext();
        $withdrawal = $this->createProcessingWithdrawalFixture($context);
        $walletId = 'cpay-wallet-123';

        $failedPayload = [
            'orderId' => 'cpay-withdraw-order-1',
            'typeTransaction' => 'Withdrawal',
            'hash' => '0xwithdrawhashfailed',
            'incomingTxHash' => '0xwithdrawhashfailed',
            'payer' => '0xMerchantWallet',
            'status' => false,
            'systemStatus' => 'Failed',
            'amount' => '3.00000000',
            'currency' => 'USDT',
            'wallet' => ['id' => $walletId],
            'blockchain' => 'eth',
        ];

        $this->sendEncryptedPayload($walletId, $failedPayload)->assertOk();

        $payment = $withdrawal['payment']->fresh();
        $request = $withdrawal['request']->fresh();
        $transaction = $withdrawal['transaction']->fresh();

        $this->assertSame(Payment::STATUS_FAILED, $payment->status);
        $this->assertSame('0xwithdrawhashfailed', $payment->provider_transaction_id);
        $this->assertNotNull($payment->failed_at);

        $this->assertSame(WithdrawalRequest::STATUS_FAILED, $request->status);
        $this->assertNotNull($request->processed_at);

        $this->assertSame(Transaction::STATUS_FAILED, $transaction->status);

        $this->assertDatabaseHas('transactions', [
            'wallet_id' => $withdrawal['wallet']->id,
            'type' => Transaction::TYPE_DEPOSIT,
            'idempotency_key' => 'wr:webhook-fail:'.$request->id,
            'status' => Transaction::STATUS_CONFIRMED,
            'amount' => 300,
        ]);

        $this->assertDatabaseHas('events', [
            'event_type' => EventType::WITHDRAWAL_REQUEST_WEBHOOK_FAILED,
            'user_id' => $withdrawal['request']->user_id,
            'provider_name' => 'cpay',
            'source' => 'cpay.webhook',
        ]);

        $this->assertDatabaseHas('events', [
            'event_type' => EventType::WITHDRAWAL_REQUEST_REFUND_ISSUED,
            'user_id' => $withdrawal['request']->user_id,
            'provider_name' => 'cpay',
            'source' => 'cpay.webhook',
        ]);

        $this->assertSame(1000, (int) $withdrawal['wallet']->fresh()->balance_minor);
    }

    /**
     * @return array{provider: Provider, currency: Currency, wallet: Wallet, walletAddress: WalletAddress, route: ProviderCurrencyRoute, user: User}
     */
    private function createCpayWalletContext(): array
    {
        $user = User::factory()->create(['role' => 'player']);
        $currency = Currency::factory()->create([
            'code' => 'USDT',
            'name' => 'Tether (USDT)',
            'precision' => 8,
        ]);
        $wallet = Wallet::factory()->create([
            'user_id' => $user->id,
            'currency_id' => $currency->id,
            'type' => Wallet::TYPE_FUNDS,
            'balance_minor' => 0,
        ]);
        $provider = Provider::query()->create([
            'name' => 'CPAY',
            'slug' => 'cpay',
            'type' => Provider::TYPE_PAYMENT,
            'is_active' => true,
            'config' => [
                'cpay' => [
                    'base_url' => 'https://api.cpay.world',
                    'public_key' => 'public-key',
                    'private_key' => 'private-key',
                    'callback_url' => 'https://example.com/api/hooks/cpay',
                    'timeout' => 10,
                    'verify_ssl' => true,
                ],
            ],
        ]);
        $route = ProviderCurrencyRoute::query()->create([
            'provider_id' => $provider->id,
            'currency_id' => $currency->id,
            'provider_currency_code' => 'USDT',
            'network_code' => 'ETH',
            'network_label' => 'Ethereum',
            'direction' => ProviderCurrencyRoute::DIRECTION_DEPOSIT,
            'is_active' => true,
            'meta' => [
                'provider' => 'cpay',
                'cpay_node_type' => 'eth',
            ],
        ]);
        $walletAddress = WalletAddress::query()->create([
            'wallet_id' => $wallet->id,
            'provider_id' => $provider->id,
            'provider_currency_route_id' => $route->id,
            'address' => '0xReceiverWallet',
            'reference' => 'cpay-wallet-123',
            'status' => WalletAddress::STATUS_ACTIVE,
            'is_default' => false,
            'meta' => [
                'provider' => 'cpay',
                'cpay_wallet_id' => 'cpay-wallet-123',
            ],
        ]);

        return compact('provider', 'currency', 'wallet', 'walletAddress', 'route', 'user');
    }

    /**
     * @param  array{provider: Provider, currency: Currency, wallet: Wallet, user: User}  $context
     * @return array{payment: Payment, request: WithdrawalRequest, transaction: Transaction, wallet: Wallet}
     */
    private function createProcessingWithdrawalFixture(array $context): array
    {
        $wallet = $context['wallet'];

        $wallet->forceFill([
            'balance_minor' => 700,
        ])->save();

        $route = ProviderCurrencyRoute::query()->create([
            'provider_id' => $context['provider']->id,
            'currency_id' => $context['currency']->id,
            'provider_currency_code' => 'USDT',
            'network_code' => 'ETH',
            'network_label' => 'Ethereum',
            'direction' => ProviderCurrencyRoute::DIRECTION_WITHDRAW,
            'is_active' => true,
            'meta' => [
                'provider' => 'cpay',
            ],
        ]);

        $transaction = Transaction::query()->create([
            'user_id' => $context['user']->id,
            'wallet_id' => $wallet->id,
            'currency_id' => $context['currency']->id,
            'transaction_scope' => Transaction::SCOPE_CASH,
            'type' => Transaction::TYPE_WITHDRAWAL,
            'status' => Transaction::STATUS_PENDING,
            'amount' => 300,
            'idempotency_key' => 'wd-cpay-1',
            'meta' => [
                'provider' => 'cpay',
            ],
        ]);

        LedgerEntry::query()->create([
            'wallet_id' => $wallet->id,
            'transaction_id' => $transaction->id,
            'direction' => LedgerEntry::DIRECTION_DEBIT,
            'entry_type' => Transaction::TYPE_WITHDRAWAL,
            'amount_minor' => 300,
            'balance_before_minor' => 1000,
            'balance_after_minor' => 700,
            'currency_id' => $context['currency']->id,
            'meta' => [
                'provider' => 'cpay',
            ],
        ]);

        $payment = Payment::query()->create([
            'provider_id' => $context['provider']->id,
            'wallet_id' => $wallet->id,
            'user_id' => $context['user']->id,
            'currency_id' => $context['currency']->id,
            'provider_currency_route_id' => $route->id,
            'type' => Payment::TYPE_WITHDRAWAL,
            'status' => Payment::STATUS_PROCESSING,
            'amount' => '300',
            'amount_minor' => 300,
            'provider_payment_id' => 'cpay-withdraw-order-1',
            'idempotency_key' => 'wd-cpay-1',
            'requested_network_code' => 'ETH',
            'to_address' => '0xReceiverWallet',
            'meta' => [
                'provider' => 'cpay',
            ],
        ]);

        $request = WithdrawalRequest::query()->create([
            'user_id' => $context['user']->id,
            'wallet_id' => $wallet->id,
            'currency_id' => $context['currency']->id,
            'provider_id' => $context['provider']->id,
            'provider_currency_route_id' => $route->id,
            'transaction_id' => $transaction->id,
            'payment_id' => $payment->id,
            'status' => WithdrawalRequest::STATUS_PROCESSING,
            'amount_minor' => 300,
            'idempotency_key' => 'wd-cpay-1',
            'requires_manual_approval' => false,
            'requested_to' => '0xReceiverWallet',
        ]);

        return [
            'payment' => $payment,
            'request' => $request,
            'transaction' => $transaction,
            'wallet' => $wallet,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function sendEncryptedPayload(string $walletId, array $payload)
    {
        $finalSalt = 'salt-for-body';
        $token = $this->makeJwt([
            'id' => $walletId,
            'salt' => $this->encryptCryptoJsAes($finalSalt, $walletId),
            'exp' => time() + 300,
        ]);

        return $this->postJson('/api/hooks/cpay', [
            'data' => $this->encryptCryptoJsAes(json_encode($payload, JSON_THROW_ON_ERROR), $finalSalt),
        ], [
            'Authorization' => 'Bearer '.$token,
        ]);
    }

    private function makeJwt(array $payload): string
    {
        $header = ['alg' => 'HS256', 'typ' => 'JWT'];

        return implode('.', [
            $this->base64UrlEncode(json_encode($header, JSON_THROW_ON_ERROR)),
            $this->base64UrlEncode(json_encode($payload, JSON_THROW_ON_ERROR)),
            $this->base64UrlEncode('signature'),
        ]);
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function encryptCryptoJsAes(string $plaintext, string $password): string
    {
        $salt = '12345678';
        ['key' => $key, 'iv' => $iv] = $this->evpKdf($password, $salt);
        $ciphertext = openssl_encrypt($plaintext, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);

        return base64_encode('Salted__'.$salt.$ciphertext);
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
