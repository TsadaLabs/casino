<?php

namespace App\Http\Controllers\Api\Public;

use App\Http\Controllers\Controller;
use App\Http\Resources\GameResource;
use App\Http\Resources\PublisherResource;
use App\Models\Publisher;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PublicPublisherController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'cursor' => ['nullable', 'string'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 12);

        $publishers = Publisher::query()
            ->orderBy('id')
            ->cursorPaginate(
                perPage: $perPage,
                columns: ['*'],
                cursorName: 'cursor',
                cursor: $validated['cursor'] ?? null,
            );

        return PublisherResource::collection($publishers);
    }

    public function show(string $slug): PublisherResource
    {
        $publisher = Publisher::query()
            ->where('slug', $slug)
            ->firstOrFail();

        return new PublisherResource($publisher);
    }

    public function games(Request $request, string $slug): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'cursor' => ['nullable', 'string'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 24);

        $publisher = Publisher::query()
            ->where('slug', $slug)
            ->firstOrFail();

        $games = $publisher->games()
            ->with(['publisher', 'currencies', 'images.variants'])
            ->where('games.is_active', true)
            ->orderBy('id')
            ->cursorPaginate(
                perPage: $perPage,
                columns: ['*'],
                cursorName: 'cursor',
                cursor: $validated['cursor'] ?? null,
            );

        return GameResource::collection($games);
    }
}
