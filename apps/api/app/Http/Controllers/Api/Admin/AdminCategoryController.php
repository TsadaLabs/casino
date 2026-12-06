<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class AdminCategoryController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'cursor' => ['nullable', 'string'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 20);

        $categories = Category::query()
            ->withCount('games')
            ->orderBy('id')
            ->cursorPaginate(
                perPage: $perPage,
                columns: ['*'],
                cursorName: 'cursor',
                cursor: $validated['cursor'] ?? null,
            );

        return CategoryResource::collection($categories);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', Rule::unique('categories', 'slug')],
            'image_url' => ['nullable', 'string', 'max:2048'],
            'sort_order' => ['nullable', 'integer'],
        ]);

        $validated['sort_order'] = (int) ($validated['sort_order'] ?? 100);

        $category = Category::query()->create($validated);

        return (new CategoryResource($category))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Category $category): CategoryResource
    {
        return new CategoryResource($category->load('games.images.variants'));
    }

    public function update(Request $request, Category $category): CategoryResource
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'slug' => ['sometimes', 'string', 'max:255', Rule::unique('categories', 'slug')->ignore($category->id)],
            'image_url' => ['nullable', 'string', 'max:2048'],
            'sort_order' => ['sometimes', 'integer'],
        ]);

        $category->update($validated);

        return new CategoryResource($category->refresh());
    }

    public function syncGames(Request $request, Category $category): CategoryResource
    {
        $validated = $request->validate([
            'game_ids' => ['required', 'array'],
            'game_ids.*' => ['integer', 'distinct', 'exists:games,id'],
        ]);

        $gameIds = collect($validated['game_ids'] ?? [])->map(fn ($id): int => (int) $id)->values()->all();

        $category->games()->sync($gameIds);

        return new CategoryResource($category->load(['games.images.variants'])->loadCount('games'));
    }

    public function destroy(Category $category): JsonResponse
    {
        $category->delete();

        return response()->json([], 204);
    }
}
