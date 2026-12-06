<?php

namespace Tests\Feature;

use App\Jobs\ProjectSlotegratorTransactionToBetJob;
use App\Models\Bet;
use App\Models\Currency;
use App\Models\ExchangeRate;
use App\Models\Provider;
use App\Models\SlotegratorRollbackItem;
use App\Models\SlotegratorTransaction;
use App\Models\User;
use App\Models\Wallet;
use Tests\TestCase;
use Tests\Traits\RefreshAllDatabases;

class SlotegratorWebhookTest extends TestCase
{
    use RefreshAllDatabases;

    public function test_projection_creates_single_bet_for_same_round_transactions(): void
    {
        $provider = $this->createSlotegratorProvider();
        $user = User::factory()->create(['role' => 'player']);
        $currency = Currency::factory()->create(['code' => 'USD', 'precision' => 2]);
        $this->createSelectedFundsWallet($user, $currency, 10000);

        $betPayload = [
            'action' => 'bet',
            'amount' => '10.00',
            'currency' => 'USD',
            'game_uuid' => 'game-uuid-p1',
            'player_id' => (string) $user->id,
            'transaction_id' => 'proj-bet-1',
            'session_id' => 'session-proj-1',
            'type' => 'bet',
            'round_id' => 'round-proj-1',
        ];

        $winPayload = [
            'action' => 'win',
            'amount' => '4.00',
            'currency' => 'USD',
            'game_uuid' => 'game-uuid-p1',
            'player_id' => (string) $user->id,
            'transaction_id' => 'proj-win-1',
            'session_id' => 'session-proj-1',
            'type' => 'win',
            'round_id' => 'round-proj-1',
        ];

        $this->post('/api/hooks/slotegrator', $betPayload, $this->signedHeaders($betPayload, nonce: 'nonce-proj-bet-1'))->assertOk();
        $this->post('/api/hooks/slotegrator', $winPayload, $this->signedHeaders($winPayload, nonce: 'nonce-proj-win-1'))->assertOk();

        $this->assertDatabaseCount('bets', 1);

        $bet = Bet::query()->first();
        $this->assertNotNull($bet);
        $this->assertSame($provider->id, (int) $bet->provider_id);
        $this->assertSame($user->id, (int) $bet->player_id);
        $this->assertSame(1000, (int) $bet->bet_minor);
        $this->assertSame(400, (int) $bet->payout_minor);

        $this->assertDatabaseHas('slotegrator_transactions', [
            'provider_transaction_id' => 'proj-bet-1',
            'bet_id' => $bet->id,
        ], 'slotegrator');
        $this->assertDatabaseHas('slotegrator_transactions', [
            'provider_transaction_id' => 'proj-win-1',
            'bet_id' => $bet->id,
        ], 'slotegrator');
    }

    public function test_projection_handles_out_of_order_refund_then_bet(): void
    {
        $this->createSlotegratorProvider();
        $user = User::factory()->create(['role' => 'player']);
        $currency = Currency::factory()->create(['code' => 'USD', 'precision' => 2]);
        $this->createSelectedFundsWallet($user, $currency, 10000);

        $refundPayload = [
            'action' => 'refund',
            'amount' => '10.00',
            'currency' => 'USD',
            'game_uuid' => 'game-uuid-p2',
            'player_id' => (string) $user->id,
            'transaction_id' => 'proj-refund-1',
            'bet_transaction_id' => 'proj-bet-late-1',
            'session_id' => 'session-proj-2',
            'type' => 'bet',
            'round_id' => 'round-proj-2',
        ];

        $betPayload = [
            'action' => 'bet',
            'amount' => '10.00',
            'currency' => 'USD',
            'game_uuid' => 'game-uuid-p2',
            'player_id' => (string) $user->id,
            'transaction_id' => 'proj-bet-late-1',
            'session_id' => 'session-proj-2',
            'type' => 'bet',
            'round_id' => 'round-proj-2',
        ];

        $this->post('/api/hooks/slotegrator', $refundPayload, $this->signedHeaders($refundPayload, nonce: 'nonce-proj-refund-1'))->assertOk();
        $this->post('/api/hooks/slotegrator', $betPayload, $this->signedHeaders($betPayload, nonce: 'nonce-proj-bet-late-1'))->assertOk();

        $this->assertDatabaseCount('bets', 1);

        $bet = Bet::query()->first();
        $this->assertNotNull($bet);
        $this->assertSame(1000, (int) $bet->bet_minor);
        $this->assertSame(1000, (int) $bet->payout_minor);

        $this->assertDatabaseHas('slotegrator_transactions', [
            'provider_transaction_id' => 'proj-refund-1',
            'status' => SlotegratorTransaction::STATUS_PROCESSED,
            'bet_id' => $bet->id,
        ], 'slotegrator');
        $this->assertDatabaseHas('slotegrator_transactions', [
            'provider_transaction_id' => 'proj-bet-late-1',
            'status' => SlotegratorTransaction::STATUS_PROCESSED,
            'bet_id' => $bet->id,
        ], 'slotegrator');
    }

