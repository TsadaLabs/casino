<?php

namespace Tests\Feature;

use App\Models\Bet;
use App\Models\Currency;
use App\Models\Provider;
use App\Models\SlotegratorTransaction;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use Tests\CatalogTestCase;

#[Group('catalog-contract')]
class PlayerBetReadTest extends CatalogTestCase
{
    private function bets(): array
    {
        $player = User::factory()->create(['role' => 'player']);
        $other = User::factory()->create(['role' => 'player']);
        $currency = Currency::factory()->create(['code' => 'USDT', 'precision' => 6]);
        $provider = Provider::factory()->create(['slug' => Bet::PROVIDER_SLOTEGRATOR, 'type' => Provider::TYPE_GAME]);
        $rows = [];
        foreach ([$player, $player, $other] as $i => $owner) {
            $rows[] = Bet::query()->create([
                'provider_id' => $provider->id, 'player_id' => $owner->id, 'currency_id' => $currency->id,
                'status' => $i === 0 ? Bet::STATUS_OPEN : Bet::STATUS_CLOSED, 'is_closed' => $i !== 0,
                'bet_minor' => 1000001, 'payout_minor' => $i === 2 ? 3000000 : 0,
                'has_final_flag' => $i === 2, 'meta' => ['round' => $i], 'last_transaction_at' => '2025-01-03 15:00:00',
            ]);
        }
        foreach ($rows as $item) {
            foreach ([1, 2] as $step) {
                SlotegratorTransaction::query()->create([
                    'bet_id' => $item->id, 'player_id' => (string) $item->player_id, 'currency_code' => $currency->code,
                    'action' => SlotegratorTransaction::ACTION_BET, 'status' => SlotegratorTransaction::STATUS_PROCESSED,
                    'provider_transaction_id' => 'fixture-'.$item->id.'-'.$step, 'amount_minor' => $step,
                    'raw_amount' => '0.00000'.$step, 'request_payload' => ['internal' => true],
                ]);
            }
        }

        return [$player, $provider, $rows];
    }

    public function test_admin_bets_list_and_provider_details_across_players(): void
    {
        [$player, $provider, $rows] = $this->bets();
        $base = '/api/admin/bets';
        $path = $base.'/'.$rows[2]->id;
        $this->getJson($base)->assertUnauthorized();
        $this->withToken($player->createToken('fixture')->plainTextToken);
        $this->getJson($base)->assertForbidden();
        $this->getJson($path)->assertForbidden();
        $this->app['auth']->forgetGuards();
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $this->withToken($admin->createToken('fixture')->plainTextToken);
        $first = $this->getJson($base.'?per_page=1')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $rows[2]->id)->assertJsonPath('data.0.has_final_flag', true);
        $this->getJson($base.'?per_page=1&cursor='.$first->json('meta.next_cursor'))
            ->assertOk()->assertJsonPath('data.0.id', $rows[1]->id);
        $this->getJson($base.'?player_id='.$player->id.'&max_payout_minor=0&min_bet_minor=1000001')
            ->assertOk()->assertJsonCount(2, 'data');
        $this->getJson($base.'?is_closed=1&from=2025-01-03&to=2025-01-03&min_payout_minor=3000000&provider_id='.$provider->id)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.meta.round', 2);
        $this->getJson($base.'?max_bet_minor=1000000')->assertOk()->assertJsonCount(0, 'data');
        foreach (['status=unknown', 'max_bet_minor=bad', 'player_id=999999', 'game_id=999999'] as $query) {
            $this->getJson($base.'?'.$query)->assertUnprocessable();
        }
        $this->getJson($base.'/999999')->assertNotFound();
        $this->getJson($path.'?transactions_per_page=201')->assertUnprocessable();
        $this->getJson($path.'?transactions_per_page=1')->assertOk()
            ->assertJsonPath('bet.player_id', $rows[2]->player_id)->assertJsonCount(1, 'transactions')
            ->assertJsonPath('transactions.0.amount_minor', 2)->assertJsonMissingPath('transactions.0.request_payload');
    }

    public function test_bet_history_and_provider_details_are_limited_to_the_owner(): void
    {
        [$player, $provider, $rows] = $this->bets();
        $base = '/api/player/bets';
        $this->getJson($base)->assertUnauthorized();
        $this->withToken($player->createToken('contract')->plainTextToken);
        $first = $this->getJson($base.'?per_page=1')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $rows[1]->id)->assertJsonPath('data.0.bet', '1.000001')
            ->assertJsonPath('data.0.payout', '0.000000');
        $this->getJson($base.'?per_page=1&cursor='.$first->json('meta.next_cursor'))
            ->assertOk()->assertJsonPath('data.0.id', $rows[0]->id);
        $this->getJson($base.'?is_closed=1&from=2025-01-03&to=2025-01-03')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($base.'?status=open&provider_id='.$provider->id)->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($base.'?status=unknown')->assertUnprocessable();
        $this->getJson($base.'/'.$rows[2]->id)->assertNotFound();
        $this->getJson($base.'/999999')->assertNotFound();
        $path = $base.'/'.$rows[0]->id;
        $this->getJson($path.'?transactions_per_page=201')->assertUnprocessable();
        $this->getJson($path.'?transactions_per_page=1')->assertOk()
            ->assertJsonMissingPath('bet.meta')->assertJsonPath('bet.id', $rows[0]->id)->assertJsonCount(1, 'transactions')
            ->assertJsonPath('transactions.0.amount_minor', 2)->assertJsonMissingPath('transactions.0.request_payload');
    }
}
