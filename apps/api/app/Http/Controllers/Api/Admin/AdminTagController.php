<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\TagResource;
use App\Models\RuleTagOutcome;
use App\Models\Tag;
use App\Models\UserTag;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AdminTagController extends Controller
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

        $tagsQuery = Tag::query()
            ->orderBy('code')
            ->orderBy('id');

        if (isset($validated['is_active'])) {
            $tagsQuery->where('is_active', (bool) $validated['is_active']);
        }

        if (isset($validated['search'])) {
            $search = trim($validated['search']);

            if ($search !== '') {
                $tagsQuery->where(function ($query) use ($search): void {
                    if (ctype_digit($search)) {
                        $query->orWhere('id', (int) $search);
                    }

                    $query->orWhere('code', 'ilike', '%'.$search.'%')
                        ->orWhere('name', 'ilike', '%'.$search.'%')
                        ->orWhere('description', 'ilike', '%'.$search.'%');
                });
            }
        }

        $tags = $tagsQuery->cursorPaginate(
            perPage: $perPage,
            columns: ['*'],
            cursorName: 'cursor',
            cursor: $validated['cursor'] ?? null,
        );

        return TagResource::collection($tags);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:191', 'regex:/^[a-z0-9_]+$/'],
            'name' => ['required', 'string', 'max:191'],
            'description' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $code = strtolower(trim($validated['code']));

        $tag = Tag::query()->withTrashed()->where('code', $code)->first();

        if ($tag !== null) {
            if ($tag->trashed()) {
                $tag->restore();
            }

            $tag->forceFill([
                'name' => trim($validated['name']),
                'description' => isset($validated['description']) ? trim((string) $validated['description']) : null,
                'is_active' => (bool) ($validated['is_active'] ?? true),
            ])->save();

            return response()->json([
                'message' => 'Tag upserted.',
                'meta' => ['created' => false],
                'data' => (new TagResource($tag))->resolve(),
            ]);
        }

        $created = Tag::query()->create([
            'code' => $code,
            'name' => trim($validated['name']),
            'description' => isset($validated['description']) ? trim((string) $validated['description']) : null,
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        return response()->json([
            'message' => 'Tag created.',
            'meta' => ['created' => true],
            'data' => (new TagResource($created))->resolve(),
        ], 201);
    }

    public function destroy(Tag $tag): JsonResponse
    {
        $hasActiveAssignments = UserTag::query()
            ->where('tag_id', $tag->id)
            ->whereNull('removed_at')
            ->exists();

        if ($hasActiveAssignments) {
            return response()->json([
                'message' => 'Cannot delete tag with active assignments.',
                'error_code' => 'tags.delete.active_assignments',
            ], 422);
        }

        $hasActiveOutcomes = RuleTagOutcome::query()
            ->where('tag_id', $tag->id)
            ->where('is_active', true)
            ->exists();

        if ($hasActiveOutcomes) {
            return response()->json([
                'message' => 'Cannot delete tag used by active rule outcomes.',
                'error_code' => 'tags.delete.active_outcomes',
            ], 422);
        }

        $tag->delete();

        return response()->json([
            'message' => 'Tag deleted.',
            'meta' => ['deleted' => true],
        ]);
    }
}