    public function test_projection_is_idempotent_for_duplicate_job_run(): void
    {
        $this->createSlotegratorProvider();
        $user = User::factory()->create(['role' => 'player']);
        $currency = Currency::factory()->create(['code' => 'USD', 'precision' => 2]);
        $this->createSelectedFundsWallet($user, $currency, 10000);

        $betPayload = [
            'action' => 'bet',
            'amount' => '10.00',
            'currency' => 'USD',
            'game_uuid' => 'game-uuid-p3',
            'player_id' => (string) $user->id,
            'transaction_id' => 'proj-dup-bet-1',
            'session_id' => 'session-proj-3',
            'type' => 'bet',
            'round_id' => 'round-proj-3',
        ];

        $this->post('/api/hooks/slotegrator', $betPayload, $this->signedHeaders($betPayload, nonce: 'nonce-proj-dup-bet-1'))->assertOk();

        $tx = SlotegratorTransaction::query()->where('provider_transaction_id', 'proj-dup-bet-1')->first();
        $this->assertNotNull($tx);

        ProjectSlotegratorTransactionToBetJob::dispatchSync((int) $tx->id);
        ProjectSlotegratorTransactionToBetJob::dispatchSync((int) $tx->id);

        $this->assertDatabaseCount('bets', 1);

        $bet = Bet::query()->first();
        $this->assertNotNull($bet);
        $this->assertSame(1000, (int) $bet->bet_minor);
        $this->assertSame(0, (int) $bet->payout_minor);

        $this->assertDatabaseHas('slotegrator_transactions', [
            'id' => $tx->id,
            'bet_id' => $bet->id,
        ], 'slotegrator');
    }

    public function test_balance_returns_current_wallet_balance(): void
    {
        $this->createSlotegratorProvider();
        $user = User::factory()->create(['role' => 'player']);
        $currency = Currency::factory()->create(['code' => 'USD', 'precision' => 2]);
        $this->createSelectedFundsWallet($user, $currency, 5712);

        $payload = [
            'action' => 'balance',
            'player_id' => (string) $user->id,
            'currency' => 'USD',
            'session_id' => 'session-1',
        ];

        $response = $this->post('/api/hooks/slotegrator', $payload, $this->signedHeaders($payload));

        $response->assertOk();
        $response->assertExactJson([
            'balance' => 57.12,
        ]);
    }

    public function test_balance_converts_selected_wallet_balance_to_payload_currency(): void
    {
        $this->createSlotegratorProvider();
        $user = User::factory()->create(['role' => 'player']);
        $walletCurrency = Currency::factory()->create(['code' => 'EUR', 'precision' => 2]);
        $payloadCurrency = Currency::factory()->create(['code' => 'USD', 'precision' => 2]);
        $this->createSelectedFundsWallet($user, $walletCurrency, 10000);

        ExchangeRate::query()->create([
            'base_currency_id' => $walletCurrency->id,
            'quote_currency_id' => $payloadCurrency->id,
            'rate' => '1.2',
            'fetched_at' => now(),
        ]);

        $payload = [
            'action' => 'balance',
            'player_id' => (string) $user->id,
            'currency' => 'USD',
            'session_id' => 'session-fx-balance-1',
        ];

        $response = $this->post('/api/hooks/slotegrator', $payload, $this->signedHeaders($payload, nonce: 'nonce-fx-balance-1'));

        $response->assertOk();
        $response->assertExactJson([
            'balance' => 120.0,
        ]);
    }

