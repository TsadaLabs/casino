<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProviderResource;
use App\Models\Provider;
use App\Models\ProviderCredential;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminProviderController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'cursor' => ['nullable', 'string'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 20);

        $providers = Provider::query()
            ->with('credentials')
            ->orderBy('id')
            ->cursorPaginate(
                perPage: $perPage,
                columns: ['*'],
                cursorName: 'cursor',
                cursor: $validated['cursor'] ?? null,
            );

        return ProviderResource::collection($providers);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'display_name' => ['nullable', 'string', 'max:255'],
            'deposit_description' => ['nullable', 'string', 'max:2000'],
            'withdrawal_description' => ['nullable', 'string', 'max:2000'],
            'display_icon' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'slug' => ['required', 'string', 'max:255', Rule::unique('providers', 'slug')],
            'type' => ['required', 'string', Rule::in(Provider::types())],
            'is_active' => ['sometimes', 'boolean'],
            'config' => ['sometimes', 'array'],
            'config.slotegrator' => ['sometimes', 'array'],
            'config.slotegrator.base_url' => ['required_with:config.slotegrator', 'url', 'max:2048'],
            'config.slotegrator.merchant_id' => ['required_with:config.slotegrator', 'string', 'max:255'],
            'config.slotegrator.merchant_key' => ['required_with:config.slotegrator', 'string', 'max:255'],
            'config.slotegrator.timeout' => ['required_with:config.slotegrator', 'integer', 'min:1', 'max:120'],
            'config.slotegrator.verify_ssl' => ['required_with:config.slotegrator', 'boolean'],
            'config.dummy' => ['sometimes', 'array'],
            'config.dummy.mode' => ['required_with:config.dummy', 'string', Rule::in(['manual'])],
            'config.dummy.auto_confirm_deposit' => ['required_with:config.dummy', 'boolean'],
            'config.dummy.auto_confirm_withdrawal' => ['required_with:config.dummy', 'boolean'],
            'config.cpay' => ['sometimes', 'array'],
            'config.cpay.base_url' => ['required_with:config.cpay', 'url', 'max:2048'],
            'config.cpay.public_key' => ['required_with:config.cpay', 'string', 'max:255'],
            'config.cpay.private_key' => ['required_with:config.cpay', 'string', 'max:255'],
            'config.cpay.timeout' => ['required_with:config.cpay', 'integer', 'min:1', 'max:120'],
            'config.cpay.verify_ssl' => ['required_with:config.cpay', 'boolean'],
            'config.resend' => ['sometimes', 'array'],
            'config.resend.api_key' => ['required_with:config.resend', 'string', 'max:255'],
            'config.google_tag' => ['sometimes', 'array'],
            'config.google_tag.tag_id' => ['nullable', 'string', 'max:128', 'regex:/^[A-Za-z0-9_-]+$/'],
            'config.oauth' => ['sometimes', 'array'],
            'config.oauth.provider' => ['required_with:config.oauth', 'string', Rule::in(['google', 'facebook'])],
            'config.oauth.client_id' => ['required_with:config.oauth', 'string', 'max:512'],
            'config.oauth.client_secret' => ['required_with:config.oauth', 'string', 'max:512'],
            'config.oauth.redirect_uri' => ['nullable', 'url', 'max:2048'],
            'config.oauth.frontend_callback_url' => ['nullable', 'url', 'max:2048'],
            'config.gamingdbx' => ['sometimes', 'array'],
            'config.gamingdbx.base_url' => ['required_with:config.gamingdbx', 'url', 'max:2048'],
            'config.gamingdbx.api_key' => ['nullable', 'string', 'max:2048'],
            'config.gamingdbx.timeout' => ['required_with:config.gamingdbx', 'integer', 'min:1', 'max:120'],
            'config.gamingdbx.verify_ssl' => ['required_with:config.gamingdbx', 'boolean'],
        ]);

        $gamingDbxApiKey = $this->pullGamingDbxApiKey($validated);
        $this->ensureGamingDbxKeyForActivation($validated, null, $gamingDbxApiKey);

        if (isset($validated['config']['oauth']) && is_array($validated['config']['oauth'])) {
            unset($validated['config']['oauth']['redirect_uri'], $validated['config']['oauth']['frontend_callback_url']);
        }

        $provider = Provider::query()->create([
            'name' => $validated['name'],
            'display_name' => $validated['display_name'] ?? null,
            'deposit_description' => $validated['deposit_description'] ?? null,
            'withdrawal_description' => $validated['withdrawal_description'] ?? null,
            'display_icon' => $validated['display_icon'] ?? null,
            'sort_order' => $validated['sort_order'] ?? 0,
            'slug' => $validated['slug'],
            'type' => $validated['type'],
            'is_active' => $validated['is_active'] ?? true,
            'config' => $validated['config'] ?? null,
        ]);

        $this->saveGamingDbxApiKey($provider, $gamingDbxApiKey);

        return (new ProviderResource($provider->load('credentials')))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Provider $provider): ProviderResource
    {
        return new ProviderResource($provider->load('credentials'));
    }

    public function update(Request $request, Provider $provider): ProviderResource
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'display_name' => ['nullable', 'string', 'max:255'],
            'deposit_description' => ['nullable', 'string', 'max:2000'],
            'withdrawal_description' => ['nullable', 'string', 'max:2000'],
            'display_icon' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'slug' => ['sometimes', 'string', 'max:255', Rule::unique('providers', 'slug')->ignore($provider->id)],
            'type' => ['sometimes', 'string', Rule::in(Provider::types())],
            'is_active' => ['sometimes', 'boolean'],
            'config' => ['sometimes', 'array'],
            'config.slotegrator' => ['sometimes', 'array'],
            'config.slotegrator.base_url' => ['required_with:config.slotegrator', 'url', 'max:2048'],
            'config.slotegrator.merchant_id' => ['required_with:config.slotegrator', 'string', 'max:255'],
            'config.slotegrator.merchant_key' => ['sometimes', 'string', 'max:255'],
            'config.slotegrator.timeout' => ['required_with:config.slotegrator', 'integer', 'min:1', 'max:120'],
            'config.slotegrator.verify_ssl' => ['required_with:config.slotegrator', 'boolean'],
            'config.dummy' => ['sometimes', 'array'],
            'config.dummy.mode' => ['required_with:config.dummy', 'string', Rule::in(['manual'])],
            'config.dummy.auto_confirm_deposit' => ['required_with:config.dummy', 'boolean'],
            'config.dummy.auto_confirm_withdrawal' => ['required_with:config.dummy', 'boolean'],
            'config.cpay' => ['sometimes', 'array'],
            'config.cpay.base_url' => ['required_with:config.cpay', 'url', 'max:2048'],
            'config.cpay.public_key' => ['required_with:config.cpay', 'string', 'max:255'],
            'config.cpay.private_key' => ['sometimes', 'string', 'max:255'],
            'config.cpay.timeout' => ['required_with:config.cpay', 'integer', 'min:1', 'max:120'],
            'config.cpay.verify_ssl' => ['required_with:config.cpay', 'boolean'],
            'config.resend' => ['sometimes', 'array'],
            'config.resend.api_key' => ['sometimes', 'string', 'max:255'],
            'config.google_tag' => ['sometimes', 'array'],
            'config.google_tag.tag_id' => ['nullable', 'string', 'max:128', 'regex:/^[A-Za-z0-9_-]+$/'],
            'config.oauth' => ['sometimes', 'array'],
            'config.oauth.provider' => ['required_with:config.oauth', 'string', Rule::in(['google', 'facebook'])],
            'config.oauth.client_id' => ['required_with:config.oauth', 'string', 'max:512'],
            'config.oauth.client_secret' => ['sometimes', 'string', 'max:512'],
            'config.oauth.redirect_uri' => ['nullable', 'url', 'max:2048'],
            'config.oauth.frontend_callback_url' => ['nullable', 'url', 'max:2048'],
            'config.gamingdbx' => ['sometimes', 'array'],
            'config.gamingdbx.base_url' => ['required_with:config.gamingdbx', 'url', 'max:2048'],
            'config.gamingdbx.api_key' => ['nullable', 'string', 'max:2048'],
            'config.gamingdbx.timeout' => ['required_with:config.gamingdbx', 'integer', 'min:1', 'max:120'],
            'config.gamingdbx.verify_ssl' => ['required_with:config.gamingdbx', 'boolean'],
        ]);

        $gamingDbxApiKey = $this->pullGamingDbxApiKey($validated);
        $this->ensureGamingDbxKeyForActivation($validated, $provider, $gamingDbxApiKey);

        if (isset($validated['config']['slotegrator']) && is_array($validated['config']['slotegrator'])) {
            $incomingSlotegrator = $validated['config']['slotegrator'];

            if (($incomingSlotegrator['merchant_key'] ?? null) === '********') {
                unset($incomingSlotegrator['merchant_key']);
            }

            $existingConfig = is_array($provider->config) ? $provider->config : [];
            $existingSlotegrator = isset($existingConfig['slotegrator']) && is_array($existingConfig['slotegrator'])
                ? $existingConfig['slotegrator']
                : [];

            if (! array_key_exists('merchant_key', $incomingSlotegrator) && array_key_exists('merchant_key', $existingSlotegrator)) {
                $incomingSlotegrator['merchant_key'] = $existingSlotegrator['merchant_key'];
            }

            if (! is_string($incomingSlotegrator['merchant_key'] ?? null) || trim($incomingSlotegrator['merchant_key']) === '') {
                throw ValidationException::withMessages([
                    'config.slotegrator.merchant_key' => 'The config.slotegrator.merchant_key field is required.',
                ]);
            }

            $validated['config']['slotegrator'] = $incomingSlotegrator;
        }

        if (isset($validated['config']['resend']) && is_array($validated['config']['resend'])) {
            $incomingResend = $validated['config']['resend'];

            if (($incomingResend['api_key'] ?? null) === '********************') {
                unset($incomingResend['api_key']);
            }

            $existingConfig = is_array($provider->config) ? $provider->config : [];
            $existingResend = isset($existingConfig['resend']) && is_array($existingConfig['resend'])
                ? $existingConfig['resend']
                : [];

            if (! array_key_exists('api_key', $incomingResend) && array_key_exists('api_key', $existingResend)) {
                $incomingResend['api_key'] = $existingResend['api_key'];
            }

            if (! is_string($incomingResend['api_key'] ?? null) || trim($incomingResend['api_key']) === '') {
                throw ValidationException::withMessages([
                    'config.resend.api_key' => 'The config.resend.api_key field is required.',
                ]);
            }

            $validated['config']['resend'] = $incomingResend;
        }

        if (isset($validated['config']['cpay']) && is_array($validated['config']['cpay'])) {
            $incomingCpay = $validated['config']['cpay'];

            if (($incomingCpay['private_key'] ?? null) === '********') {
                unset($incomingCpay['private_key']);
            }

            $existingConfig = is_array($provider->config) ? $provider->config : [];
            $existingCpay = isset($existingConfig['cpay']) && is_array($existingConfig['cpay'])
                ? $existingConfig['cpay']
                : [];

            if (! array_key_exists('private_key', $incomingCpay) && array_key_exists('private_key', $existingCpay)) {
                $incomingCpay['private_key'] = $existingCpay['private_key'];
            }

            if (! is_string($incomingCpay['private_key'] ?? null) || trim($incomingCpay['private_key']) === '') {
                throw ValidationException::withMessages([
                    'config.cpay.private_key' => 'The config.cpay.private_key field is required.',
                ]);
            }

            $validated['config']['cpay'] = $incomingCpay;
        }

        if (isset($validated['config']['oauth']) && is_array($validated['config']['oauth'])) {
            $incomingOauth = $validated['config']['oauth'];
            unset($incomingOauth['redirect_uri'], $incomingOauth['frontend_callback_url']);

            if (($incomingOauth['client_secret'] ?? null) === '********') {
                unset($incomingOauth['client_secret']);
            }

            $existingConfig = is_array($provider->config) ? $provider->config : [];
            $existingOauth = isset($existingConfig['oauth']) && is_array($existingConfig['oauth'])
                ? $existingConfig['oauth']
                : [];

            if (! array_key_exists('client_secret', $incomingOauth) && array_key_exists('client_secret', $existingOauth)) {
                $incomingOauth['client_secret'] = $existingOauth['client_secret'];
            }

            if (! is_string($incomingOauth['client_secret'] ?? null) || trim($incomingOauth['client_secret']) === '') {
                throw ValidationException::withMessages([
                    'config.oauth.client_secret' => 'The config.oauth.client_secret field is required.',
                ]);
            }

            $validated['config']['oauth'] = $incomingOauth;
        }

        $provider->update($validated);

        $this->saveGamingDbxApiKey($provider, $gamingDbxApiKey);

        return new ProviderResource($provider->refresh()->load('credentials'));
    }

    public function destroy(Provider $provider): JsonResponse
    {
        $provider->delete();

        return response()->json([], 204);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function pullGamingDbxApiKey(array &$validated): ?string
    {
        if (! isset($validated['config']['gamingdbx']) || ! is_array($validated['config']['gamingdbx'])) {
            return null;
        }

        $apiKey = $validated['config']['gamingdbx']['api_key'] ?? null;
        unset($validated['config']['gamingdbx']['api_key']);

        if (! is_string($apiKey)) {
            return null;
        }

        $apiKey = trim($apiKey);

        return $apiKey === '' || $apiKey === '********' ? null : $apiKey;
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function ensureGamingDbxKeyForActivation(array $validated, ?Provider $provider, ?string $incomingApiKey): void
    {
        $slug = mb_strtolower((string) ($validated['slug'] ?? $provider?->slug ?? ''));
        $isActive = (bool) ($validated['is_active'] ?? $provider?->is_active ?? true);

        if ($slug !== 'gamingdbx' || ! $isActive || $incomingApiKey !== null) {
            return;
        }

        $hasStoredKey = $provider?->credentials()
            ->where('name', 'api_key')
            ->exists() ?? false;

        if (! $hasStoredKey) {
            throw ValidationException::withMessages([
                'config.gamingdbx.api_key' => 'Configure the GamingDBX API key before enabling the provider.',
            ]);
        }
    }

    private function saveGamingDbxApiKey(Provider $provider, ?string $apiKey): void
    {
        if ($apiKey === null || mb_strtolower($provider->slug) !== 'gamingdbx') {
            return;
        }

        ProviderCredential::query()->updateOrCreate(
            [
                'provider_id' => $provider->id,
                'name' => 'api_key',
            ],
            [
                'value' => $apiKey,
                'rotated_at' => now(),
            ],
        );
    }
}
