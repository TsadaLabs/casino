<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\CountryResource;
use App\Models\Country;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class AdminCountryController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:500'],
            'cursor' => ['nullable', 'string'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 20);

        $countries = Country::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->cursorPaginate(
                perPage: $perPage,
                columns: ['*'],
                cursorName: 'cursor',
                cursor: $validated['cursor'] ?? null,
            );

        return CountryResource::collection($countries);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'size:2', 'regex:/^[A-Za-z]{2}$/', Rule::unique('countries', 'code')],
            'name' => ['required', 'string', 'max:255'],
            'phone_code' => ['nullable', 'string', 'max:8', 'regex:/^\+[0-9]{1,6}$/'],
            'is_restricted' => ['nullable', 'boolean'],
            'is_enabled' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer'],
        ]);

        $country = Country::query()->create([
            'code' => strtoupper($validated['code']),
            'name' => $validated['name'],
            'phone_code' => $validated['phone_code'] ?? null,
            'is_restricted' => (bool) ($validated['is_restricted'] ?? false),
            'is_enabled' => (bool) ($validated['is_enabled'] ?? true),
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
        ]);

        return (new CountryResource($country))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Country $country): CountryResource
    {
        return new CountryResource($country);
    }

    public function update(Request $request, Country $country): CountryResource
    {
        $validated = $request->validate([
            'code' => ['sometimes', 'string', 'size:2', 'regex:/^[A-Za-z]{2}$/', Rule::unique('countries', 'code')->ignore($country->id)],
            'name' => ['sometimes', 'string', 'max:255'],
            'phone_code' => ['nullable', 'string', 'max:8', 'regex:/^\+[0-9]{1,6}$/'],
            'is_restricted' => ['sometimes', 'boolean'],
            'is_enabled' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer'],
        ]);

        $payload = [];

        if (array_key_exists('code', $validated)) {
            $payload['code'] = strtoupper($validated['code']);
        }

        if (array_key_exists('name', $validated)) {
            $payload['name'] = $validated['name'];
        }

        if (array_key_exists('phone_code', $validated)) {
            $payload['phone_code'] = $validated['phone_code'];
        }

        if (array_key_exists('is_restricted', $validated)) {
            $payload['is_restricted'] = (bool) $validated['is_restricted'];
        }

        if (array_key_exists('is_enabled', $validated)) {
            $payload['is_enabled'] = (bool) $validated['is_enabled'];
        }

        if (array_key_exists('sort_order', $validated)) {
            $payload['sort_order'] = (int) $validated['sort_order'];
        }

        $country->update($payload);

        return new CountryResource($country->refresh());
    }

    public function destroy(Country $country): JsonResponse
    {
        $country->delete();

        return response()->json([], 204);
    }
}