    public function test_invalid_signature_returns_internal_error(): void
    {
        $this->createSlotegratorProvider();
        $user = User::factory()->create(['role' => 'player']);
        $currency = Currency::factory()->create(['code' => 'USD', 'precision' => 2]);
        $this->createSelectedFundsWallet($user, $currency, 1000);

        $payload = [
            'action' => 'balance',
            'player_id' => (string) $user->id,
            'currency' => 'USD',
        ];

        $headers = $this->signedHeaders($payload);
        $headers['X-Sign'] = 'invalid';

        $response = $this->post('/api/hooks/slotegrator', $payload, $headers);

        $response->assertOk();
        $response->assertExactJson([
            'error_code' => 'INTERNAL_ERROR',
            'error_description' => 'Invalid sign.',
        ]);
    }

    public function test_unknown_string_player_id_returns_provider_error_response(): void
    {
        $this->createSlotegratorProvider();
        Currency::factory()->create(['code' => 'EUR', 'precision' => 2]);

        $payload = [
            'action' => 'balance',
            'player_id' => '8c78f1b6216a4d79b2b5d2c461c7334b',
            'currency' => 'EUR',
            'session_id' => 'session-self-validate',
        ];

        $response = $this->post('/api/hooks/slotegrator', $payload, $this->signedHeaders($payload, nonce: 'nonce-unknown-player'));

        $response->assertOk();
        $response->assertExactJson([
            'error_code' => 'INTERNAL_ERROR',
            'error_description' => 'Player not found.',
        ]);
    }

    public function test_bet_is_idempotent_by_provider_transaction_id(): void
    {
        $this->createSlotegratorProvider();
        $user = User::factory()->create(['role' => 'player']);
        $currency = Currency::factory()->create(['code' => 'USD', 'precision' => 2]);
        $wallet = $this->createSelectedFundsWallet($user, $currency, 10000);

        $payload = [
            'action' => 'bet',
            'amount' => '10.00',
            'currency' => 'USD',
            'game_uuid' => 'game-uuid-1',
            'player_id' => (string) $user->id,
            'transaction_id' => 'bet-1',
            'session_id' => 'session-1',
            'type' => 'bet',
            'round_id' => 'round-1',
        ];

        $first = $this->post('/api/hooks/slotegrator', $payload, $this->signedHeaders($payload, nonce: 'nonce-bet-1'));
        $second = $this->post('/api/hooks/slotegrator', $payload, $this->signedHeaders($payload, nonce: 'nonce-bet-2'));

        $first->assertOk();
        $second->assertOk();
        $this->assertSame($first->json('transaction_id'), $second->json('transaction_id'));
        $this->assertSame(9000, $wallet->fresh()->balance_minor);
        $this->assertDatabaseCount('transactions', 1);
        $this->assertDatabaseCount('ledger_entries', 1);
        $this->assertDatabaseHas('slotegrator_transactions', [
            'provider_transaction_id' => 'bet-1',
            'action' => 'bet',
            'status' => SlotegratorTransaction::STATUS_PROCESSED,
        ], 'slotegrator');
        $this->assertDatabaseHas('transactions', [
            'transaction_scope' => 'game',
            'type' => 'withdrawal',
            'idempotency_key' => 'slotegrator:bet:bet-1',
        ]);
    }

    public function test_bet_converts_payload_amount_into_selected_wallet_currency(): void
    {
        $this->createSlotegratorProvider();
        $user = User::factory()->create(['role' => 'player']);
        $walletCurrency = Currency::factory()->create(['code' => 'EUR', 'precision' => 2]);
        $payloadCurrency = Currency::factory()->create(['code' => 'USD', 'precision' => 2]);
        $wallet = $this->createSelectedFundsWallet($user, $walletCurrency, 10000);

        ExchangeRate::query()->create([
            'base_currency_id' => $payloadCurrency->id,
            'quote_currency_id' => $walletCurrency->id,
            'rate' => '0.5',
            'fetched_at' => now(),
        ]);

        $payload = [
            'action' => 'bet',
            'amount' => '10.00',
            'currency' => 'USD',
            'game_uuid' => 'game-uuid-fx-bet-1',
            'player_id' => (string) $user->id,
            'transaction_id' => 'fx-bet-1',
            'session_id' => 'session-fx-bet-1',
            'type' => 'bet',
            'round_id' => 'round-fx-bet-1',
        ];

        $response = $this->post('/api/hooks/slotegrator', $payload, $this->signedHeaders($payload, nonce: 'nonce-fx-bet-1'));

        $response->assertOk();
        $response->assertExactJson([
            'balance' => 190.0,
            'transaction_id' => $response->json('transaction_id'),
        ]);

        $this->assertSame(9500, $wallet->fresh()->balance_minor);
        $this->assertDatabaseHas('transactions', [
            'transaction_scope' => 'game',
            'idempotency_key' => 'slotegrator:bet:fx-bet-1',
            'amount' => 500,
        ]);
    }

