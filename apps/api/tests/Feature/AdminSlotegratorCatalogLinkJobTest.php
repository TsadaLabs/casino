<?php

namespace Tests\Feature;

use App\Jobs\LinkSlotegratorCatalogJob;
use App\Models\Category;
use App\Models\Currency;
use App\Models\Game;
use App\Models\Provider;
use App\Models\Publisher;
use App\Models\SlotegratorGame;
use App\Models\SlotegratorSyncRun;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use Tests\Traits\RefreshAllDatabases;

class AdminSlotegratorCatalogLinkJobTest extends TestCase
{
    use RefreshAllDatabases;

    private function createSlotegratorProvider(): Provider
    {
        return Provider::query()->create([
            'name' => 'Slotegrator',
            'slug' => 'slotegrator',
            'type' => Provider::TYPE_GAME,
            'is_active' => true,
            'config' => [
                'slotegrator' => [
                    'base_url' => 'https://slotegrator.example.test/api/v1',
                    'merchant_id' => 'merchant-id',
                    'merchant_key' => 'merchant-key',
                    'timeout' => 10,
                    'verify_ssl' => false,
                ],
            ],
        ]);
    }

    private function createCatalogLinkRun(): SlotegratorSyncRun
    {
        return SlotegratorSyncRun::query()->create([
            'resource' => SlotegratorSyncRun::RESOURCE_CATALOG_LINK,
            'status' => SlotegratorSyncRun::STATUS_QUEUED,
            'per_page' => 100,
            'current_page' => 1,
            'processed_items' => 0,
            'total_items' => 0,
            'failed_items' => 0,
            'meta' => [],
        ]);
    }

    public function test_catalog_link_assigns_provider_capitalizes_category_and_syncs_currencies_from_limits(): void
    {
        Storage::fake('s3');

        $slotegratorProvider = $this->createSlotegratorProvider();

        $eur = Currency::factory()->create(['code' => 'EUR']);
        $usd = Currency::factory()->create(['code' => 'USD']);

        $oldPublisher = Publisher::factory()->create();
        $existingGame = Game::factory()->create([
            'name' => 'Ocean Spin',
            'publisher_id' => $oldPublisher->id,
            'provider_id' => null,
        ]);
        $existingGame->currencies()->sync([$usd->id]);

        SlotegratorGame::query()->create([
            'uuid' => 'uuid-ocean-spin',
            'name' => 'Ocean Spin Mobile',
            'image' => 'https://cdn.example.test/ocean spin.jpg',
            'type' => 'video slots',
            'provider' => 'AmigoGaming',
            'technology' => 'html5',
            'has_lobby' => true,
            'is_mobile' => true,
            'has_freespins' => false,
            'has_tables' => false,
            'freespin_valid_until_full_day' => false,
            'label' => null,
            'parameters' => [],
            'is_active' => true,
        ]);

        Http::fake([
            'https://slotegrator.example.test/api/v1/limits*' => Http::response([
                [
                    'amount' => '0',
                    'currency' => 'eur',
                    'providers' => ['AmigoGaming'],
                ],
                [
                    'amount' => '100',
                    'currency' => 'USD',
                    'providers' => ['AnotherProvider'],
                ],
            ], 200),
            'https://cdn.example.test/*' => Http::response('image-bytes', 200, [
                'Content-Type' => 'image/jpeg',
            ]),
        ]);

        $run = $this->createCatalogLinkRun();

        app()->call([new LinkSlotegratorCatalogJob($run->id), 'handle']);

        $run->refresh();
        $existingGame->refresh();

        $this->assertSame(SlotegratorSyncRun::STATUS_COMPLETED, $run->status);
        $this->assertSame($slotegratorProvider->id, (int) $existingGame->provider_id);

        $currencyIds = $existingGame->currencies()->pluck('currencies.id')->all();
        $this->assertSame([$eur->id], $currencyIds);

        $category = Category::query()->where('name', 'Video slots')->first();
        $this->assertNotNull($category);

        $this->assertDatabaseHas('category_game', [
            'game_id' => $existingGame->id,
            'category_id' => $category->id,
        ]);

        $slotegratorGame = SlotegratorGame::query()->where('uuid', 'uuid-ocean-spin')->firstOrFail();
        $this->assertSame($existingGame->id, (int) $slotegratorGame->game_id);

        $existingGame->load('images.variants');
        $this->assertNotNull($existingGame->primaryImageUrl());
        $this->assertStringContainsString('/games/'.$existingGame->id.'/', (string) $existingGame->primaryImageUrl());

        $expectedPath = 'games/'.$existingGame->id.'/'.hash('sha256', 'https://cdn.example.test/ocean%20spin.jpg').'.jpg';
        $this->assertTrue(Storage::disk('s3')->exists($expectedPath));
    }

