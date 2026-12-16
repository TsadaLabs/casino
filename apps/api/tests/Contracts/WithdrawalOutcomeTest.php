<?php

namespace Tests\Contracts;

use App\Models\Currency;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\Provider;
use App\Models\ProviderCurrencyRoute;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WebhookInboxEvent;
use App\Models\WithdrawalRequest;
use App\Services\CpayApiClient;
use App\Services\LedgerService;
use App\Services\WithdrawalExecutionService;
use App\Services\Withdrawals\WithdrawalService;
use App\Support\Events\EventType;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use Tests\Traits\CpayWebhookFixture;
use Tests\Traits\RefreshAllDatabases;

// Standalone characterization of the Laravel baseline. Do not copy this
// refund policy into Go. Replace the legacy assertions once the ambiguity
// and reconciliation policy is implemented and approved.
class WithdrawalOutcomeTest extends TestCase
{
    use CpayWebhookFixture, RefreshAllDatabases;

    private function assertRefundFinding(WithdrawalRequest $request, string $finding, int $refunds = 1): void
    {
        $rows = DB::select(file_get_contents(__DIR__.'/withdrawal-refunds.sql'));
        $this->assertCount(1, $rows);
        $this->assertSame([
            'id' => $request->id,
            'currency_id' => $request->currency_id,
            'refund_count' => $refunds,
            'credited_minor' => (string) (120 * $refunds),
            'finding' => $finding,
        ], (array) $rows[0]);
    }

    public static function lateReceipts(): array
    {
        return ['late confirmation' => [true], 'late failure' => [false]];
    }

    #[DataProvider('lateReceipts')]
    public function test_laravel_refunds_after_a_simulated_lost_provider_response(bool $confirmed): void
    {
        Http::preventStrayRequests();
        Exceptions::fake([ConnectionException::class]);
        $client = new class extends CpayApiClient
        {
            public int $accepted = 0;

            public function authenticateAccount(array $providerConfig): array
            {
                return ['token' => bin2hex(random_bytes(16))];
            }

            public function withdrawFromWallet(array $providerConfig, string $token, string $idempotencyKey, array $payload): array
            {
                $this->accepted++;
                throw new ConnectionException('Synthetic response lost after acceptance.');
            }
        };
        $this->app->instance(CpayApiClient::class, $client);
        $user = User::factory()->create(['role' => 'player']);
        $currency = Currency::factory()->create(['code' => 'USDT', 'precision' => 2]);
        $wallet = Wallet::factory()->create(['user_id' => $user->id, 'currency_id' => $currency->id]);
        $provider = Provider::factory()->create([
            'slug' => 'cpay', 'type' => Provider::TYPE_PAYMENT, 'is_active' => true, 'config' => ['cpay' => []],
        ]);
        $route = ProviderCurrencyRoute::create([
            'provider_id' => $provider->id, 'currency_id' => $currency->id,
            'provider_currency_code' => 'USDT', 'cpay_currency_id' => 'fixture',
            'network_code' => 'TEST', 'network_label' => 'Test',
            'direction' => ProviderCurrencyRoute::DIRECTION_WITHDRAW, 'is_active' => true,
        ]);
        app(LedgerService::class)->deposit($user->id, $currency->id, Wallet::TYPE_FUNDS, 500, 'fixture-funding');
        $result = app(WithdrawalService::class)->create(
            $user->id, $wallet->id, '1.20', 'fixture-lost-response',
            ['provider_currency_route_id' => $route->id, 'to' => 'synthetic-destination'],
        );
        $request = $result['withdrawal_request']->fresh();
        $this->assertSame(380, $result['balance_after_minor']);
        $this->assertSame(1, $client->accepted);
        Exceptions::assertReported(ConnectionException::class);
        $this->assertSame(WithdrawalRequest::STATUS_FAILED, $request->status);
        $this->assertSame(Payment::STATUS_FAILED, $request->payment->status);
        $this->assertDatabaseHas('events', ['event_type' => EventType::WITHDRAWAL_REQUEST_REFUND_ISSUED]);
        $this->assertSame(500, $wallet->fresh()->balance_minor);
        $this->assertSame([500, 380, 500], LedgerEntry::where('wallet_id', $wallet->id)
            ->orderBy('id')->pluck('balance_after_minor')->all());
        app(WithdrawalExecutionService::class)->execute($request->id);
        $this->assertSame(1, $client->accepted);
        $this->assertDatabaseCount('ledger_entries', 3);
        $this->assertRefundFinding($request, 'refund_without_confirmation');
        // Characterize a late receipt only when the incoming order
        // correlates with the original synthetic request. No live provider.
        $walletRef = 'fixture-wallet';
        $receipt = [
            'orderId' => $request->payment->idempotency_key,
            'typeTransaction' => 'Withdrawal',
            'hash' => 'fixture-settlement',
            'incomingTxHash' => 'fixture-settlement',
            'payer' => 'fixture-merchant',
            'status' => $confirmed,
            'systemStatus' => $confirmed ? 'Done' : 'Failed',
            'amount' => '1.20',
            'currency' => $currency->code,
            'wallet' => ['id' => $walletRef],
            'blockchain' => 'test',
        ];
        foreach ([1, 2] as $delivery) {
            $this->assertSame(200, $this->sendEncryptedPayload($walletRef, $receipt)->status());
            $settled = $request->fresh();
            if (! $confirmed) {
                $this->assertSame(WithdrawalRequest::STATUS_FAILED, $settled->status);
                $this->assertSame(Payment::STATUS_FAILED, $settled->payment->status);
                $this->assertSame(Transaction::STATUS_FAILED, $settled->transaction->status);
                $this->assertSame(620, $wallet->fresh()->balance_minor);
                $this->assertSame([500, 380, 500, 620], LedgerEntry::where('wallet_id', $wallet->id)
                    ->orderBy('id')->pluck('balance_after_minor')->all());
                $this->assertRefundFinding($settled, 'multiple_refunds', 2);

                continue;
            }
            $this->assertSame(WithdrawalRequest::STATUS_CONFIRMED, $settled->status);
            $this->assertSame(Payment::STATUS_CONFIRMED, $settled->payment->status);
            $this->assertSame(Transaction::STATUS_CONFIRMED, $settled->transaction->status);
            $this->assertRefundFinding($settled, 'confirmed_with_refund');
            $this->assertSame(500, $wallet->fresh()->balance_minor);
            $this->assertSame([500, 380, 500], LedgerEntry::where('wallet_id', $wallet->id)
                ->orderBy('id')->pluck('balance_after_minor')->all());
        }
        $this->assertSame([WebhookInboxEvent::STATUS_PROCESSED], WebhookInboxEvent::pluck('status')->all());
        $type = $confirmed ? EventType::WITHDRAWAL_REQUEST_WEBHOOK_CONFIRMED : EventType::WITHDRAWAL_REQUEST_WEBHOOK_FAILED;
        $this->assertSame(1, \App\Models\Event::where('event_type', $type)->count());
        $this->assertSame($confirmed ? 1 : 2, \App\Models\Event::where('event_type', EventType::WITHDRAWAL_REQUEST_REFUND_ISSUED)->count());
        $this->assertSame(1, $client->accepted);
        Http::assertNothingSent();
    }
}
