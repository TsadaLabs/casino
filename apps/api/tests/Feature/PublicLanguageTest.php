<?php

namespace Tests\Feature;

use App\Models\Language;
use PHPUnit\Framework\Attributes\Group;
use Tests\CatalogTestCase;

#[Group('catalog-contract')]
class PublicLanguageTest extends CatalogTestCase
{
    public function test_returns_an_empty_list_without_enabled_languages(): void
    {
        $this->getJson('/api/public/languages')->assertOk()->assertExactJson(['data' => []]);
    }

    public function test_shows_only_enabled_languages_in_default_then_sort_then_id_order(): void
    {
        foreach (['it', 'el', 'en', 'fr', 'es'] as $code) {
            Language::query()->create([
                'code' => $code, 'locale' => $code, 'name' => strtoupper($code),
                'native_name' => $code === 'el' ? 'Ελληνικά' : null,
                'is_enabled' => $code !== 'fr', 'is_default' => $code === 'en',
                'sort_order' => match ($code) {
                    'en' => 10,
                    'es' => 0,
                    default => 1,
                },
            ]);
        }

        $response = $this->getJson('/api/public/languages')->assertOk();
        $this->assertSame(['en', 'es', 'it', 'el'], array_column($response->json('data'), 'code'));
        $response->assertJsonPath('data.0.native_name', null)
            ->assertJsonPath('data.0.is_default', true)
            ->assertJsonPath('data.3.native_name', 'Ελληνικά');
    }
}
