<?php

namespace App\Http\Controllers\Api\Public;

use App\Http\Controllers\Controller;
use App\Http\Resources\PublicBannerResource;
use App\Models\Provider;
use App\Models\ProviderCurrencyRoute;
use App\Services\Banners\PublicBannerService;
use App\Support\Banners\BannerAudience;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

class PublicBootstrapController extends Controller
{
    private const CACHE_KEY_PREFIX = 'public.bootstrap.v4';

    public function show(Request $request, PublicBannerService $bannerService): JsonResponse
    {
        $validated = $request->validate([
            'locale' => ['nullable', 'string', 'max:10'],
            'audience' => ['nullable', 'string', Rule::in(BannerAudience::all())],
        ]);

        $locale = strtolower(trim((string) ($validated['locale'] ?? 'en')));
        $audience = (string) ($validated['audience'] ?? BannerAudience::GUESTS);
        $cacheKey = self::CACHE_KEY_PREFIX.'.'.$locale.'.'.$audience;

        $payload = Cache::remember($cacheKey, now()->addMinute(), function () use ($request, $bannerService, $audience): array {
            $googleTagProvider = Provider::query()
                ->where('slug', 'google-tag')
                ->where('type', Provider::TYPE_TRACKING)
                ->where('is_active', true)
                ->first();

            $googleTagId = data_get($googleTagProvider?->config, 'google_tag.tag_id');
            $googleTagId = is_string($googleTagId) ? trim($googleTagId) : null;

            $placements = [];

            foreach ($bannerService->bootstrapPlacements() as $placement) {
                $placements[$placement->key] = PublicBannerResource::collection(
                    $bannerService->bannersForPlacement($placement, $audience),
                )->resolve($request);
            }

            return [
                'tracking' => [
                    'google_tag_id' => $googleTagId !== '' ? $googleTagId : null,
                ],
                'banners' => [
                    'placements' => $placements === [] ? new \stdClass : $placements,
                ],
                'payments' => [
                    'providers' => $this->paymentProviders(),
                ],
            ];
        });

        return response()
            ->json([
                'data' => $payload,
            ])
            ->header('Cache-Control', 'public, max-age=60');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function paymentProviders(): array
    {
        return Provider::query()
            ->where('type', Provider::TYPE_PAYMENT)
            ->where('is_active', true)
            ->whereIn('slug', ['cpay', 'dummy'])
            ->whereNotNull('display_name')
            ->where('display_name', '<>', '')
            ->whereHas('providerCurrencyRoutes', function (Builder $query): void {
                $query
                    ->where('is_active', true)
                    ->whereHas('currency', fn (Builder $currencyQuery) => $currencyQuery->where('is_enabled', true));
            })
            ->with(['providerCurrencyRoutes' => function ($query): void {
                $query
                    ->where('is_active', true)
                    ->whereHas('currency', fn (Builder $currencyQuery) => $currencyQuery->where('is_enabled', true))
                    ->with('currency:id,code,name,symbol,precision,is_default,is_enabled,sort_order')
                    ->orderBy('currency_id')
                    ->orderBy('network_code')
                    ->orderBy('id');
            }])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get([
                'id',
                'display_name',
                'deposit_description',
                'withdrawal_description',
                'display_icon',
                'sort_order',
                'slug',
                'type',
            ])
            ->map(function (Provider $provider): array {
                $currencies = $provider->providerCurrencyRoutes
                    ->groupBy('currency_id')
                    ->map(function ($routes): ?array {
                        /** @var ProviderCurrencyRoute|null $firstRoute */
                        $firstRoute = $routes->first();
                        $currency = $firstRoute?->currency;

                        if (! $currency) {
                            return null;
                        }

                        return [
                            'id' => $currency->id,
                            'code' => $currency->code,
                            'name' => $currency->name,
                            'symbol' => $currency->symbol,
                            'precision' => $currency->precision,
                            'is_default' => $currency->is_default,
                            'sort_order' => $currency->sort_order,
                            'routes' => $routes
                                ->map(static fn (ProviderCurrencyRoute $route): array => [
                                    'id' => $route->id,
                                    'currency_id' => $route->currency_id,
                                    'provider_currency_code' => $route->provider_currency_code,
                                    'network_code' => $route->network_code,
                                    'network_label' => $route->network_label,
                                    'direction' => $route->direction,
                                ])
                                ->values()
                                ->all(),
                        ];
                    })
                    ->filter()
                    ->sortBy([
                        ['is_default', 'desc'],
                        ['sort_order', 'asc'],
                        ['id', 'asc'],
                    ])
                    ->values()
                    ->all();

                return [
                    'id' => $provider->id,
                    'display_name' => $provider->display_name,
                    'deposit_description' => $provider->deposit_description,
                    'withdrawal_description' => $provider->withdrawal_description,
                    'display_icon' => $provider->display_icon,
                    'sort_order' => $provider->sort_order,
                    'flow' => match ($provider->slug) {
                        'cpay' => 'crypto-wallet',
                        'dummy' => 'test-payment',
                    },
                    'currencies' => $currencies,
                ];
            })
            ->values()
            ->all();
    }
}
