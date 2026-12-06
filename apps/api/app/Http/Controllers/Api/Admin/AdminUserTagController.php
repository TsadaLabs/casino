<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserTagResource;
use App\Models\UserTag;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AdminUserTagController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'cursor' => ['nullable', 'string'],
            'search' => ['nullable', 'string', 'max:255'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'tag_id' => ['nullable', 'integer', 'exists:tags,id'],
            'rule_execution_id' => ['nullable', 'integer', 'exists:rule_executions,id'],
            'source_type' => ['nullable', 'string', 'max:32'],
            'is_active' => ['nullable', 'boolean'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 20);

        $userTagsQuery = UserTag::query()
            ->with([
                'user:id,email',
                'tag:id,code,name,is_active',
                'assignedRuleExecution:id,rule_id,status,matched_at',
                'removedRuleExecution:id,rule_id,status,matched_at',
            ])
            ->orderByDesc('assigned_at')
            ->orderByDesc('id');

        if (isset($validated['user_id'])) {
            $userTagsQuery->where('user_id', (int) $validated['user_id']);
        }

        if (isset($validated['tag_id'])) {
            $userTagsQuery->where('tag_id', (int) $validated['tag_id']);
        }

        if (isset($validated['rule_execution_id'])) {
            $executionId = (int) $validated['rule_execution_id'];
            $userTagsQuery->where(function ($query) use ($executionId): void {
                $query->where('rule_execution_id', $executionId)
                    ->orWhere('removed_rule_execution_id', $executionId);
            });
        }

        if (isset($validated['source_type']) && trim($validated['source_type']) !== '') {
            $sourceType = trim($validated['source_type']);
            $userTagsQuery->where(function ($query) use ($sourceType): void {
                $query->where('source_type', $sourceType)
                    ->orWhere('removed_source_type', $sourceType);
            });
        }

        if (isset($validated['is_active'])) {
            if ((bool) $validated['is_active']) {
                $userTagsQuery->whereNull('removed_at');
            } else {
                $userTagsQuery->whereNotNull('removed_at');
            }
        }

        if (isset($validated['from'])) {
            $userTagsQuery->where('assigned_at', '>=', $validated['from']);
        }

        if (isset($validated['to'])) {
            $userTagsQuery->where('assigned_at', '<=', $validated['to']);
        }

        if (isset($validated['search'])) {
            $search = trim($validated['search']);

            if ($search !== '') {
                $userTagsQuery->where(function ($query) use ($search): void {
                    if (ctype_digit($search)) {
                        $id = (int) $search;
                        $query->orWhere('id', $id)
                            ->orWhere('user_id', $id)
                            ->orWhere('tag_id', $id)
                            ->orWhere('rule_execution_id', $id)
                            ->orWhere('removed_rule_execution_id', $id);
                    }

                    $query->orWhere('source_type', 'ilike', '%'.$search.'%')
                        ->orWhere('removed_source_type', 'ilike', '%'.$search.'%')
                        ->orWhereHas('tag', function ($tagQuery) use ($search): void {
                            $tagQuery->where('code', 'ilike', '%'.$search.'%')
                                ->orWhere('name', 'ilike', '%'.$search.'%');
                        })
                        ->orWhereHas('user', function ($userQuery) use ($search): void {
                            $userQuery->where('email', 'ilike', '%'.$search.'%');
                        });
                });
            }
        }

        $userTags = $userTagsQuery->cursorPaginate(
            perPage: $perPage,
            columns: ['*'],
            cursorName: 'cursor',
            cursor: $validated['cursor'] ?? null,
        );

        return UserTagResource::collection($userTags);
    }
}
