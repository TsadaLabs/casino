<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\CasinoRankResource;
use App\Models\CasinoRank;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class AdminRankController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'cursor' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $ranks = CasinoRank::query()
            ->when(array_key_exists('is_active', $validated), fn ($query) => $query->where('is_active', (bool) $validated['is_active']))
            ->orderBy('threshold_xp')
            ->orderBy('id')
            ->cursorPaginate(
                perPage: (int) ($validated['per_page'] ?? 20),
                columns: ['*'],
                cursorName: 'cursor',
                cursor: $validated['cursor'] ?? null,
            );

        return CasinoRankResource::collection($ranks);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:64', 'regex:/^[a-zA-Z0-9_-]+$/', Rule::unique('casino_ranks', 'code')],
            'name' => ['required', 'string', 'max:128'],
            'threshold_xp' => ['required', 'integer', 'min:0'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'benefits' => ['nullable', 'array'],
            'avatar_path' => ['nullable', 'string', 'max:512', 'regex:/^\/[A-Za-z0-9._~\-\/]+$/'],
        ]);

        $rank = CasinoRank::query()->create([
            'code' => strtolower($validated['code']),
            'name' => $validated['name'],
            'threshold_xp' => (int) $validated['threshold_xp'],
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'is_active' => (bool) ($validated['is_active'] ?? true),
            'benefits' => $validated['benefits'] ?? null,
            'avatar_path' => $validated['avatar_path'] ?? null,
        ]);

        return (new CasinoRankResource($rank))
            ->response()
            ->setStatusCode(201);
    }

    public function show(CasinoRank $rank): CasinoRankResource
    {
        return new CasinoRankResource($rank);
    }

    public function update(Request $request, CasinoRank $rank): CasinoRankResource
    {
        $validated = $request->validate([
            'code' => ['sometimes', 'string', 'max:64', 'regex:/^[a-zA-Z0-9_-]+$/', Rule::unique('casino_ranks', 'code')->ignore($rank->id)],
            'name' => ['sometimes', 'string', 'max:128'],
            'threshold_xp' => ['sometimes', 'integer', 'min:0'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
            'benefits' => ['nullable', 'array'],
            'avatar_path' => ['nullable', 'string', 'max:512', 'regex:/^\/[A-Za-z0-9._~\-\/]+$/'],
        ]);

        if (array_key_exists('code', $validated)) {
            $validated['code'] = strtolower($validated['code']);
        }

        $rank->update($validated);

        return new CasinoRankResource($rank->refresh());
    }

    public function destroy(CasinoRank $rank): JsonResponse
    {
        $rank->delete();

        return response()->json([], 204);
    }
}
