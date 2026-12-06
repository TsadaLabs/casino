<?php

namespace App\Http\Controllers\Api\Player;

use App\Http\Controllers\Controller;
use App\Models\Provider;
use App\Models\ProviderCurrencyRoute;
use App\Models\Wallet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PlayerPaymentOptionController extends Controller
{
    public function index(Request $request, Wallet $wallet): JsonResponse
    {
        abort_unless((int) $wallet->user_id === (int) $request->user()->id, 403);

        $validated = $request->validate([
            'direction' => ['required', 'string', Rule::in(['deposit', 'withdrawal'])],
        ]);

        if ($wallet->type !== Wallet::TYPE_FUNDS) {
            abort(404);
        }

        $routeDirection = $validated['direction'] === 'withdrawal'
            ? ProviderCurrencyRoute::DIRECTION_WITHDRAW
            : ProviderCurrencyRoute::DIRECTION_DEPOSIT;

        $routes = ProviderCurrencyRoute::query()
            ->with([
                'provider:id,display_name,deposit_description,withdrawal_description,display_icon,sort_order,slug,type,is_active',
                'currency:id,code,name',
            ])
            ->where('currency_id', (int) $wallet->currency_id)
            ->where('is_active', true)
            ->whereHas('provider', function ($query): void {
                $query
                    ->where('type', Provider::TYPE_PAYMENT)
                    ->where('is_active', true)
                    ->whereNotNull('display_name')
                    ->where('display_name', '<>', '');
            })
            ->where(function ($query) use ($routeDirection): void {
                $query
                    ->where('direction', ProviderCurrencyRoute::DIRECTION_BOTH)
                    ->orWhere('direction', $routeDirection);
            })
            ->orderBy('provider_id')
            ->orderBy('network_code')
            ->get();

        $providers = $routes
            ->groupBy('provider_id')
            ->map(function ($group) use ($validated) {
                $provider = $group->first()?->provider;

                return [
                    'id' => $provider?->id,
                    'display_name' => $provider?->display_name,
                    'description' => $validated['direction'] === 'withdrawal'
                        ? $provider?->withdrawal_description
                        : $provider?->deposit_description,
                    'display_icon' => $provider?->display_icon,
                    'sort_order' => $provider?->sort_order ?? 0,
                    'flow' => match ($provider?->slug) {
                        'cpay' => 'crypto-wallet',
                        'dummy' => 'test-payment',
                        default => null,
                    },
                    'routes' => $group->map(static fn (ProviderCurrencyRoute $route): array => [
                        'id' => $route->id,
                        'currency_id' => $route->currency_id,
                        'provider_currency_code' => $route->provider_currency_code,
                        'network_code' => $route->network_code,
                        'network_label' => $route->network_label,
                        'direction' => $route->direction,
                        'is_active' => $route->is_active,
                    ])->values()->all(),
                ];
            })
            ->filter(static fn (array $provider): bool => $provider['flow'] !== null)
            ->sortBy('sort_order')
            ->values()
            ->all();

        return response()->json([
            'data' => [
                'wallet' => [
                    'id' => $wallet->id,
                    'currency_id' => $wallet->currency_id,
                    'type' => $wallet->type,
                    'currency' => [
                        'id' => $wallet->currency?->id,
                        'code' => $wallet->currency?->code,
                        'name' => $wallet->currency?->name,
                    ],
                ],
                'providers' => $providers,
            ],
        ]);
    }
}
