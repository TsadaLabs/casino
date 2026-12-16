<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\Currency;
use App\Models\Language;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use Tests\CatalogTestCase;

#[Group('catalog-contract')]
class AdminReferenceReadTest extends CatalogTestCase
{
    public function test_admin_lists_include_disabled_rows_and_apply_resource_specific_limits(): void
    {
        $base = '/api/admin/';
        $this->getJson($base.'countries')->assertUnauthorized();
        $player = User::factory()->create(['role' => 'player']);
        $this->withToken($player->createToken('fixture')->plainTextToken);
        $this->getJson($base.'languages')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $this->withToken($admin->createToken('fixture')->plainTextToken);

        foreach (['it', 'el', 'en'] as $i => $code) {
            $fields = ['sort_order' => $i === 2 ? 10 : 0, 'is_enabled' => $i !== 1];
            Country::create($fields + ['code' => strtoupper($code), 'name' => $code, 'is_restricted' => $i === 1]);
            Currency::factory()->create($fields + ['code' => strtoupper($code).'D']);
            Language::create($fields + ['code' => $code, 'locale' => $code, 'name' => $code, 'is_default' => $i === 2]);
        }

        foreach (['countries', 'languages', 'currencies'] as $name) {
            $path = $base.$name;
            $list = $this->getJson($path)->assertOk()->assertJsonCount(3, 'data');
            $rows = $list->json('data');
            $this->assertFalse($rows[$name === 'languages' ? 2 : 1]['is_enabled']);
            $this->assertSame($name === 'languages' ? 10 : 0, $rows[0]['sort_order']);
            $this->getJson($path.'/'.$rows[0]['id'])->assertOk()->assertJsonPath('data.code', $rows[0]['code']);
            $this->getJson($path.'/999999')->assertNotFound();
            $first = $this->getJson($path.'?per_page=1')->assertOk();
            $next = $this->getJson($path.'?per_page=1&cursor='.$first->json('meta.next_cursor'))
                ->assertOk()->assertJsonPath('data.0.id', $rows[1]['id']);
            $this->getJson($path.'?per_page=1&cursor='.$next->json('meta.prev_cursor'))
                ->assertOk()->assertJsonPath('data.0.id', $rows[0]['id']);
            $this->getJson($path.'?per_page=501')->assertUnprocessable();
            $this->getJson($path.'?per_page=500')->assertStatus($name === 'currencies' ? 422 : 200);
        }
    }
}
