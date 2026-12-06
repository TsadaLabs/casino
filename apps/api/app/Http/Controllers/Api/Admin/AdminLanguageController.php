<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\LanguageResource;
use App\Models\Language;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminLanguageController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:500'],
            'cursor' => ['nullable', 'string'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 20);

        $languages = Language::query()
            ->orderByDesc('is_default')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->cursorPaginate(
                perPage: $perPage,
                columns: ['*'],
                cursorName: 'cursor',
                cursor: $validated['cursor'] ?? null,
            );

        return LanguageResource::collection($languages);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'min:2', 'max:10', 'regex:/^[A-Za-z]{2,3}(?:-[A-Za-z0-9]{2,8})?$/', Rule::unique('languages', 'code')],
            'name' => ['required', 'string', 'max:255'],
            'native_name' => ['nullable', 'string', 'max:255'],
            'locale' => ['required', 'string', 'max:16', 'regex:/^[a-z]{2,3}(?:-[A-Z]{2})?$/', Rule::unique('languages', 'locale')],
            'is_default' => ['nullable', 'boolean'],
            'is_enabled' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer'],
        ]);

        $language = DB::transaction(function () use ($validated): Language {
            $payload = [
                'code' => strtolower($validated['code']),
                'name' => $validated['name'],
                'native_name' => $validated['native_name'] ?? null,
                'locale' => $validated['locale'],
                'is_default' => (bool) ($validated['is_default'] ?? false),
                'is_enabled' => (bool) ($validated['is_enabled'] ?? true),
                'sort_order' => (int) ($validated['sort_order'] ?? 0),
            ];

            $hasDefault = Language::query()->where('is_default', true)->exists();

            if (!$hasDefault) {
                $payload['is_default'] = true;
            }

            if ($payload['is_default']) {
                $payload['is_enabled'] = true;

                Language::query()
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
            }

            return Language::query()->create($payload);
        });

        return (new LanguageResource($language))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Language $language): LanguageResource
    {
        return new LanguageResource($language);
    }

    public function update(Request $request, Language $language): LanguageResource
    {
        $validated = $request->validate([
            'code' => ['sometimes', 'string', 'min:2', 'max:10', 'regex:/^[A-Za-z]{2,3}(?:-[A-Za-z0-9]{2,8})?$/', Rule::unique('languages', 'code')->ignore($language->id)],
            'name' => ['sometimes', 'string', 'max:255'],
            'native_name' => ['nullable', 'string', 'max:255'],
            'locale' => ['sometimes', 'string', 'max:16', 'regex:/^[a-z]{2,3}(?:-[A-Z]{2})?$/', Rule::unique('languages', 'locale')->ignore($language->id)],
            'is_default' => ['sometimes', 'boolean'],
            'is_enabled' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer'],
        ]);

        $updatedLanguage = DB::transaction(function () use ($language, $validated): Language {
            $payload = [];

            if (array_key_exists('code', $validated)) {
                $payload['code'] = strtolower($validated['code']);
            }

            if (array_key_exists('name', $validated)) {
                $payload['name'] = $validated['name'];
            }

            if (array_key_exists('native_name', $validated)) {
                $payload['native_name'] = $validated['native_name'];
            }

            if (array_key_exists('locale', $validated)) {
                $payload['locale'] = $validated['locale'];
            }

            if (array_key_exists('sort_order', $validated)) {
                $payload['sort_order'] = (int) $validated['sort_order'];
            }

            $targetIsDefault = (bool) ($validated['is_default'] ?? $language->is_default);
            $targetIsEnabled = (bool) ($validated['is_enabled'] ?? $language->is_enabled);

            if (!$targetIsEnabled && $language->is_default && !$targetIsDefault) {
                throw ValidationException::withMessages([
                    'is_enabled' => ['Default language cannot be disabled. Set another default language first.'],
                ]);
            }

            if (!$targetIsEnabled && $language->is_default && $targetIsDefault) {
                throw ValidationException::withMessages([
                    'is_enabled' => ['Default language cannot be disabled. Set another default language first.'],
                ]);
            }

            if (array_key_exists('is_default', $validated) && $validated['is_default'] === false && $language->is_default) {
                throw ValidationException::withMessages([
                    'is_default' => ['Default language cannot be unset directly. Set another default language first.'],
                ]);
            }

            if ($targetIsDefault) {
                Language::query()
                    ->where('id', '!=', $language->id)
                    ->where('is_default', true)
                    ->update(['is_default' => false]);

                $payload['is_default'] = true;
                $payload['is_enabled'] = true;
            } elseif (array_key_exists('is_enabled', $validated)) {
                $payload['is_enabled'] = $targetIsEnabled;
            }

            $language->update($payload);

            return $language->refresh();
        });

        return new LanguageResource($updatedLanguage);
    }

    public function destroy(Language $language): JsonResponse
    {
        if ($language->is_default) {
            throw ValidationException::withMessages([
                'language' => ['Default language cannot be deleted. Set another default language first.'],
            ]);
        }

        $language->delete();

        return response()->json([], 204);
    }
}
