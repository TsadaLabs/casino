<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\GameResource;
use App\Models\Game;
use App\Services\GameImageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminGameController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'cursor' => ['nullable', 'string'],
            'search' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 20);

        $gamesQuery = Game::query()
            ->with(['publisher', 'categories', 'currencies', 'images.variants'])
            ->orderBy('id');

        if (isset($validated['search'])) {
            $search = trim($validated['search']);

            if ($search !== '') {
                $gamesQuery->where(function ($query) use ($search): void {
                    if (ctype_digit($search)) {
                        $query->orWhere('id', (int) $search);
                    }

                    $query->orWhere('name', 'ilike', '%'.$search.'%')
                        ->orWhereHas('publisher', function ($publisherQuery) use ($search): void {
                            $publisherQuery->where('name', 'ilike', '%'.$search.'%');
                        })
                        ->orWhereHas('categories', function ($categoryQuery) use ($search): void {
                            $categoryQuery->where('name', 'ilike', '%'.$search.'%');
                        });
                });
            }
        }

        if (array_key_exists('is_active', $validated)) {
            $gamesQuery->where('is_active', (bool) $validated['is_active']);
        }

        $games = $gamesQuery->cursorPaginate(
            perPage: $perPage,
            columns: ['*'],
            cursorName: 'cursor',
            cursor: $validated['cursor'] ?? null,
        );

        return GameResource::collection($games);
    }

    public function store(Request $request, GameImageService $gameImages): JsonResponse
    {
        $validated = $request->validate([
            'publisher_id' => ['required', 'integer', 'exists:publishers,id'],
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', Rule::unique('games', 'slug')],
            'image_url' => ['nullable', 'string', 'max:2048'],
            'description' => ['nullable', 'string'],
            'game_type' => ['nullable', 'string', 'max:64'],
            'is_active' => ['nullable', 'boolean'],
            'category_ids' => ['nullable', 'array'],
            'category_ids.*' => ['integer', 'distinct', 'exists:categories,id'],
            'currency_ids' => ['nullable', 'array'],
            'currency_ids.*' => ['integer', 'distinct', 'exists:currencies,id'],
        ]);

        $game = DB::transaction(function () use ($validated, $gameImages): Game {
            $game = Game::query()->create([
                'publisher_id' => (int) $validated['publisher_id'],
                'name' => $validated['name'],
                'slug' => $validated['slug'],
                'description' => $validated['description'] ?? null,
                'game_type' => $validated['game_type'] ?? null,
                'is_active' => (bool) ($validated['is_active'] ?? true),
            ]);

            if (array_key_exists('image_url', $validated)) {
                $gameImages->setPrimaryUrl($game, $validated['image_url']);
            }

            $game->categories()->sync($validated['category_ids'] ?? []);
            $game->currencies()->sync($validated['currency_ids'] ?? []);

            return $game->load(['publisher', 'categories', 'currencies', 'images.variants']);
        });

        return (new GameResource($game))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Game $game): GameResource
    {
        return new GameResource($game->load([
            'publisher',
            'categories',
            'currencies',
            'images.variants',
        ]));
    }

    public function update(Request $request, Game $game, GameImageService $gameImages): GameResource
    {
        $validated = $request->validate([
            'publisher_id' => ['sometimes', 'integer', 'exists:publishers,id'],
            'name' => ['sometimes', 'string', 'max:255'],
            'slug' => ['sometimes', 'string', 'max:255', Rule::unique('games', 'slug')->ignore($game->id)],
            'image_url' => ['nullable', 'string', 'max:2048'],
            'description' => ['nullable', 'string'],
            'game_type' => ['nullable', 'string', 'max:64'],
            'is_active' => ['sometimes', 'boolean'],
            'category_ids' => ['nullable', 'array'],
            'category_ids.*' => ['integer', 'distinct', 'exists:categories,id'],
            'currency_ids' => ['nullable', 'array'],
            'currency_ids.*' => ['integer', 'distinct', 'exists:currencies,id'],
        ]);

        $updatedGame = DB::transaction(function () use ($game, $validated, $gameImages): Game {
            $payload = [];

            if (array_key_exists('publisher_id', $validated)) {
                $payload['publisher_id'] = (int) $validated['publisher_id'];
            }

            if (array_key_exists('name', $validated)) {
                $payload['name'] = $validated['name'];
            }

            if (array_key_exists('slug', $validated)) {
                $payload['slug'] = $validated['slug'];
            }

            if (array_key_exists('description', $validated)) {
                $payload['description'] = $validated['description'];
            }

            if (array_key_exists('game_type', $validated)) {
                $payload['game_type'] = $validated['game_type'];
            }

            if (array_key_exists('is_active', $validated)) {
                $payload['is_active'] = (bool) $validated['is_active'];
            }

            if ($payload !== []) {
                $game->update($payload);
            }

            if (array_key_exists('image_url', $validated)) {
                $gameImages->setPrimaryUrl($game, $validated['image_url']);
            }

            if (array_key_exists('category_ids', $validated)) {
                $game->categories()->sync($validated['category_ids'] ?? []);
            }

            if (array_key_exists('currency_ids', $validated)) {
                $game->currencies()->sync($validated['currency_ids'] ?? []);
            }

            return $game->refresh()->load(['publisher', 'categories', 'currencies', 'images.variants']);
        });

        return new GameResource($updatedGame);
    }

    public function markImagePrimary(Game $game, int $image, GameImageService $gameImages): GameResource
    {
        $gameImage = $game->images()->whereKey($image)->firstOrFail();

        $gameImages->markPrimary($game, $gameImage);

        return new GameResource($game->refresh()->load([
            'publisher',
            'categories',
            'currencies',
            'images.variants',
        ]));
    }

    public function destroy(Game $game): JsonResponse
    {
        $game->delete();

        return response()->json([], 204);
    }

    public function disableWithoutImages(Request $request): JsonResponse
    {
        $request->validate([
            'confirm' => ['accepted'],
        ]);

        $affected = Game::query()
            ->where('is_active', true)
            ->whereDoesntHave('images.variants')
            ->update([
                'is_active' => false,
                'updated_at' => now(),
            ]);

        return response()->json([
            'data' => [
                'disabled_games' => $affected,
                'message' => "{$affected} games without images disabled.",
            ],
        ]);
    }
}
