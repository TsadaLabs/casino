<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\PublisherResource;
use App\Models\Publisher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class AdminPublisherController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'cursor' => ['nullable', 'string'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 20);

        $publishers = Publisher::query()
            ->withCount('games')
            ->orderBy('id')
            ->cursorPaginate(
                perPage: $perPage,
                columns: ['*'],
                cursorName: 'cursor',
                cursor: $validated['cursor'] ?? null,
            );

        return PublisherResource::collection($publishers);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', Rule::unique('publishers', 'slug')],
            'image_url' => ['nullable', 'string', 'max:2048'],
            'about' => ['nullable', 'string'],
            'website_url' => ['nullable', 'url', 'max:2048'],
            'logo_background_color' => ['nullable', 'string', 'max:32'],
            'social_links' => ['nullable', 'array'],
        ]);

        $publisher = Publisher::query()->create($validated);

        return (new PublisherResource($publisher))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Publisher $publisher): PublisherResource
    {
        return new PublisherResource($publisher->loadCount('games'));
    }

    public function update(Request $request, Publisher $publisher): PublisherResource
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'slug' => ['sometimes', 'string', 'max:255', Rule::unique('publishers', 'slug')->ignore($publisher->id)],
            'image_url' => ['nullable', 'string', 'max:2048'],
            'about' => ['nullable', 'string'],
            'website_url' => ['nullable', 'url', 'max:2048'],
            'logo_background_color' => ['nullable', 'string', 'max:32'],
            'social_links' => ['nullable', 'array'],
        ]);

        $publisher->update($validated);

        return new PublisherResource($publisher->refresh()->loadCount('games'));
    }

    public function destroy(Publisher $publisher): JsonResponse
    {
        $publisher->delete();

        return response()->json([], 204);
    }
}
