<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\RuleResource;
use App\Models\Rule;
use App\Rules\ValidateRuleConditions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule as ValidationRule;

class AdminRuleController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'cursor' => ['nullable', 'string'],
            'search' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
            'trigger_type' => ['nullable', 'string', 'max:64'],
            'event_type' => ['nullable', 'string', 'max:128'],
            'outcome_type' => ['nullable', 'string', 'max:64'],
            'entity_type' => ['nullable', 'string', 'max:64'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 20);

        $rulesQuery = Rule::query()
            ->orderBy('priority')
            ->orderBy('id');

        if (isset($validated['is_active'])) {
            $rulesQuery->where('is_active', (bool) $validated['is_active']);
        }

        if (isset($validated['trigger_type']) && trim($validated['trigger_type']) !== '') {
            $rulesQuery->where('trigger_type', trim($validated['trigger_type']));
        }

        if (isset($validated['event_type']) && trim($validated['event_type']) !== '') {
            $rulesQuery->where('event_type', trim($validated['event_type']));
        }

        if (isset($validated['outcome_type']) && trim($validated['outcome_type']) !== '') {
            $rulesQuery->where('outcome_type', trim($validated['outcome_type']));
        }

        if (isset($validated['entity_type']) && trim($validated['entity_type']) !== '') {
            $rulesQuery->where('entity_type', trim($validated['entity_type']));
        }

        if (isset($validated['search'])) {
            $search = trim($validated['search']);

            if ($search !== '') {
                $rulesQuery->where(function ($query) use ($search): void {
                    if (ctype_digit($search)) {
                        $query->orWhere('id', (int) $search);
                    }

                    $query->orWhere('name', 'ilike', '%'.$search.'%')
                        ->orWhere('code', 'ilike', '%'.$search.'%')
                        ->orWhere('description', 'ilike', '%'.$search.'%')
                        ->orWhere('event_type', 'ilike', '%'.$search.'%')
                        ->orWhere('trigger_type', 'ilike', '%'.$search.'%')
                        ->orWhere('outcome_type', 'ilike', '%'.$search.'%');
                });
            }
        }

        $rules = $rulesQuery->cursorPaginate(
            perPage: $perPage,
            columns: ['*'],
            cursorName: 'cursor',
            cursor: $validated['cursor'] ?? null,
        );

        return RuleResource::collection($rules);
    }

    public function show(Rule $rule): RuleResource
    {
        return new RuleResource($rule);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validatePayload($request);

        $rule = Rule::query()->create($this->payloadToAttributes($validated));

        return response()->json([
            'message' => 'Rule created.',
            'data' => (new RuleResource($rule))->resolve(),
        ], 201);
    }

    public function update(Request $request, Rule $rule): JsonResponse
    {
        $validated = $this->validatePayload($request, $rule);

        $rule->forceFill($this->payloadToAttributes($validated))->save();

        return response()->json([
            'message' => 'Rule updated.',
            'data' => (new RuleResource($rule))->resolve(),
        ]);
    }

    public function destroy(Rule $rule): JsonResponse
    {
        $rule->delete();

        return response()->json([
            'message' => 'Rule deleted.',
            'meta' => [
                'deleted' => true,
                'rule_id' => $rule->id,
            ],
        ]);
    }

    public function restore(int $ruleId): JsonResponse
    {
        $rule = Rule::withTrashed()->where('id', $ruleId)->firstOrFail();

        if (! $rule->trashed()) {
            return response()->json([
                'message' => 'Rule is already active.',
                'data' => (new RuleResource($rule))->resolve(),
            ]);
        }

        $rule->restore();

        return response()->json([
            'message' => 'Rule restored.',
            'data' => (new RuleResource($rule))->resolve(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePayload(Request $request, ?Rule $rule = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'code' => [
                'required',
                'string',
                'max:191',
                'regex:/^[a-z0-9_.-]+$/',
                ValidationRule::unique('rules', 'code')->ignore($rule?->id),
            ],
            'description' => ['nullable', 'string'],
            'entity_type' => ['required', 'string', 'max:64'],
            'trigger_type' => ['required', 'string', 'max:64'],
            'event_type' => ['nullable', 'string', 'max:128'],
            'conditions_json' => ['required', 'array', app(ValidateRuleConditions::class)],
            'is_active' => ['nullable', 'boolean'],
            'priority' => ['nullable', 'integer', 'min:0', 'max:999999'],
            'cooldown_seconds' => ['nullable', 'integer', 'min:0', 'max:31536000'],
            'outcome_type' => ['nullable', 'string', 'max:64'],
            'outcome_payload_json' => ['nullable', 'array'],
        ]);
    }

    /**
     * @param array<string, mixed> $validated
     * @return array<string, mixed>
     */
    private function payloadToAttributes(array $validated): array
    {
        return [
            'name' => trim((string) $validated['name']),
            'code' => trim((string) $validated['code']),
            'description' => isset($validated['description']) ? trim((string) $validated['description']) : null,
            'entity_type' => trim((string) $validated['entity_type']),
            'trigger_type' => trim((string) $validated['trigger_type']),
            'event_type' => isset($validated['event_type']) && trim((string) $validated['event_type']) !== ''
                ? trim((string) $validated['event_type'])
                : null,
            'conditions_json' => $validated['conditions_json'],
            'is_active' => (bool) ($validated['is_active'] ?? true),
            'priority' => (int) ($validated['priority'] ?? 100),
            'cooldown_seconds' => (int) ($validated['cooldown_seconds'] ?? 0),
            'outcome_type' => isset($validated['outcome_type']) && trim((string) $validated['outcome_type']) !== ''
                ? trim((string) $validated['outcome_type'])
                : null,
            'outcome_payload_json' => $validated['outcome_payload_json'] ?? null,
        ];
    }
}
