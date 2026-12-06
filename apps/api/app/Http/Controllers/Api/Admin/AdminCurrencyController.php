<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\CurrencyResource;
use App\Models\Currency;
use App\Services\WalletProvisioningService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminCurrencyController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'cursor' => ['nullable', 'string'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 20);

        $currencies = Currency::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->cursorPaginate(
                perPage: $perPage,
                columns: ['*'],
                cursorName: 'cursor',
                cursor: $validated['cursor'] ?? null,
            );

        return CurrencyResource::collection($currencies);
    }

    public function store(Request $request, WalletProvisioningService $walletProvisioningService): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:10', 'regex:/^[A-Za-z0-9]+$/', Rule::unique('currencies', 'code')],
            'name' => ['required', 'string', 'max:255'],
            'symbol' => ['nullable', 'string', 'max:20'],
            'precision' => ['nullable', 'integer', 'min:0', 'max:18'],
            'is_default' => ['nullable', 'boolean'],
            'is_enabled' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer'],
        ]);

        $currency = DB::transaction(function () use ($validated) {
            $payload = [
                'code' => strtoupper($validated['code']),
                'name' => $validated['name'],
                'symbol' => $validated['symbol'] ?? null,
                'precision' => (int) ($validated['precision'] ?? 8),
                'is_default' => (bool) ($validated['is_default'] ?? false),
                'is_enabled' => (bool) ($validated['is_enabled'] ?? true),
                'sort_order' => (int) ($validated['sort_order'] ?? 0),
            ];

            $hasDefault = Currency::query()->where('is_default', true)->exists();

            if (!$hasDefault) {
                $payload['is_default'] = true;
            }

            if ($payload['is_default']) {
                $payload['is_enabled'] = true;

                Currency::query()
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
            }

            return Currency::query()->create($payload);
        });

        $walletProvisioningService->provisionForCurrency($currency);

        return (new CurrencyResource($currency))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Currency $currency): CurrencyResource
    {
        return new CurrencyResource($currency);
    }

    public function update(Request $request, Currency $currency, WalletProvisioningService $walletProvisioningService): CurrencyResource
    {
        $validated = $request->validate([
            'code' => ['sometimes', 'string', 'max:10', 'regex:/^[A-Za-z0-9]+$/', Rule::unique('currencies', 'code')->ignore($currency->id)],
            'name' => ['sometimes', 'string', 'max:255'],
            'symbol' => ['nullable', 'string', 'max:20'],
            'precision' => ['sometimes', 'integer', 'min:0', 'max:18'],
            'is_default' => ['sometimes', 'boolean'],
            'is_enabled' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer'],
        ]);

        $updatedCurrency = DB::transaction(function () use ($currency, $validated) {
            $payload = [];

            if (array_key_exists('code', $validated)) {
                $payload['code'] = strtoupper($validated['code']);
            }

            if (array_key_exists('name', $validated)) {
                $payload['name'] = $validated['name'];
            }

            if (array_key_exists('symbol', $validated)) {
                $payload['symbol'] = $validated['symbol'];
            }

            if (array_key_exists('precision', $validated)) {
                $payload['precision'] = (int) $validated['precision'];
            }

            if (array_key_exists('sort_order', $validated)) {
                $payload['sort_order'] = (int) $validated['sort_order'];
            }

            $targetIsDefault = (bool) ($validated['is_default'] ?? $currency->is_default);
            $targetIsEnabled = (bool) ($validated['is_enabled'] ?? $currency->is_enabled);

            if (!$targetIsEnabled && $currency->is_default && !$targetIsDefault) {
                throw ValidationException::withMessages([
                    'is_enabled' => ['Default currency cannot be disabled. Set another default currency first.'],
                ]);
            }

            if (!$targetIsEnabled && $currency->is_default && $targetIsDefault) {
                throw ValidationException::withMessages([
                    'is_enabled' => ['Default currency cannot be disabled. Set another default currency first.'],
                ]);
            }

            if (array_key_exists('is_default', $validated) && $validated['is_default'] === false && $currency->is_default) {
                throw ValidationException::withMessages([
                    'is_default' => ['Default currency cannot be unset directly. Set another default currency first.'],
                ]);
            }

            if ($targetIsDefault) {
                Currency::query()
                    ->where('id', '!=', $currency->id)
                    ->where('is_default', true)
                    ->update(['is_default' => false]);

                $payload['is_default'] = true;
                $payload['is_enabled'] = true;
            } elseif (array_key_exists('is_enabled', $validated)) {
                $payload['is_enabled'] = $targetIsEnabled;
            }

            $currency->update($payload);

            return $currency->refresh();
        });

        $walletProvisioningService->provisionForCurrency($updatedCurrency);

        return new CurrencyResource($updatedCurrency);
    }

    public function destroy(Currency $currency): JsonResponse
    {
        if ($currency->is_default) {
            throw ValidationException::withMessages([
                'currency' => ['Default currency cannot be deleted. Set another default currency first.'],
            ]);
        }

        if ($currency->wallets()->exists()) {
            throw ValidationException::withMessages([
                'currency' => ['Currency with wallets cannot be deleted. Disable it instead.'],
            ]);
        }

        $currency->delete();

        return response()->json([], 204);
    }
}
