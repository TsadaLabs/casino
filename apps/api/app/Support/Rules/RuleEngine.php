<?php

namespace App\Support\Rules;

use App\Models\Event;
use App\Models\Rule;
use App\Models\RuleExecution;
use App\Support\Tags\RuleTagOutcomeProcessor;
use Illuminate\Support\Facades\Log;
use Throwable;

class RuleEngine
{
    public function __construct(
        private readonly RuleConditionEvaluator $conditionEvaluator,
        private readonly RuleTagOutcomeProcessor $ruleTagOutcomeProcessor,
    ) {
    }

    /**
     * @return array{processed: int, matched_count: int, failed_count: int, execution_ids: array<int, int>}
     */
    public function processEvent(Event $event): array
    {
        if (! (bool) config('rules.enabled', true)) {
            return [
                'processed' => 0,
                'matched_count' => 0,
                'failed_count' => 0,
                'execution_ids' => [],
            ];
        }

        $rules = Rule::query()
            ->where('is_active', true)
            ->where('trigger_type', RuleTypes::TRIGGER_EVENT)
            ->where(function ($query) use ($event): void {
                $query->where('event_type', $event->event_type)
                    ->orWhereNull('event_type');
            })
            ->orderBy('priority')
            ->orderBy('id')
            ->get();

        $processed = 0;
        $matchedCount = 0;
        $failedCount = 0;
        $executionIds = [];

        foreach ($rules as $rule) {
            if (! $rule->isEventTriggered($event)) {
                continue;
            }

            $processed++;

            $userId = $event->user_id !== null ? (int) $event->user_id : null;
            $dedupeKey = $this->dedupeKey($rule, $event, $userId);

            if ($rule->isInCooldown($userId)) {
                if ((bool) config('rules.debug_log_skipped', false)) {
                    $execution = $this->saveExecution(
                        dedupeKey: $dedupeKey,
                        payload: [
                            'rule_id' => $rule->id,
                            'user_id' => $userId,
                            'event_id' => $event->id,
                            'status' => RuleTypes::STATUS_SKIPPED,
                            'context_json' => ['reason' => 'cooldown'],
                            'matched_at' => null,
                            'error_message' => null,
                        ],
                    );

                    $executionIds[] = $execution->id;
                }

                continue;
            }

            $existing = RuleExecution::query()
                ->where('dedupe_key', $dedupeKey)
                ->where('status', RuleTypes::STATUS_MATCHED)
                ->first();

            if ($existing !== null) {
                $executionIds[] = $existing->id;
                continue;
            }

            try {
                $evaluation = $this->conditionEvaluator->evaluate($rule->conditions_json ?? [], $event);

                if (($evaluation['matched'] ?? false) === true) {
                    $baseContext = $evaluation['context'] ?? [];

                    $execution = $this->saveExecution(
                        dedupeKey: $dedupeKey,
                        payload: [
                            'rule_id' => $rule->id,
                            'user_id' => $userId,
                            'event_id' => $event->id,
                            'status' => RuleTypes::STATUS_MATCHED,
                            'context_json' => $baseContext,
                            'matched_at' => now(),
                            'error_message' => null,
                        ],
                    );

                    try {
                        $tagOutcomeSummary = $this->ruleTagOutcomeProcessor->processMatchedExecution($execution);
                        $execution->forceFill([
                            'context_json' => array_merge($baseContext, [
                                'tag_outcomes' => $tagOutcomeSummary,
                            ]),
                        ])->save();
                    } catch (Throwable $exception) {
                        Log::warning('rules.tag_outcomes_pipeline_failed', [
                            'rule_id' => $rule->id,
                            'rule_execution_id' => $execution->id,
                            'event_id' => $event->id,
                            'error' => $exception->getMessage(),
                        ]);
                    }

                    $matchedCount++;
                    $executionIds[] = $execution->id;

                    continue;
                }

                if ((bool) config('rules.debug_log_skipped', false)) {
                    $execution = $this->saveExecution(
                        dedupeKey: $dedupeKey,
                        payload: [
                            'rule_id' => $rule->id,
                            'user_id' => $userId,
                            'event_id' => $event->id,
                            'status' => RuleTypes::STATUS_SKIPPED,
                            'context_json' => $evaluation['context'] ?? ['reason' => 'condition_not_matched'],
                            'matched_at' => null,
                            'error_message' => null,
                        ],
                    );

                    $executionIds[] = $execution->id;
                }
            } catch (Throwable $exception) {
                $execution = $this->saveExecution(
                    dedupeKey: $dedupeKey,
                    payload: [
                        'rule_id' => $rule->id,
                        'user_id' => $userId,
                        'event_id' => $event->id,
                        'status' => RuleTypes::STATUS_FAILED,
                        'context_json' => ['rule_code' => $rule->code],
                        'matched_at' => null,
                        'error_message' => $exception->getMessage(),
                    ],
                );

                $failedCount++;
                $executionIds[] = $execution->id;
            }
        }

        return [
            'processed' => $processed,
            'matched_count' => $matchedCount,
            'failed_count' => $failedCount,
            'execution_ids' => $executionIds,
        ];
    }

    private function dedupeKey(Rule $rule, Event $event, ?int $userId): string
    {
        return implode(':', [
            'rule',
            $rule->id,
            'user',
            $userId ?? 'null',
            'event',
            $event->id,
        ]);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function saveExecution(string $dedupeKey, array $payload): RuleExecution
    {
        return RuleExecution::query()->updateOrCreate(
            ['dedupe_key' => $dedupeKey],
            $payload + ['dedupe_key' => $dedupeKey],
        );
    }
}