    public function test_catalog_link_fails_before_processing_when_limits_request_fails(): void
    {
        $this->createSlotegratorProvider();

        SlotegratorGame::query()->create([
            'uuid' => 'uuid-limits-fail',
            'name' => 'Failing Limits Game',
            'image' => null,
            'type' => 'slots',
            'provider' => 'AmigoGaming',
            'technology' => 'html5',
            'has_lobby' => false,
            'is_mobile' => false,
            'has_freespins' => false,
            'has_tables' => false,
            'freespin_valid_until_full_day' => false,
            'label' => null,
            'parameters' => [],
            'is_active' => true,
        ]);

        Http::fake([
            'https://slotegrator.example.test/api/v1/limits*' => Http::response([
                'message' => 'upstream fail',
            ], 500),
        ]);

        $run = $this->createCatalogLinkRun();

        app()->call([new LinkSlotegratorCatalogJob($run->id), 'handle']);

        $run->refresh();

        $this->assertSame(SlotegratorSyncRun::STATUS_FAILED, $run->status);
        $this->assertSame(0, (int) $run->processed_items);
        $this->assertSame(1, (int) $run->failed_items);
        $this->assertStringContainsString('/limits', (string) $run->last_error);
    }

    public function test_catalog_link_ignores_inactive_slotegrator_games(): void
    {
        $this->createSlotegratorProvider();

        $eur = Currency::factory()->create(['code' => 'EUR']);

        SlotegratorGame::query()->create([
            'uuid' => 'uuid-active',
            'name' => 'Active Catalog Game',
            'image' => null,
            'type' => 'slots',
            'provider' => 'AmigoGaming',
            'technology' => 'html5',
            'has_lobby' => false,
            'is_mobile' => false,
            'has_freespins' => false,
            'has_tables' => false,
            'freespin_valid_until_full_day' => false,
            'label' => null,
            'parameters' => [],
            'is_active' => true,
        ]);

        SlotegratorGame::query()->create([
            'uuid' => 'uuid-inactive',
            'name' => 'Inactive Catalog Game',
            'image' => null,
            'type' => 'slots',
            'provider' => 'AmigoGaming',
            'technology' => 'html5',
            'has_lobby' => false,
            'is_mobile' => false,
            'has_freespins' => false,
            'has_tables' => false,
            'freespin_valid_until_full_day' => false,
            'label' => null,
            'parameters' => [],
            'is_active' => false,
        ]);

        Http::fake([
            'https://slotegrator.example.test/api/v1/limits*' => Http::response([
                [
                    'amount' => '0',
                    'currency' => 'EUR',
                    'providers' => ['AmigoGaming'],
                ],
            ], 200),
        ]);

        $run = $this->createCatalogLinkRun();

        app()->call([new LinkSlotegratorCatalogJob($run->id), 'handle']);

        $run->refresh();

        $this->assertSame(SlotegratorSyncRun::STATUS_COMPLETED, $run->status);
        $this->assertSame(1, (int) $run->processed_items);

        $active = SlotegratorGame::query()->where('uuid', 'uuid-active')->firstOrFail();
        $inactive = SlotegratorGame::query()->where('uuid', 'uuid-inactive')->firstOrFail();

        $this->assertNotNull($active->game_id);
        $this->assertNull($inactive->game_id);

        $linkedGame = Game::query()->findOrFail((int) $active->game_id);
        $linkedCurrencyIds = $linkedGame->currencies()->pluck('currencies.id')->all();
        $this->assertSame([$eur->id], $linkedCurrencyIds);
    }
}