    public function test_bet_returns_internal_error_when_exchange_rate_is_missing(): void
    {
        $this->createSlotegratorProvider();
        $user = User::factory()->create(['role' => 'player']);
        $walletCurrency = Currency::factory()->create(['code' => 'EUR', 'precision' => 2]);
        Currency::factory()->create(['code' => 'USD', 'precision' => 2]);
        $wallet = $this->createSelectedFundsWallet($user, $walletCurrency, 10000);

        $payload = [
            'action' => 'bet',
            'amount' => '10.00',
            'currency' => 'USD',
            'game_uuid' => 'game-uuid-fx-bet-missing-rate',
            'player_id' => (string) $user->id,
            'transaction_id' => 'fx-bet-missing-rate-1',
            'session_id' => 'session-fx-bet-missing-rate-1',
            'type' => 'bet',
            'round_id' => 'round-fx-bet-missing-rate-1',
        ];

        $response = $this->post('/api/hooks/slotegrator', $payload, $this->signedHeaders($payload, nonce: 'nonce-fx-bet-missing-rate-1'));

        $response->assertOk();
        $response->assertJsonPath('error_code', 'INTERNAL_ERROR');
        $this->assertSame(10000, $wallet->fresh()->balance_minor);
    }

    public function test_bet_rejects_amount_with_fraction_longer_than_currency_precision(): void
    {
        $this->createSlotegratorProvider();
        $user = User::factory()->create(['role' => 'player']);
        $currency = Currency::factory()->create(['code' => 'EUR', 'precision' => 2]);
        $wallet = $this->createSelectedFundsWallet($user, $currency, 1000);

        $payload = [
            'action' => 'bet',
            'amount' => '1.4490',
            'currency' => 'EUR',
            'game_uuid' => 'game-uuid-4dp-bet-1',
            'player_id' => (string) $user->id,
            'transaction_id' => 'bet-4dp-1',
            'session_id' => 'session-4dp-1',
            'type' => 'bet',
            'round_id' => 'round-4dp-1',
        ];

        $response = $this->post('/api/hooks/slotegrator', $payload, $this->signedHeaders($payload, nonce: 'nonce-bet-4dp-1'));

        $response->assertOk();
        $response->assertExactJson([
            'error_code' => 'INTERNAL_ERROR',
            'error_description' => 'Invalid amount precision.',
        ]);
        $this->assertSame(1000, $wallet->fresh()->balance_minor);
    }

