<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\CurrencyResource;
use App\Http\Resources\ProviderCurrencyRouteResource;
use App\Models\Currency;
use App\Models\Provider;
use App\Models\ProviderCurrencyRoute;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminCurrencyRouteController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
            'currency_id' => ['nullable', 'integer', 'exists:currencies,id'],
            'provider_id' => ['nullable', 'integer', 'exists:providers,id'],
            'provider_slug' => ['nullable', 'string', 'max:255', 'exists:providers,slug'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $query = ProviderCurrencyRoute::query()
            ->with(['currency', 'provider', 'cpayCurrency'])
            ->orderBy('provider_id')
            ->orderBy('currency_id')
            ->orderBy('network_code')
            ->orderBy('id');

        if (isset($validated['currency_id'])) {
            $query->where('currency_id', (int) $validated['currency_id']);
        }

        if (array_key_exists('is_active', $validated)) {
            $query->where('is_active', (bool) $validated['is_active']);
        }

        if (isset($validated['provider_id'])) {
            $query->where('provider_id', (int) $validated['provider_id']);
        }

        if (isset($validated['provider_slug'])) {
            $query->whereHas('provider', function ($providerQuery) use ($validated): void {
                $providerQuery->where('slug', $validated['provider_slug']);
            });
        }

        return ProviderCurrencyRouteResource::collection(
            $query->cursorPaginate(
                perPage: (int) ($validated['per_page'] ?? 100),
                columns: ['*'],
                cursorName: 'cursor',
                cursor: $request->input('cursor'),
            )
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validatePayload($request);
        $provider = $this->resolveProvider($validated);

        $route = ProviderCurrencyRoute::query()->create([
            'provider_id' => $provider->id,
            'currency_id' => (int) $validated['currency_id'],
            'provider_currency_code' => strtoupper(trim((string) $validated['provider_currency_code'])),
            'cpay_currency_id' => $this->normalizedCpayCurrencyId($provider, $validated),
            'network_code' => strtoupper(trim((string) $validated['network_code'])),
            'network_label' => $this->nullableTrimmed($validated['network_label'] ?? null),
            'direction' => (string) $validated['direction'],
            'is_active' => (bool) ($validated['is_active'] ?? true),
            'meta' => $validated['meta'] ?? null,
        ]);

        return (new ProviderCurrencyRouteResource($route->load(['currency', 'provider', 'cpayCurrency'])))
            ->response()
            ->setStatusCode(201);
    }

    public function update(Request $request, ProviderCurrencyRoute $route): ProviderCurrencyRouteResource
    {
        $validated = $this->validatePayload($request, true);
        $payload = [];

        if (array_key_exists('currency_id', $validated)) {
            $payload['currency_id'] = (int) $validated['currency_id'];
        }

        if (array_key_exists('provider_currency_code', $validated)) {
            $payload['provider_currency_code'] = strtoupper(trim((string) $validated['provider_currency_code']));
        }

        if (array_key_exists('cpay_currency_id', $validated) || ($route->provider?->slug === 'cpay' && $route->provider?->type === Provider::TYPE_PAYMENT)) {
            $payload['cpay_currency_id'] = $this->normalizedCpayCurrencyId($route->provider, $validated, true) ?? $route->cpay_currency_id;
        }

        if (array_key_exists('network_code', $validated)) {
            $payload['network_code'] = strtoupper(trim((string) $validated['network_code']));
        }

        if (array_key_exists('network_label', $validated)) {
            $payload['network_label'] = $this->nullableTrimmed($validated['network_label']);
        }

        if (array_key_exists('direction', $validated)) {
            $payload['direction'] = (string) $validated['direction'];
        }

        if (array_key_exists('is_active', $validated)) {
            $payload['is_active'] = (bool) $validated['is_active'];
        }

        if (array_key_exists('meta', $validated)) {
            $payload['meta'] = $validated['meta'];
        }

        $route->update($payload);

        return new ProviderCurrencyRouteResource($route->refresh()->load(['currency', 'provider', 'cpayCurrency']));
    }

    public function destroy(ProviderCurrencyRoute $route): JsonResponse
    {
        $route->delete();

        return response()->json([], 204);
    }

    public function currencies(): AnonymousResourceCollection
    {
        return CurrencyResource::collection(
            Currency::query()
                ->where('is_enabled', true)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
        );
    }

    private function validatePayload(Request $request, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return $request->validate([
            'provider_id' => [$partial ? 'sometimes' : 'nullable', 'integer', 'exists:providers,id'],
            'provider_slug' => [$partial ? 'sometimes' : 'required_without:provider_id', 'string', 'max:255', 'exists:providers,slug'],
            'currency_id' => [$required, 'integer', 'exists:currencies,id'],
            'provider_currency_code' => [$required, 'string', 'max:64'],
            'cpay_currency_id' => ['sometimes', 'nullable', 'string', 'max:64', 'exists:cpay_currencies,cpay_currency_id'],
            'network_code' => [$required, 'string', 'max:64'],
            'network_label' => ['nullable', 'string', 'max:128'],
            'direction' => [$required, 'string', Rule::in(ProviderCurrencyRoute::directions())],
            'is_active' => ['sometimes', 'boolean'],
            'meta' => ['nullable', 'array'],
        ]);
    }

    private function resolveProvider(array $validated): Provider
    {
        $providerById = null;

        if (isset($validated['provider_id'])) {
            $providerById = Provider::query()->findOrFail((int) $validated['provider_id']);
        }

        $providerBySlug = null;

        if (isset($validated['provider_slug'])) {
            $providerBySlug = Provider::query()->where('slug', $validated['provider_slug'])->firstOrFail();
        }

        if ($providerById && $providerBySlug && $providerById->id !== $providerBySlug->id) {
            throw ValidationException::withMessages([
                'provider_slug' => 'The provider_slug does not match the provider_id.',
            ]);
        }

        return $providerById ?? $providerBySlug ?? throw ValidationException::withMessages([
            'provider_slug' => 'The provider_slug field is required.',
        ]);
    }

    private function nullableTrimmed(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function normalizedCpayCurrencyId(Provider $provider, array $validated, bool $partial = false): ?string
    {
        if ($provider->slug !== 'cpay' || $provider->type !== Provider::TYPE_PAYMENT) {
            return null;
        }

        $value = $this->nullableTrimmed($validated['cpay_currency_id'] ?? null);

        if ($value === null && ! $partial) {
            throw ValidationException::withMessages([
                'cpay_currency_id' => ['The cpay_currency_id field is required for CPAY routes.'],
            ]);
        }

        return $value;
    }
}
