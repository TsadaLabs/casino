<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Currency;
use App\Models\Game;
use App\Models\Provider;
use App\Models\Publisher;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Traits\RefreshAllDatabases;

class AdminCatalogCrudTest extends TestCase
{
    use RefreshAllDatabases;

    private function actingAsAdmin(): User
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Sanctum::actingAs($admin);

        return $admin;
    }

    public function test_guest_cannot_access_catalog_crud_endpoints(): void
    {
        $category = Category::factory()->create();

        $this->getJson('/api/admin/categories')->assertUnauthorized();
        $this->putJson('/api/admin/categories/'.$category->id.'/games', ['game_ids' => []])->assertUnauthorized();
        $this->getJson('/api/admin/providers')->assertUnauthorized();
        $this->getJson('/api/admin/publishers')->assertUnauthorized();
        $this->getJson('/api/admin/games')->assertUnauthorized();
    }

    public function test_non_admin_cannot_access_catalog_crud_endpoints(): void
    {
        $category = Category::factory()->create();
        $user = User::factory()->create(['role' => 'player']);
        Sanctum::actingAs($user);

        $this->getJson('/api/admin/categories')->assertForbidden();
        $this->putJson('/api/admin/categories/'.$category->id.'/games', ['game_ids' => []])->assertForbidden();
        $this->getJson('/api/admin/providers')->assertForbidden();
        $this->getJson('/api/admin/publishers')->assertForbidden();
        $this->getJson('/api/admin/games')->assertForbidden();
    }

    public function test_admin_can_disable_games_without_images(): void
    {
        $this->actingAsAdmin();

        $publisher = Publisher::factory()->create();

        $gameWithoutImages = Game::factory()->create([
            'publisher_id' => $publisher->id,
            'is_active' => true,
        ]);
        $gameWithImageUrl = Game::factory()->withImage('https://example.com/game.jpg')->create([
            'publisher_id' => $publisher->id,
            'is_active' => true,
        ]);
        $gameWithStoredImage = Game::factory()->create([
            'publisher_id' => $publisher->id,
            'is_active' => true,
        ]);
        $alreadyDisabledGame = Game::factory()->create([
            'publisher_id' => $publisher->id,
            'is_active' => false,
        ]);

        $storedImage = $gameWithStoredImage->images()->create(['is_primary' => true]);
        $storedImage->variants()->create([
            'width' => 320,
            'height' => 480,
            'url' => 'https://cdn.example.com/games/'.$gameWithStoredImage->id.'/image.jpg',
        ]);

        $response = $this->postJson('/api/admin/games/disable-without-images', [
            'confirm' => true,
        ]);

        $response->assertOk()
            ->assertJsonPath('data.disabled_games', 1);

        $this->assertDatabaseHas('games', [
            'id' => $gameWithoutImages->id,
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('games', [
            'id' => $gameWithImageUrl->id,
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('games', [
            'id' => $gameWithStoredImage->id,
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('games', [
            'id' => $alreadyDisabledGame->id,
            'is_active' => false,
        ]);
    }

    public function test_admin_can_sync_games_for_category(): void
    {
        $this->actingAsAdmin();

        $publisher = Publisher::factory()->create();
        $category = Category::factory()->create();
        $anotherCategory = Category::factory()->create();

        $gameA = Game::factory()->create(['publisher_id' => $publisher->id]);
        $gameB = Game::factory()->create(['publisher_id' => $publisher->id]);
        $gameC = Game::factory()->create(['publisher_id' => $publisher->id]);

        $category->games()->sync([$gameA->id, $gameB->id]);
        $anotherCategory->games()->sync([$gameB->id, $gameC->id]);

        $response = $this->putJson('/api/admin/categories/'.$category->id.'/games', [
            'game_ids' => [$gameB->id, $gameC->id],
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.id', $category->id);
        $response->assertJsonPath('data.games_count', 2);

        $this->assertDatabaseMissing('category_game', [
            'category_id' => $category->id,
            'game_id' => $gameA->id,
        ]);

        $this->assertDatabaseHas('category_game', [
            'category_id' => $category->id,
            'game_id' => $gameB->id,
        ]);

        $this->assertDatabaseHas('category_game', [
            'category_id' => $category->id,
            'game_id' => $gameC->id,
        ]);

        $this->assertDatabaseHas('category_game', [
            'category_id' => $anotherCategory->id,
            'game_id' => $gameB->id,
        ]);
    }

    public function test_admin_can_crud_providers(): void
    {
        $this->actingAsAdmin();

        $createResponse = $this->postJson('/api/admin/providers', [
            'name' => 'Pragmatic Core',
            'display_name' => 'Crypto payments',
            'deposit_description' => 'Deposit with cryptocurrency.',
            'withdrawal_description' => 'Withdraw to a crypto wallet.',
            'display_icon' => 'crypto',
            'sort_order' => 20,
            'slug' => 'pragmatic-core',
            'type' => Provider::TYPE_GAME,
            'is_active' => true,
            'config' => [
                'slotegrator' => [
                    'base_url' => 'https://example.com/api/v1',
                    'merchant_id' => 'merchant-id',
                    'merchant_key' => 'merchant-key-secret',
                    'timeout' => 10,
                    'verify_ssl' => true,
                ],
            ],
        ]);

        $createResponse->assertCreated();
        $providerId = $createResponse->json('data.id');

        $this->assertDatabaseHas('providers', [
            'id' => $providerId,
            'name' => 'Pragmatic Core',
            'display_name' => 'Crypto payments',
            'display_icon' => 'crypto',
            'sort_order' => 20,
            'slug' => 'pragmatic-core',
            'type' => Provider::TYPE_GAME,
            'is_active' => true,
        ]);

        $provider = Provider::query()->findOrFail($providerId);
        $this->assertSame('merchant-key-secret', data_get($provider->config, 'slotegrator.merchant_key'));
        $createResponse->assertJsonPath('data.config.slotegrator.merchant_key', '********');

        $updateResponse = $this->putJson('/api/admin/providers/'.$providerId, [
            'name' => 'Pragmatic Gateway',
            'display_name' => 'Digital currencies',
            'deposit_description' => 'Add funds with digital currency.',
            'withdrawal_description' => 'Send funds to a digital wallet.',
            'display_icon' => 'digital-wallet',
            'sort_order' => 5,
            'type' => Provider::TYPE_PAYMENT,
            'is_active' => false,
            'config' => [
                'slotegrator' => [
                    'base_url' => 'https://example.com/api/v2',
                    'merchant_id' => 'merchant-id-updated',
                    'merchant_key' => 'merchant-key-updated',
                    'timeout' => 15,
                    'verify_ssl' => false,
                ],
            ],
        ]);

        $updateResponse->assertOk();
        $updateResponse->assertJsonPath('data.name', 'Pragmatic Gateway');
        $updateResponse->assertJsonPath('data.display_name', 'Digital currencies');
        $updateResponse->assertJsonPath('data.deposit_description', 'Add funds with digital currency.');
        $updateResponse->assertJsonPath('data.withdrawal_description', 'Send funds to a digital wallet.');
        $updateResponse->assertJsonPath('data.display_icon', 'digital-wallet');
        $updateResponse->assertJsonPath('data.sort_order', 5);
        $updateResponse->assertJsonPath('data.type', Provider::TYPE_PAYMENT);
        $updateResponse->assertJsonPath('data.is_active', false);
        $updateResponse->assertJsonPath('data.config.slotegrator.merchant_key', '********');

        $provider->refresh();
        $this->assertSame('merchant-key-updated', data_get($provider->config, 'slotegrator.merchant_key'));

        $this->deleteJson('/api/admin/providers/'.$providerId)->assertNoContent();
        $this->assertDatabaseMissing('providers', ['id' => $providerId]);
    }

    public function test_admin_provider_type_must_be_allowed(): void
    {
        $this->actingAsAdmin();

        $response = $this->postJson('/api/admin/providers', [
            'name' => 'Invalid Provider',
            'slug' => 'invalid-provider',
            'type' => 'unsupported',
            'is_active' => true,
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['type']);
    }

    public function test_admin_can_update_provider_without_resending_merchant_key(): void
    {
        $this->actingAsAdmin();

        $provider = Provider::query()->create([
            'name' => 'Slotegrator Provider',
            'slug' => 'slotegrator-provider',
            'type' => Provider::TYPE_GAME,
            'is_active' => true,
            'config' => [
                'slotegrator' => [
                    'base_url' => 'https://example.com/api/v1',
                    'merchant_id' => 'merchant-id',
                    'merchant_key' => 'merchant-key-secret',
                    'timeout' => 10,
                    'verify_ssl' => true,
                ],
            ],
        ]);

        $response = $this->putJson('/api/admin/providers/'.$provider->id, [
            'is_active' => false,
            'config' => [
                'slotegrator' => [
                    'base_url' => 'https://example.com/api/v2',
                    'merchant_id' => 'merchant-id-updated',
                    'timeout' => 20,
                    'verify_ssl' => false,
                ],
            ],
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.is_active', false);

        $provider->refresh();

        $this->assertSame('merchant-key-secret', data_get($provider->config, 'slotegrator.merchant_key'));
        $this->assertSame('https://example.com/api/v2', data_get($provider->config, 'slotegrator.base_url'));
        $this->assertSame('merchant-id-updated', data_get($provider->config, 'slotegrator.merchant_id'));
        $this->assertSame(20, data_get($provider->config, 'slotegrator.timeout'));
        $this->assertFalse((bool) data_get($provider->config, 'slotegrator.verify_ssl'));
    }

    public function test_provider_seeder_creates_gamingdbx_dummy_cpay_and_google_tag_providers(): void
    {
        $this->seed(\Database\Seeders\ProviderSeeder::class);

        $gamingDbx = Provider::query()->where('slug', 'gamingdbx')->first();
        $dummy = Provider::query()->where('slug', 'dummy')->first();
        $cpay = Provider::query()->where('slug', 'cpay')->first();
        $googleTag = Provider::query()->where('slug', 'google-tag')->first();
        $googleOAuth = Provider::query()->where('slug', 'google-oauth')->first();
        $facebookOAuth = Provider::query()->where('slug', 'facebook-oauth')->first();

        $this->assertNotNull($gamingDbx);
        $this->assertNotNull($dummy);
        $this->assertNotNull($cpay);
        $this->assertNotNull($googleTag);
        $this->assertNotNull($googleOAuth);
        $this->assertNotNull($facebookOAuth);
        $this->assertSame(Provider::TYPE_CATALOG, $gamingDbx?->type);
        $this->assertSame(Provider::TYPE_PAYMENT, $dummy?->type);
        $this->assertSame(Provider::TYPE_PAYMENT, $cpay?->type);
        $this->assertSame(Provider::TYPE_TRACKING, $googleTag?->type);
        $this->assertSame(Provider::TYPE_AUTH, $googleOAuth?->type);
        $this->assertSame(Provider::TYPE_AUTH, $facebookOAuth?->type);
        $this->assertSame('https://api.gamingdbx.com/v1/catalog', data_get($gamingDbx?->config, 'gamingdbx.base_url'));
        $this->assertSame('manual', data_get($dummy?->config, 'dummy.mode'));
        $this->assertSame(10, data_get($cpay?->config, 'cpay.timeout'));
        $this->assertNull(data_get($googleTag?->config, 'google_tag.tag_id'));
        $this->assertSame('google', data_get($googleOAuth?->config, 'oauth.provider'));
        $this->assertSame('facebook', data_get($facebookOAuth?->config, 'oauth.provider'));
    }

    public function test_provider_seeder_does_not_overwrite_existing_provider_values(): void
    {
        Provider::query()->create([
            'name' => 'Google Tag',
            'slug' => 'google-tag',
            'type' => Provider::TYPE_TRACKING,
            'is_active' => true,
            'config' => [
                'google_tag' => [
                    'tag_id' => 'G-EXISTING123',
                ],
            ],
        ]);

        $this->seed(\Database\Seeders\ProviderSeeder::class);

        $googleTag = Provider::query()->where('slug', 'google-tag')->firstOrFail();

        $this->assertTrue((bool) $googleTag->is_active);
        $this->assertSame('G-EXISTING123', data_get($googleTag->config, 'google_tag.tag_id'));
    }

    public function test_admin_can_update_google_tag_provider_config(): void
    {
        $this->actingAsAdmin();

        $provider = Provider::query()->create([
            'name' => 'Google Tag',
            'slug' => 'google-tag',
            'type' => Provider::TYPE_TRACKING,
            'is_active' => false,
            'config' => [
                'google_tag' => [
                    'tag_id' => null,
                ],
            ],
        ]);

        $response = $this->putJson('/api/admin/providers/'.$provider->id, [
            'is_active' => true,
            'config' => [
                'google_tag' => [
                    'tag_id' => 'G-ABC123DEF4',
                ],
            ],
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.is_active', true);
        $response->assertJsonPath('data.config.google_tag.tag_id', 'G-ABC123DEF4');

        $provider->refresh();

        $this->assertSame('G-ABC123DEF4', data_get($provider->config, 'google_tag.tag_id'));
    }

    public function test_admin_google_tag_provider_rejects_unsafe_tag_id(): void
    {
        $this->actingAsAdmin();

        $provider = Provider::query()->create([
            'name' => 'Google Tag',
            'slug' => 'google-tag',
            'type' => Provider::TYPE_TRACKING,
            'is_active' => false,
            'config' => [
                'google_tag' => [
                    'tag_id' => null,
                ],
            ],
        ]);

        $response = $this->putJson('/api/admin/providers/'.$provider->id, [
            'config' => [
                'google_tag' => [
                    'tag_id' => 'G-ABC<script>',
                ],
            ],
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['config.google_tag.tag_id']);
    }

    public function test_admin_can_update_oauth_provider_without_resending_client_secret(): void
    {
        $this->actingAsAdmin();

        $provider = Provider::query()->create([
            'name' => 'Google OAuth',
            'slug' => 'google-oauth',
            'type' => Provider::TYPE_AUTH,
            'is_active' => false,
            'config' => [
                'oauth' => [
                    'provider' => 'google',
                    'client_id' => 'google-client-id',
                    'client_secret' => 'google-client-secret',
                    'redirect_uri' => 'https://api.example.test/api/player/oauth/google/callback',
                    'frontend_callback_url' => 'https://app.example.test/auth/oauth/callback',
                ],
            ],
        ]);

        $response = $this->putJson('/api/admin/providers/'.$provider->id, [
            'is_active' => true,
            'config' => [
                'oauth' => [
                    'provider' => 'google',
                    'client_id' => 'google-client-id-updated',
                    'redirect_uri' => 'https://api.example.test/api/player/oauth/google/callback',
                    'frontend_callback_url' => 'https://app.example.test/auth/oauth/callback',
                ],
            ],
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.is_active', true);
        $response->assertJsonPath('data.config.oauth.client_id', 'google-client-id-updated');
        $response->assertJsonPath('data.config.oauth.client_secret', '********');

        $provider->refresh();

        $this->assertSame('google-client-secret', data_get($provider->config, 'oauth.client_secret'));
        $this->assertSame('google-client-id-updated', data_get($provider->config, 'oauth.client_id'));
        $this->assertNull(data_get($provider->config, 'oauth.redirect_uri'));
        $this->assertNull(data_get($provider->config, 'oauth.frontend_callback_url'));
    }

    public function test_admin_can_update_dummy_payment_provider_config(): void
    {
        $this->actingAsAdmin();

        $provider = Provider::query()->create([
            'name' => 'Dummy',
            'slug' => 'dummy',
            'type' => Provider::TYPE_PAYMENT,
            'is_active' => false,
            'config' => [
                'dummy' => [
                    'mode' => 'manual',
                    'auto_confirm_deposit' => true,
                    'auto_confirm_withdrawal' => true,
                ],
            ],
        ]);

        $response = $this->putJson('/api/admin/providers/'.$provider->id, [
            'is_active' => true,
            'config' => [
                'dummy' => [
                    'mode' => 'manual',
                    'auto_confirm_deposit' => false,
                    'auto_confirm_withdrawal' => true,
                ],
            ],
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.is_active', true);
        $response->assertJsonPath('data.config.dummy.auto_confirm_deposit', false);
        $response->assertJsonPath('data.config.dummy.auto_confirm_withdrawal', true);

        $provider->refresh();

        $this->assertFalse((bool) data_get($provider->config, 'dummy.auto_confirm_deposit'));
        $this->assertTrue((bool) data_get($provider->config, 'dummy.auto_confirm_withdrawal'));
    }

    public function test_admin_can_update_cpay_provider_without_resending_private_key(): void
    {
        $this->actingAsAdmin();

        $provider = Provider::query()->create([
            'name' => 'CPAY',
            'slug' => 'cpay',
            'type' => Provider::TYPE_PAYMENT,
            'is_active' => false,
            'config' => [
                'cpay' => [
                    'base_url' => 'https://api.cpay.world',
                    'public_key' => 'public-key',
                    'private_key' => 'private-key-secret',
                    'timeout' => 10,
                    'verify_ssl' => true,
                ],
            ],
        ]);

        $response = $this->putJson('/api/admin/providers/'.$provider->id, [
            'is_active' => true,
            'config' => [
                'cpay' => [
                    'base_url' => 'https://sandbox.cpay.world',
                    'public_key' => 'public-key-updated',
                    'timeout' => 20,
                    'verify_ssl' => false,
                ],
            ],
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.is_active', true);
        $response->assertJsonPath('data.config.cpay.private_key', '********');
        $response->assertJsonPath('data.config.cpay.base_url', 'https://sandbox.cpay.world');

        $provider->refresh();

        $this->assertSame('private-key-secret', data_get($provider->config, 'cpay.private_key'));
        $this->assertSame('https://sandbox.cpay.world', data_get($provider->config, 'cpay.base_url'));
        $this->assertFalse((bool) data_get($provider->config, 'cpay.verify_ssl'));
    }

    public function test_admin_can_crud_categories(): void
    {
        $this->actingAsAdmin();

        $createResponse = $this->postJson('/api/admin/categories', [
            'name' => 'Slots',
            'slug' => 'slots',
            'image_url' => 'https://example.com/slots.png',
        ]);

        $createResponse->assertCreated();
        $categoryId = $createResponse->json('data.id');

        $this->assertDatabaseHas('categories', [
            'id' => $categoryId,
            'name' => 'Slots',
            'slug' => 'slots',
        ]);

        $updateResponse = $this->putJson('/api/admin/categories/'.$categoryId, [
            'name' => 'Video Slots',
            'slug' => 'video-slots',
        ]);

        $updateResponse->assertOk();
        $updateResponse->assertJsonPath('data.name', 'Video Slots');
        $updateResponse->assertJsonPath('data.slug', 'video-slots');

        $this->deleteJson('/api/admin/categories/'.$categoryId)->assertNoContent();
        $this->assertDatabaseMissing('categories', ['id' => $categoryId]);
    }

    public function test_admin_can_crud_publishers(): void
    {
        $this->actingAsAdmin();

        $createResponse = $this->postJson('/api/admin/publishers', [
            'name' => 'NetEnt',
            'slug' => 'netent',
            'image_url' => 'https://example.com/netent.png',
        ]);

        $createResponse->assertCreated();
        $publisherId = $createResponse->json('data.id');

        $this->assertDatabaseHas('publishers', [
            'id' => $publisherId,
            'name' => 'NetEnt',
            'slug' => 'netent',
        ]);

        $game = Game::factory()->create(['publisher_id' => $publisherId]);

        $this->getJson('/api/admin/publishers/'.$publisherId)
            ->assertOk()
            ->assertJsonPath('data.games_count', 1);

        $updateResponse = $this->putJson('/api/admin/publishers/'.$publisherId, [
            'name' => 'NetEnt Gaming',
            'about' => 'A casino games publisher.',
            'website_url' => 'https://netent.example.test',
            'logo_background_color' => '#111111',
            'social_links' => [
                'linkedin' => 'https://linkedin.example.test/netent',
            ],
        ]);

        $updateResponse->assertOk();
        $updateResponse->assertJsonPath('data.name', 'NetEnt Gaming');
        $updateResponse->assertJsonPath('data.about', 'A casino games publisher.');
        $updateResponse->assertJsonPath('data.website_url', 'https://netent.example.test');
        $updateResponse->assertJsonPath('data.logo_background_color', '#111111');
        $updateResponse->assertJsonPath('data.social_links.linkedin', 'https://linkedin.example.test/netent');
        $updateResponse->assertJsonPath('data.games_count', 1);

        $this->deleteJson('/api/admin/publishers/'.$publisherId)->assertNoContent();
        $this->assertDatabaseMissing('publishers', ['id' => $publisherId]);
        $this->assertDatabaseMissing('games', ['id' => $game->id]);
    }

    public function test_admin_can_crud_games_with_categories(): void
    {
        $this->actingAsAdmin();

        $publisher = Publisher::factory()->create();
        $categoryA = Category::factory()->create();
        $categoryB = Category::factory()->create();
        $currencyA = Currency::factory()->create();
        $currencyB = Currency::factory()->create();

        $createResponse = $this->postJson('/api/admin/games', [
            'publisher_id' => $publisher->id,
            'name' => 'Starburst',
            'slug' => 'starburst',
            'image_url' => 'https://example.com/starburst.png',
            'category_ids' => [$categoryA->id, $categoryB->id],
            'currency_ids' => [$currencyA->id, $currencyB->id],
        ]);

        $createResponse->assertCreated();
        $gameId = $createResponse->json('data.id');
        $imageId = $createResponse->json('data.images.0.id');
        $variantId = $createResponse->json('data.images.0.variants.0.id');

        $this->assertDatabaseHas('games', [
            'id' => $gameId,
            'publisher_id' => $publisher->id,
            'slug' => 'starburst',
        ]);

        $this->assertDatabaseHas('category_game', [
            'category_id' => $categoryA->id,
            'game_id' => $gameId,
        ]);

        $this->assertDatabaseHas('category_game', [
            'category_id' => $categoryB->id,
            'game_id' => $gameId,
        ]);

        $this->assertDatabaseHas('game_currency', [
            'game_id' => $gameId,
            'currency_id' => $currencyA->id,
        ]);

        $this->assertDatabaseHas('game_currency', [
            'game_id' => $gameId,
            'currency_id' => $currencyB->id,
        ]);

        $categoryC = Category::factory()->create();
        $currencyC = Currency::factory()->create();

        $updateResponse = $this->putJson('/api/admin/games/'.$gameId, [
            'name' => 'Starburst XL',
            'category_ids' => [$categoryC->id],
            'currency_ids' => [$currencyC->id],
        ]);

        $updateResponse->assertOk();
        $updateResponse->assertJsonPath('data.name', 'Starburst XL');

        $this->assertDatabaseHas('category_game', [
            'category_id' => $categoryC->id,
            'game_id' => $gameId,
        ]);

        $this->assertDatabaseMissing('category_game', [
            'category_id' => $categoryA->id,
            'game_id' => $gameId,
        ]);

        $this->assertDatabaseHas('game_currency', [
            'game_id' => $gameId,
            'currency_id' => $currencyC->id,
        ]);

        $this->assertDatabaseMissing('game_currency', [
            'game_id' => $gameId,
            'currency_id' => $currencyA->id,
        ]);

        $this->deleteJson('/api/admin/games/'.$gameId)->assertNoContent();
        $this->assertDatabaseMissing('games', ['id' => $gameId]);
        $this->assertDatabaseMissing('images', ['id' => $imageId]);
        $this->assertDatabaseMissing('image_variants', ['id' => $variantId]);
    }

    public function test_admin_can_list_catalog_resources(): void
    {
        $this->actingAsAdmin();

        Provider::factory()->create();
        $publisher = Publisher::factory()->create();
        $category = Category::factory()->create();
        $game = Game::factory()->create(['publisher_id' => $publisher->id]);
        $game->categories()->sync([$category->id]);

        $this->getJson('/api/admin/categories?per_page=10')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->getJson('/api/admin/publishers?per_page=10')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->getJson('/api/admin/providers?per_page=10')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonStructure([
                'data' => [
                    '*' => ['id', 'name', 'slug', 'type', 'is_active', 'config'],
                ],
            ]);

        $this->getJson('/api/admin/games?per_page=10')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonStructure([
                'data' => [
                    '*' => ['id', 'publisher_id', 'name', 'slug', 'image_url', 'images', 'is_active', 'category_ids', 'currency_ids', 'publisher', 'categories', 'currencies'],
                ],
            ]);
    }

    public function test_admin_game_detail_lists_images_with_resolution_variants(): void
    {
        $this->actingAsAdmin();

        $publisher = Publisher::factory()->create();
        $game = Game::factory()->create(['publisher_id' => $publisher->id]);

        $image = $game->images()->create(['is_primary' => true]);
        $image->variants()->createMany([
            [
                'url' => 'https://cdn.example.test/vertical-320.webp',
                'width' => 320,
                'height' => 480,
            ],
            [
                'url' => 'https://cdn.example.test/vertical-640.webp',
                'width' => 640,
                'height' => 960,
            ],
        ]);

        $response = $this->getJson('/api/admin/games/'.$game->id);

        $response->assertOk()
            ->assertJsonCount(1, 'data.images')
            ->assertJsonCount(2, 'data.images.0.variants')
            ->assertJsonPath('data.images.0.is_primary', true)
            ->assertJsonPath('data.images.0.variants.0.width', 320)
            ->assertJsonPath('data.images.0.variants.0.height', 480)
            ->assertJsonPath('data.images.0.variants.1.width', 640)
            ->assertJsonPath('data.image_url', 'https://cdn.example.test/vertical-640.webp');
    }

    public function test_admin_can_mark_a_game_image_as_primary(): void
    {
        $this->actingAsAdmin();

        $publisher = Publisher::factory()->create();
        $game = Game::factory()->create(['publisher_id' => $publisher->id]);

        $currentPrimary = $game->images()->create(['is_primary' => true]);
        $currentPrimary->variants()->create([
            'url' => 'https://cdn.example.test/current-primary.webp',
            'width' => 320,
            'height' => 480,
        ]);

        $newPrimary = $game->images()->create(['is_primary' => false]);
        $newPrimary->variants()->createMany([
            [
                'url' => 'https://cdn.example.test/new-primary-320.webp',
                'width' => 320,
                'height' => 480,
            ],
            [
                'url' => 'https://cdn.example.test/new-primary-640.webp',
                'width' => 640,
                'height' => 960,
            ],
        ]);

        $response = $this->putJson('/api/admin/games/'.$game->id.'/images/'.$newPrimary->id.'/primary');

        $response->assertOk()
            ->assertJsonCount(2, 'data.images')
            ->assertJsonPath('data.images.0.id', $newPrimary->id)
            ->assertJsonPath('data.images.0.is_primary', true)
            ->assertJsonPath('data.images.1.id', $currentPrimary->id)
            ->assertJsonPath('data.images.1.is_primary', false)
            ->assertJsonPath('data.image_url', 'https://cdn.example.test/new-primary-640.webp');

        $this->assertDatabaseHas('images', [
            'id' => $currentPrimary->id,
            'is_primary' => false,
        ]);
        $this->assertDatabaseHas('images', [
            'id' => $newPrimary->id,
            'is_primary' => true,
        ]);
    }

    public function test_admin_cannot_mark_another_games_image_as_primary(): void
    {
        $this->actingAsAdmin();

        $publisher = Publisher::factory()->create();
        $game = Game::factory()->create(['publisher_id' => $publisher->id]);
        $otherGame = Game::factory()->create(['publisher_id' => $publisher->id]);

        $gameImage = $game->images()->create(['is_primary' => true]);
        $otherGameImage = $otherGame->images()->create(['is_primary' => true]);

        $this->putJson('/api/admin/games/'.$game->id.'/images/'.$otherGameImage->id.'/primary')
            ->assertNotFound();

        $this->assertDatabaseHas('images', [
            'id' => $gameImage->id,
            'is_primary' => true,
        ]);
        $this->assertDatabaseHas('images', [
            'id' => $otherGameImage->id,
            'is_primary' => true,
        ]);
    }

    public function test_admin_can_search_games_by_single_search_field(): void
    {
        $this->actingAsAdmin();

        $publisherA = Publisher::factory()->create(['name' => 'Alpha Publisher']);
        $publisherB = Publisher::factory()->create(['name' => 'Beta Publisher']);

        $categoryA = Category::factory()->create(['name' => 'Crash Games']);
        $categoryB = Category::factory()->create(['name' => 'Roulette']);

        $gameA = Game::factory()->create([
            'publisher_id' => $publisherA->id,
            'name' => 'Rocket Ride',
        ]);
        $gameB = Game::factory()->create([
            'publisher_id' => $publisherB->id,
            'name' => 'Lucky Wheel',
        ]);

        $gameA->categories()->sync([$categoryA->id]);
        $gameB->categories()->sync([$categoryB->id]);

        $this->getJson('/api/admin/games?search='.$gameA->id.'&per_page=10')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $gameA->id);

        $this->getJson('/api/admin/games?search=rocket&per_page=10')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $gameA->id);

        $this->getJson('/api/admin/games?search=Crash&per_page=10')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $gameA->id);

        $this->getJson('/api/admin/games?search=Beta&per_page=10')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $gameB->id);
    }

    public function test_guest_cannot_clear_catalog(): void
    {
        $this->postJson('/api/admin/catalog/clear', [
            'confirm' => true,
        ])->assertUnauthorized();
    }

    public function test_non_admin_cannot_clear_catalog(): void
    {
        $user = User::factory()->create(['role' => 'player']);
        Sanctum::actingAs($user);

        $this->postJson('/api/admin/catalog/clear', [
            'confirm' => true,
        ])->assertForbidden();
    }

    public function test_admin_cannot_clear_catalog_without_confirm_flag(): void
    {
        $this->actingAsAdmin();

        $response = $this->postJson('/api/admin/catalog/clear', [
            'confirm' => false,
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['confirm']);
    }

    public function test_admin_can_clear_catalog(): void
    {
        Storage::fake('s3');

        $this->actingAsAdmin();

        $publisherA = Publisher::factory()->create();
        $publisherB = Publisher::factory()->create();
        $categoryA = Category::factory()->create();
        $categoryB = Category::factory()->create();
        $gameA = Game::factory()->create(['publisher_id' => $publisherA->id]);
        $gameB = Game::factory()->create(['publisher_id' => $publisherB->id]);

        $gameA->categories()->sync([$categoryA->id]);
        $gameB->categories()->sync([$categoryA->id, $categoryB->id]);

        // Upload fake images to the faked S3 disk and record them in the DB.
        $pathA = "games/{$gameA->id}/abc123.jpg";
        $pathB = "games/{$gameB->id}/def456.jpg";
        Storage::disk('s3')->put($pathA, 'fake-image-a');
        Storage::disk('s3')->put($pathB, 'fake-image-b');

        $imageA = $gameA->images()->create(['is_primary' => true]);
        $imageB = $gameB->images()->create(['is_primary' => true]);
        $imageA->variants()->create(['url' => "https://cdn.example.com/{$pathA}"]);
        $imageB->variants()->create(['url' => "https://cdn.example.com/{$pathB}"]);

        $response = $this->postJson('/api/admin/catalog/clear', [
            'confirm' => true,
        ]);

        $response->assertOk()
            ->assertJsonPath('data.message', 'Catalog cleared successfully.')
            ->assertJsonPath('data.counts.deleted_games', 2)
            ->assertJsonPath('data.counts.deleted_categories', 2)
            ->assertJsonPath('data.counts.deleted_publishers', 2)
            ->assertJsonPath('data.counts.deleted_images', 2);

        $this->assertDatabaseCount('games', 0);
        $this->assertDatabaseCount('categories', 0);
        $this->assertDatabaseCount('publishers', 0);
        $this->assertDatabaseCount('category_game', 0);
        $this->assertDatabaseCount('images', 0);
        $this->assertDatabaseCount('image_variants', 0);

        Storage::disk('s3')->assertMissing($pathA);
        Storage::disk('s3')->assertMissing($pathB);
    }
}