    public function test_pending_refund_is_resolved_when_bet_arrives_later(): void
    {
        $this->createSlotegratorProvider();
        $user = User::factory()->create(['role' => 'player']);
        $currency = Currency::factory()->create(['code' => 'USD', 'precision' => 2]);
        $wallet = $this->createSelectedFundsWallet($user, $currency, 10000);

        $refundPayload = [
            'action' => 'refund',
            'amount' => '10.00',
            'currency' => 'USD',
            'game_uuid' => 'game-uuid-1',
            'player_id' => (string) $user->id,
            'transaction_id' => 'refund-1',
            'bet_transaction_id' => 'bet-late-1',
            'session_id' => 'session-1',
            'type' => 'bet',
            'round_id' => 'round-1',
        ];

        $refundResponse = $this->post('/api/hooks/slotegrator', $refundPayload, $this->signedHeaders($refundPayload, nonce: 'nonce-refund-1'));

        $refundResponse->assertOk();
        $this->assertSame(100.0, (float) $refundResponse->json('balance'));

        $this->assertDatabaseHas('slotegrator_transactions', [
            'provider_transaction_id' => 'refund-1',
            'status' => SlotegratorTransaction::STATUS_PENDING_RESOLUTION,
        ], 'slotegrator');

        $betPayload = [
            'action' => 'bet',
            'amount' => '10.00',
            'currency' => 'USD',
            'game_uuid' => 'game-uuid-1',
            'player_id' => (string) $user->id,
            'transaction_id' => 'bet-late-1',
            'session_id' => 'session-1',
            'type' => 'bet',
            'round_id' => 'round-1',
        ];

        $betResponse = $this->post('/api/hooks/slotegrator', $betPayload, $this->signedHeaders($betPayload, nonce: 'nonce-bet-late-1'));

        $betResponse->assertOk();
        $this->assertSame(10000, $wallet->fresh()->balance_minor);
        $this->assertDatabaseHas('slotegrator_transactions', [
            'provider_transaction_id' => 'refund-1',
            'status' => SlotegratorTransaction::STATUS_PROCESSED,
        ], 'slotegrator');
        $this->assertDatabaseHas('transactions', [
            'transaction_scope' => 'game',
            'idempotency_key' => 'slotegrator:bet:bet-late-1',
        ]);
        $this->assertDatabaseHas('transactions', [
            'transaction_scope' => 'game',
            'idempotency_key' => 'slotegrator:refund:refund-1',
        ]);
        $this->assertDatabaseCount('transactions', 2);
    }

    public function test_refund_for_failed_bet_does_not_credit_balance(): void
    {
        $this->createSlotegratorProvider();
        $user = User::factory()->create(['role' => 'player']);
        $currency = Currency::factory()->create(['code' => 'EUR', 'precision' => 2]);
        $wallet = $this->createSelectedFundsWallet($user, $currency, 2093);

        $betPayload = [
            'action' => 'bet',
            'amount' => '21.93',
            'currency' => 'EUR',
            'game_uuid' => 'game-uuid-refund-failed-bet',
            'player_id' => (string) $user->id,
            'transaction_id' => 'failed-bet-1',
            'session_id' => 'session-refund-failed-bet',
            'type' => 'bet',
            'round_id' => 'round-refund-failed-bet',
        ];

        $this->post('/api/hooks/slotegrator', $betPayload, $this->signedHeaders($betPayload, nonce: 'nonce-failed-bet-1'))
            ->assertOk()
            ->assertJsonPath('error_code', 'INSUFFICIENT_FUNDS');

        $refundPayload = [
            'action' => 'refund',
            'amount' => '21.93',
            'currency' => 'EUR',
            'game_uuid' => 'game-uuid-refund-failed-bet',
            'player_id' => (string) $user->id,
            'transaction_id' => 'refund-after-failed-bet-1',
            'bet_transaction_id' => 'failed-bet-1',
            'session_id' => 'session-refund-failed-bet',
            'round_id' => 'round-refund-failed-bet',
        ];

        $this->post('/api/hooks/slotegrator', $refundPayload, $this->signedHeaders($refundPayload, nonce: 'nonce-refund-after-failed-bet-1'))
            ->assertOk()
            ->assertJsonPath('balance', 20.93);

        $this->assertSame(2093, $wallet->fresh()->balance_minor);
        $this->assertDatabaseMissing('transactions', [
            'idempotency_key' => 'slotegrator:refund:refund-after-failed-bet-1',
        ]);
        $this->assertDatabaseHas('slotegrator_transactions', [
            'provider_transaction_id' => 'refund-after-failed-bet-1',
            'status' => SlotegratorTransaction::STATUS_PENDING_RESOLUTION,
        ], 'slotegrator');
    }

