<?php

namespace App\Http\Controllers\Api\Player;

use App\Http\Controllers\Controller;
use App\Http\Resources\WalletAddressResource;
use App\Models\ProviderCurrencyRoute;
use App\Models\Wallet;
use App\Services\CpayDepositAddressService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class PlayerWalletAddressController extends Controller
{
    public function __construct(
        private readonly CpayDepositAddressService $cpayDepositAddressService,
    ) {
    }

    public function ensureDepositAddress(Request $request, Wallet $wallet): JsonResponse
    {
        abort_unless((int) $wallet->user_id === (int) $request->user()->id, 403);

        $validated = $request->validate([
            'provider_currency_route_id' => ['required', 'integer', 'exists:provider_currency_routes,id'],
        ]);

        $route = ProviderCurrencyRoute::query()
            ->with(['provider', 'currency'])
            ->findOrFail((int) $validated['provider_currency_route_id']);

        try {
            $address = $this->cpayDepositAddressService->getOrCreate($wallet->loadMissing('currency'), $route);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (RuntimeException $exception) {
            report($exception);

            return response()->json([
                'message' => 'Unable to create a deposit address for the selected payment method.',
            ], 422);
        }

        return response()->json([
            'data' => (new WalletAddressResource(
                $address->loadMissing('providerCurrencyRoute')
            ))->toArray($request),
        ]);
    }
}
