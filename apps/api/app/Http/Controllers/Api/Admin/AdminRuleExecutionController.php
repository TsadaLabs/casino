<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\RuleExecutionResource;
use App\Models\RuleExecution;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AdminRuleExecutionController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'cursor' => ['nullable', 'string'],
            'search' => ['nullable', 'string', 'max:255'],
            'rule_id' => ['nullable', 'integer', 'exists:rules,id'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'event_id' => ['nullable', 'integer', 'exists:events,id'],
            'status' => ['nullable', 'string', 'max:32'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 20);

        $executionsQuery = RuleExecution::query()
            ->with([
                'rule:id,name,code',
                'event:id,event_id,event_type,timestamp',
                'user:id,email',
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if (isset($validated['rule_id'])) {
            $executionsQuery->where('rule_id', (int) $validated['rule_id']);
        }

        if (isset($validated['user_id'])) {
            $executionsQuery->where('user_id', (int) $validated['user_id']);
        }

        if (isset($validated['event_id'])) {
            $executionsQuery->where('event_id', (int) $validated['event_id']);
        }

        if (isset($validated['status']) && trim($validated['status']) !== '') {
            $executionsQuery->where('status', trim($validated['status']));
        }

        if (isset($validated['from'])) {
            $executionsQuery->where('created_at', '>=', $validated['from']);
        }

        if (isset($validated['to'])) {
            $executionsQuery->where('created_at', '<=', $validated['to']);
        }

        if (isset($validated['search'])) {
            $search = trim($validated['search']);

            if ($search !== '') {
                $executionsQuery->where(function ($query) use ($search): void {
                    if (ctype_digit($search)) {
                        $query->orWhere('id', (int) $search)
                            ->orWhere('rule_id', (int) $search)
                            ->orWhere('user_id', (int) $search)
                            ->orWhere('event_id', (int) $search);
                    }

                    $query->orWhere('status', 'ilike', '%'.$search.'%')
                        ->orWhere('dedupe_key', 'ilike', '%'.$search.'%')
                        ->orWhere('error_message', 'ilike', '%'.$search.'%')
                        ->orWhereHas('rule', function ($ruleQuery) use ($search): void {
                            $ruleQuery->where('name', 'ilike', '%'.$search.'%')
                                ->orWhere('code', 'ilike', '%'.$search.'%');
                        })
                        ->orWhereHas('event', function ($eventQuery) use ($search): void {
                            $eventQuery->where('event_id', 'ilike', '%'.$search.'%')
                                ->orWhere('event_type', 'ilike', '%'.$search.'%');
                        });
                });
            }
        }

        $executions = $executionsQuery->cursorPaginate(
            perPage: $perPage,
            columns: ['*'],
            cursorName: 'cursor',
            cursor: $validated['cursor'] ?? null,
        );

        return RuleExecutionResource::collection($executions);
    }
}
