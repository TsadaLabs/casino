<?php

namespace App\Support\Tags;

use App\Models\UserTag;
use App\Support\Rules\RuleTypes;
use Illuminate\Database\QueryException;

class UserTagService
{
    /**
     * @param array{source_type?: string, source_id?: int|null, rule_execution_id?: int|null} $context
     * @return array{applied: bool, reason: string, user_tag: UserTag|null}
     */
    public function assignTag(int $userId, int $tagId, array $context = []): array
    {
        $existing = UserTag::query()
            ->where('user_id', $userId)
            ->where('tag_id', $tagId)
            ->whereNull('removed_at')
            ->first();

        if ($existing !== null) {
            return [
                'applied' => false,
                'reason' => 'already_assigned',
                'user_tag' => $existing,
            ];
        }

        try {
            $userTag = UserTag::query()->create([
                'user_id' => $userId,
                'tag_id' => $tagId,
                'source_type' => $context['source_type'] ?? RuleTypes::TAG_SOURCE_SYSTEM,
                'source_id' => $context['source_id'] ?? null,
                'rule_execution_id' => $context['rule_execution_id'] ?? null,
                'assigned_at' => now(),
            ]);
        } catch (QueryException $exception) {
            // Parallel handlers may race on partial unique index; converge to no-op.
            if ($exception->getCode() === '23505') {
                $converged = UserTag::query()
                    ->where('user_id', $userId)
                    ->where('tag_id', $tagId)
                    ->whereNull('removed_at')
                    ->first();

                return [
                    'applied' => false,
                    'reason' => 'already_assigned',
                    'user_tag' => $converged,
                ];
            }

            throw $exception;
        }

        return [
            'applied' => true,
            'reason' => 'assigned',
            'user_tag' => $userTag,
        ];
    }

    /**
     * @param array{source_type?: string, source_id?: int|null, rule_execution_id?: int|null} $context
     * @return array{applied: bool, reason: string, user_tag: UserTag|null}
     */
    public function removeTag(int $userId, int $tagId, array $context = []): array
    {
        $active = UserTag::query()
            ->where('user_id', $userId)
            ->where('tag_id', $tagId)
            ->whereNull('removed_at')
            ->first();

        if ($active === null) {
            return [
                'applied' => false,
                'reason' => 'not_assigned',
                'user_tag' => null,
            ];
        }

        $active->forceFill([
            'removed_at' => now(),
            'removed_source_type' => $context['source_type'] ?? RuleTypes::TAG_SOURCE_SYSTEM,
            'removed_source_id' => $context['source_id'] ?? null,
            'removed_rule_execution_id' => $context['rule_execution_id'] ?? null,
        ])->save();

        return [
            'applied' => true,
            'reason' => 'removed',
            'user_tag' => $active,
        ];
    }
}
