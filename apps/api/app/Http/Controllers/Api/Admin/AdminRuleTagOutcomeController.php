<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\RuleTagOutcomeResource;
use App\Models\RuleTagOutcome;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AdminRuleTagOutcomeController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'cursor' => ['nullable', 'string'],
            'search' => ['nullable', 'string', 'max:255'],
            'rule_id' => ['nullable', 'integer', 'exists:rules,id'],
            'tag_id' => ['nullable', 'integer', 'exists:tags,id'],
            'operation' => ['nullable', 'string', 'max:16'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 20);

        $outcomesQuery = RuleTagOutcome::query()
            ->with([
                'rule:id,code,name',
                'tag:id,code,name,is_active',
            ])
            ->orderBy('rule_id')
            ->orderBy('id');

        if (isset($validated['rule_id'])) {
            $outcomesQuery->where('rule_id', (int) $validated['rule_id']);
        }

        if (isset($validated['tag_id'])) {
            $outcomesQuery->where('tag_id', (int) $validated['tag_id']);
        }

        if (isset($validated['operation']) && trim($validated['operation']) !== '') {
            $outcomesQuery->where('operation', trim($validated['operation']));
        }

        if (isset($validated['is_active'])) {
            $outcomesQuery->where('is_active', (bool) $validated['is_active']);
        }

        if (isset($validated['search'])) {
            $search = trim($validated['search']);

            if ($search !== '') {
                $outcomesQuery->where(function ($query) use ($search): void {
                    if (ctype_digit($search)) {
                        $query->orWhere('id', (int) $search)
                            ->orWhere('rule_id', (int) $search)
                            ->orWhere('tag_id', (int) $search);
                    }

                    $query->orWhere('operation', 'ilike', '%'.$search.'%')
                        ->orWhereHas('rule', function ($ruleQuery) use ($search): void {
                            $ruleQuery->where('code', 'ilike', '%'.$search.'%')
                                ->orWhere('name', 'ilike', '%'.$search.'%');
                        })
                        ->orWhereHas('tag', function ($tagQuery) use ($search): void {
                            $tagQuery->where('code', 'ilike', '%'.$search.'%')
                                ->orWhere('name', 'ilike', '%'.$search.'%');
                        });
                });
            }
        }

        $outcomes = $outcomesQuery->cursorPaginate(
            perPage: $perPage,
            columns: ['*'],
            cursorName: 'cursor',
            cursor: $validated['cursor'] ?? null,
        );

        return RuleTagOutcomeResource::collection($outcomes);
    }
}