    public function test_rollback_reverses_only_explicit_transactions(): void
    {
        $this->createSlotegratorProvider();
        $user = User::factory()->create(['role' => 'player']);
        $currency = Currency::factory()->create(['code' => 'USD', 'precision' => 2]);
        $wallet = $this->createSelectedFundsWallet($user, $currency, 10000);

        $betPayload = [
            'action' => 'bet',
            'amount' => '10.00',
            'currency' => 'USD',
            'game_uuid' => 'game-uuid-1',
            'player_id' => (string) $user->id,
            'transaction_id' => 'rollback-bet-1',
            'session_id' => 'session-1',
            'type' => 'bet',
            'round_id' => 'round-1',
        ];
        $winPayload = [
            'action' => 'win',
            'amount' => '4.00',
            'currency' => 'USD',
            'game_uuid' => 'game-uuid-1',
            'player_id' => (string) $user->id,
            'transaction_id' => 'rollback-win-1',
            'session_id' => 'session-1',
            'type' => 'win',
            'round_id' => 'round-1',
        ];

        $this->post('/api/hooks/slotegrator', $betPayload, $this->signedHeaders($betPayload, nonce: 'nonce-rb-bet'));
        $this->post('/api/hooks/slotegrator', $winPayload, $this->signedHeaders($winPayload, nonce: 'nonce-rb-win'));
        $this->assertSame(9400, $wallet->fresh()->balance_minor);

        $rollbackPayload = [
            'action' => 'rollback',
            'currency' => 'USD',
            'game_uuid' => 'game-uuid-1',
            'player_id' => (string) $user->id,
            'transaction_id' => 'rollback-parent-1',
            'session_id' => 'session-1',
            'type' => 'rollback',
            'round_id' => 'round-1',
            'rollback_transactions' => [
                [
                    'action' => 'bet',
                    'amount' => '10.00',
                    'transaction_id' => 'rollback-bet-1',
                    'type' => 'bet',
                ],
                [
                    'action' => 'win',
                    'amount' => '4.00',
                    'transaction_id' => 'rollback-win-1',
                    'type' => 'win',
                ],
            ],
        ];

        $rollbackResponse = $this->post('/api/hooks/slotegrator', $rollbackPayload, $this->signedHeaders($rollbackPayload, nonce: 'nonce-rb-parent'));

        $rollbackResponse->assertOk();
        $rollbackResponse->assertJsonCount(2, 'rollback_transactions');
        $this->assertSame(10000, $wallet->fresh()->balance_minor);
        $this->assertDatabaseHas('slotegrator_transactions', [
            'provider_transaction_id' => 'rollback-parent-1',
            'status' => SlotegratorTransaction::STATUS_PROCESSED,
        ], 'slotegrator');
        $this->assertDatabaseHas('slotegrator_rollback_items', [
            'provider_transaction_id' => 'rollback-bet-1',
            'status' => SlotegratorRollbackItem::STATUS_PROCESSED,
        ], 'slotegrator');
        $this->assertDatabaseHas('slotegrator_rollback_items', [
            'provider_transaction_id' => 'rollback-win-1',
            'status' => SlotegratorRollbackItem::STATUS_PROCESSED,
        ], 'slotegrator');
    }

    private function createSlotegratorProvider(): Provider
    {
        return Provider::query()->create([
            'name' => 'Slotegrator',
            'slug' => 'slotegrator',
            'type' => Provider::TYPE_GAME,
            'is_active' => true,
            'config' => [
                'slotegrator' => [
                    'base_url' => 'https://example.com',
                    'merchant_id' => 'merchant-1',
                    'merchant_key' => 'merchant-secret',
                    'timeout' => 30,
                    'verify_ssl' => true,
                ],
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, string>
     */
    private function signedHeaders(array $payload, ?string $nonce = null): array
    {
        $nonce ??= 'nonce-'.bin2hex(random_bytes(4));
        $headers = [
            'X-Merchant-Id' => 'merchant-1',
            'X-Timestamp' => (string) now()->timestamp,
            'X-Nonce' => $nonce,
        ];

        $merged = array_merge($payload, $headers);
        ksort($merged);

        $headers['X-Sign'] = hash_hmac('sha1', http_build_query($merged), 'merchant-secret');

        return $headers;
    }

    private function createSelectedFundsWallet(User $user, Currency $currency, int $balanceMinor): Wallet
    {
        $wallet = Wallet::factory()->create([
            'user_id' => $user->id,
            'currency_id' => $currency->id,
            'type' => Wallet::TYPE_FUNDS,
            'balance_minor' => $balanceMinor,
        ]);

        $user->forceFill([
            'selected_wallet_id' => $wallet->id,
        ])->save();

        return $wallet;
    }
}
