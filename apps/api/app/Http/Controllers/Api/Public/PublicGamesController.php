<?php

namespace App\Http\Controllers\Api\Public;

use App\Http\Controllers\Controller;
use App\Http\Resources\GameResource;
use App\Models\Game;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PublicGamesController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'cursor' => ['nullable', 'string'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 24);
        $search = trim((string) ($validated['search'] ?? ''));
        $searchLike = '%'.mb_strtolower($search).'%';

        $games = Game::query()
            ->with(['publisher', 'currencies', 'images.variants'])
            ->where('is_active', true)
            ->when($search !== '', function ($query) use ($searchLike): void {
                $query->where(function ($nestedQuery) use ($searchLike): void {
                    $nestedQuery
                        ->whereRaw('LOWER(name) LIKE ?', [$searchLike])
                        ->orWhereHas('publisher', function ($publisherQuery) use ($searchLike): void {
                            $publisherQuery->whereRaw('LOWER(name) LIKE ?', [$searchLike]);
                        });
                });
            })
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
