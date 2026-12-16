<?php

namespace Tests\Feature;

use App\Models\Bonus;
use App\Models\Currency;
use App\Support\Bonus\BonusStatus;
use App\Support\Bonus\BonusType;
use PHPUnit\Framework\Attributes\Group;
use Tests\CatalogTestCase;

#[Group('catalog-contract')]
class PublicBonusTest extends CatalogTestCase
{
    public function test_index_returns_only_active_bonuses_with_cursor_pagination(): void
    {
        $currency = Currency::factory()->create([
            'code' => 'USD',
            'name' => 'US Dollar',
            'symbol' => '$',
        ]);

        Bonus::query()->create([
            'code' => 'ACTIVE_ONE',
            'name' => 'Active One',
            'type' => BonusType::DEPOSIT,
            'status' => BonusStatus::ACTIVE,
            'currency_id' => $currency->id,
            'percentage' => 100,
            'min_deposit_amount_minor' => 1000,
        ]);

        Bonus::query()->create([
            'code' => 'ACTIVE_TWO',
            'name' => 'Active Two',
            'type' => BonusType::CASHBACK,
            'status' => BonusStatus::ACTIVE,
            'currency_id' => $currency->id,
            'percentage' => 10,
        ]);

        Bonus::query()->create([
            'code' => 'INACTIVE_ONE',
            'name' => 'Inactive One',
            'type' => BonusType::NO_DEPOSIT,
            'status' => BonusStatus::INACTIVE,
        ]);

        $response = $this->getJson('/api/public/bonuses?per_page=1');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonStructure([
            'data' => [
                '*' => ['id', 'code', 'name', 'type', 'status', 'currency'],
            ],
            'links' => ['first', 'last', 'prev', 'next'],
            'meta' => ['path', 'per_page', 'next_cursor', 'prev_cursor'],
        ]);

        $response->assertJsonMissing(['code' => 'INACTIVE_ONE']);

        $nextCursor = $response->json('meta.next_cursor');
        $this->assertNotNull($nextCursor);

        $secondPageResponse = $this->getJson('/api/public/bonuses?per_page=1&cursor='.urlencode((string) $nextCursor));
        $secondPageResponse->assertOk();
        $secondPageResponse->assertJsonCount(1, 'data');
        $secondPageResponse->assertJsonMissing(['code' => 'INACTIVE_ONE']);
    }

    public function test_fractional_terms_and_deleted_bonuses(): void
    {
        $bonus = Bonus::create([
            'code' => 'FRACTION', 'name' => 'Fraction', 'type' => BonusType::DEPOSIT,
            'status' => BonusStatus::ACTIVE, 'percentage' => '12.25', 'wagering_multiplier' => '3.50',
        ]);
        $this->getJson('/api/public/bonuses')->assertOk()
            ->assertJsonPath('data.0.percentage', 12.25)
            ->assertJsonPath('data.0.wagering_multiplier', 3.5)
            ->assertJsonPath('data.0.currency', null);
        $bonus->delete();
        $this->getJson('/api/public/bonuses')->assertOk()->assertJsonCount(0, 'data');
    }
}
