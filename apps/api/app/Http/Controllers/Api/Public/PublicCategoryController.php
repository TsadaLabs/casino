<?php

namespace App\Http\Controllers\Api\Public;

use App\Http\Controllers\Controller;
use App\Http\Resources\CategoryResource;
use App\Http\Resources\GameResource;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PublicCategoryController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'cursor' => ['nullable', 'string'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 12);

        $categories = Category::query()
            ->orderBy('id')
            ->cursorPaginate(
                perPage: $perPage,
                columns: ['*'],
                cursorName: 'cursor',
                cursor: $validated['cursor'] ?? null,
            );

        return CategoryResource::collection($categories);
    }

    public function show(string $slug): CategoryResource
    {
        $category = Category::query()
            ->where('slug', $slug)
            ->firstOrFail();

        return new CategoryResource($category);
    }

    public function games(Request $request, string $slug): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'cursor' => ['nullable', 'string'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 24);

        $category = Category::query()
            ->where('slug', $slug)
            ->firstOrFail();

        $games = $category->games()
            ->with(['publisher', 'currencies', 'images.variants'])
            ->where('games.is_active', true)
            ->orderBy('games.id')
            ->cursorPaginate(
                perPage: $perPage,
                columns: ['games.*'],
                cursorName: 'cursor',
                cursor: $validated['cursor'] ?? null,
            );

        return GameResource::collection($games);
    }
}
