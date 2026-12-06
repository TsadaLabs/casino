<?php

namespace App\Support\Tags;

use App\Models\Bonus;
use App\Models\Rule;
use App\Models\RuleExecution;
use App\Models\User;
use App\Services\UserBonusService;
use App\Support\Rules\RuleTypes;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class RuleTagOutcomeProcessor
{
    public function __construct(
        private readonly UserTagService $userTagService,
        private readonly UserBonusService $userBonusService,
    ) {
    }

    /**
     * @return array{processed: int, applied_count: int, noop_count: int, failed_count: int, operations: array<int, array<string, mixed>>}
     */
    public function processMatchedExecution(RuleExecution $execution): array
    {
        $execution->loadMissing([
            'rule.tagOutcomes.tag',
        ]);

        $rule = $execution->rule;
        if ($rule === null) {
            return [
                'processed' => 0,
                'applied_count' => 0,
                'noop_count' => 0,
                'failed_count' => 0,
                'operations' => [],
            ];
        }

        $outcomes = $rule->tagOutcomes
            ->where('is_active', true)
            ->values();

        $processed = 0;
        $appliedCount = 0;
        $noopCount = 0;
        $failedCount = 0;
        $operations = [];

        $directOutcome = $this->processDirectOutcome($execution, $rule);
        if ($directOutcome !== null) {
            $processed += $directOutcome['processed'];
            $appliedCount += $directOutcome['applied_count'];
            $noopCount += $directOutcome['noop_count'];
            $failedCount += $directOutcome['failed_count'];
            $operations = [...$operations, ...$directOutcome['operations']];
        }

        foreach ($outcomes as $outcome) {
            $processed++;

            $operation = [
                'rule_tag_outcome_id' => $outcome->id,
                'tag_id' => $outcome->tag_id,
                'operation' => $outcome->operation,
            ];

            try {
                if ($execution->user_id === null) {
                    $noopCount++;
                    $operations[] = $operation + [
                        'status' => 'noop',
                        'reason' => 'event_has_no_user',
                    ];

                    continue;
                }

                $tag = $outcome->tag;
                if ($tag === null || ! $tag->is_active) {
                    throw new RuntimeException('Tag not found or inactive.');
                }

                $context = [
                    'source_type' => RuleTypes::TAG_SOURCE_RULE,
                    'source_id' => $rule->id,
                    'rule_execution_id' => $execution->id,
                ];

                if ($outcome->operation === RuleTypes::TAG_OPERATION_ASSIGN) {
                    $result = $this->userTagService->assignTag((int) $execution->user_id, (int) $tag->id, $context);
                } elseif ($outcome->operation === RuleTypes::TAG_OPERATION_REMOVE) {
                    $result = $this->userTagService->removeTag((int) $execution->user_id, (int) $tag->id, $context);
                } else {
                    throw new RuntimeException('Unsupported tag operation: '.$outcome->operation);
                }

                if (($result['applied'] ?? false) === true) {
                    $appliedCount++;
                } else {
                    $noopCount++;
                }

                $operations[] = $operation + [
                    'status' => ($result['applied'] ?? false) ? 'applied' : 'noop',
                    'reason' => $result['reason'] ?? null,
                    'user_tag_id' => $result['user_tag']?->id,
                ];
            } catch (Throwable $exception) {
                $failedCount++;
                $incidentId = uniqid('rule_tag_', true);
                $errorCode = 'rule.tag_outcome.processing_failed';

                $context = [
                    'incident_id' => $incidentId,
                    'error_code' => $errorCode,
                    'provider_name' => 'internal_rule_engine',
                    'rule_id' => $rule->id,
                    'rule_execution_id' => $execution->id,
                    'rule_tag_outcome_id' => $outcome->id,
                    'tag_id' => $outcome->tag_id,
                    'operation' => $outcome->operation,
                    'user_id' => $execution->user_id,
                ];

                Log::warning('rules.tag_outcome_failed', $context + [
                    'error' => $exception->getMessage(),
                ]);

                if (app()->bound('sentry')) {
                    $sentry = app('sentry');

                    if (method_exists($sentry, 'withScope') && method_exists($sentry, 'captureException')) {
                        $sentry->withScope(function ($scope) use ($context, $errorCode): void {
                            $scope->setTag('domain', 'rules_tags');
                            $scope->setTag('error_code', $errorCode);
                            $scope->setTag('rule_id', (string) $context['rule_id']);
                            $scope->setTag('rule_execution_id', (string) $context['rule_execution_id']);
                            $scope->setTag('tag_id', (string) $context['tag_id']);
                            $scope->setTag('operation', (string) $context['operation']);
                            $scope->setContext('rules_tag_outcome', $context);
                        });

                        $sentry->captureException($exception);
                    }
                }

                $operations[] = $operation + [
                    'status' => 'failed',
                    'reason' => $exception->getMessage(),
                    'incident_id' => $incidentId,
                    'error_code' => $errorCode,
                ];
            }
        }

        return [
            'processed' => $processed,
            'applied_count' => $appliedCount,
            'noop_count' => $noopCount,
            'failed_count' => $failedCount,
            'operations' => $operations,
        ];
    }

    /**
     * @return array{processed: int, applied_count: int, noop_count: int, failed_count: int, operations: array<int, array<string, mixed>>}|null
     */
    private function processDirectOutcome(RuleExecution $execution, Rule $rule): ?array
    {
        if ($rule->outcome_type !== RuleTypes::OUTCOME_CREATE_BONUS_CANDIDATE) {
            return null;
        }

        $operation = [
            'operation' => $rule->outcome_type,
        ];

        if ($execution->user_id === null) {
            return [
                'processed' => 1,
                'applied_count' => 0,
                'noop_count' => 1,
                'failed_count' => 0,
                'operations' => [
                    $operation + [
                        'status' => 'noop',
                        'reason' => 'event_has_no_user',
                    ],
                ],
            ];
        }

        try {
            $bonusId = (int) data_get($rule->outcome_payload_json, 'bonus_id', 0);
            if ($bonusId < 1) {
                throw new RuntimeException('Bonus outcome requires outcome_payload_json.bonus_id.');
            }

            $bonus = Bonus::query()->find($bonusId);
            if ($bonus === null) {
                throw new RuntimeException('Bonus not found.');
            }

            $user = User::query()->find((int) $execution->user_id);
            if ($user === null) {
                throw new RuntimeException('User not found.');
            }

            $userBonus = $this->userBonusService->issueBonusToUser($bonus, $user, [
                'source_type' => RuleTypes::TAG_SOURCE_RULE,
                'source_id' => $rule->id,
                'meta' => [
                    'rule_id' => $rule->id,
                    'rule_execution_id' => $execution->id,
                    'event_id' => $execution->event_id,
                ],
            ]);

            return [
                'processed' => 1,
                'applied_count' => 1,
                'noop_count' => 0,
                'failed_count' => 0,
                'operations' => [
                    $operation + [
                        'status' => 'applied',
                        'bonus_id' => $bonus->id,
                        'user_bonus_id' => $userBonus->id,
                    ],
                ],
            ];
        } catch (Throwable $exception) {
            $incidentId = uniqid('rule_bonus_', true);
            $errorCode = 'rule.bonus_outcome.processing_failed';

            Log::warning('rules.bonus_outcome_failed', [
                'incident_id' => $incidentId,
                'error_code' => $errorCode,
                'provider_name' => 'internal_rule_engine',
                'rule_id' => $rule->id,
                'rule_execution_id' => $execution->id,
                'user_id' => $execution->user_id,
                'event_id' => $execution->event_id,
                'error' => $exception->getMessage(),
            ]);

            return [
                'processed' => 1,
                'applied_count' => 0,
                'noop_count' => 0,
                'failed_count' => 1,
                'operations' => [
                    $operation + [
                        'status' => 'failed',
                        'reason' => $exception->getMessage(),
                        'incident_id' => $incidentId,
                        'error_code' => $errorCode,
                    ],
                ],
            ];
        }
    }
}
