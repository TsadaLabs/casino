<?php

namespace Tests\Contracts;

use App\Models\Banner;
use App\Models\BannerPlacement;
use App\Models\BannerPlacementItem;
use App\Models\Bonus;
use App\Models\CasinoRank;
use App\Models\Category;
use App\Models\Country;
use App\Models\Currency;
use App\Models\FooterSection;
use App\Models\Game;
use App\Models\Language;
use App\Models\Provider;
use App\Models\ProviderCurrencyRoute;
use App\Models\Publisher;
use App\Models\Rule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

abstract class AdminReferenceWriteCase extends WriteContractCase
{
    private int $step = 0;

    protected function createRateLimits(): void
    {
        DB::statement('CREATE TABLE api_rate_limits (bucket text NOT NULL, user_id bigint NOT NULL, hits integer NOT NULL, expires timestamptz NOT NULL, PRIMARY KEY(bucket,user_id))');
    }

    protected function relatedState(): array
    {
        return [];
    }

    protected function checkTimestamps(string $model, array &$data): void
    {
        $saved = $model::findOrFail($data['id']);
        foreach (['created_at', 'updated_at'] as $timestamp) {
            $this->assertSame($saved->$timestamp->toISOString(), $data[$timestamp]);
            $data[$timestamp] = '<checked>';
        }
    }

    protected function adminRequest(?string $token, string $method, string $route, array $input, int $status): ?array
    {
        $path = '/api/admin/'.$route;
        $this->app['auth']->forgetGuards();
        if (getenv('WRITE_TEST_TARGET') === 'go') {
            $client = Http::acceptJson()->withoutRedirecting()->timeout(6);
            if ($token) {
                $client->withToken($token);
            }
            $response = $client->send($method, 'http://write-pilot:8091'.$path, ['json' => $input]);
        } else {
            $headers = $token ? ['Authorization' => 'Bearer '.$token] : [];
            $response = $this->json($method, $path, $input, $headers);
        }
        $this->assertSame($status, $response->status(), $method.' '.$path);
        DB::purge('pgsql');
        $body = $status === 204 ? null : $response->json();
        if ($status === 204) {
            $this->assertSame('', getenv('WRITE_TEST_TARGET') === 'go' ? $response->body() : $response->getContent());
        }

        return $body;
    }

    protected function mutate(?string $token, string $method, ?int $id, array $input, int $status, string $suffix = ''): array
    {
        $route = static::RESOURCE.($id ? '/'.$id : '').$suffix;
        $body = $this->adminRequest($token, $method, $route, $input, $status);
        $model = match (static::RESOURCE) {
            'providers' => Provider::class,
            'bonuses' => Bonus::class,
            'currency-routes' => ProviderCurrencyRoute::class,
            'rules' => Rule::class,
            'ranks' => CasinoRank::class,
            'banner-placements' => BannerPlacement::class,
            'banners' => Banner::class,
            'settings/footer' => FooterSection::class,
            'currencies' => Currency::class,
            'categories' => Category::class,
            'games' => Game::class,
            'publishers' => Publisher::class,
            'countries' => Country::class,
            'languages' => Language::class,
        };
        if (isset($body['data']['id']) && in_array($model, [CasinoRank::class, BannerPlacement::class, Banner::class, Rule::class, Bonus::class], true)) {
            if (isset($body['data']['placement_id'])) {
                $this->checkTimestamps(BannerPlacementItem::class, $body['data']);
                $this->checkTimestamps(BannerPlacement::class, $body['data']['placement']);
                $this->checkTimestamps(Banner::class, $body['data']['banner']);
            } else {
                $this->checkTimestamps($model, $body['data']);
            }
        }
        $state = $model::orderBy('id')->get()->makeHidden(['created_at', 'updated_at'])->toArray();
        $this->recordResults(static::RESOURCE.'-'.$this->step++, compact('status', 'body', 'state') + $this->relatedState());

        return $body['data'] ?? [];
    }
}
