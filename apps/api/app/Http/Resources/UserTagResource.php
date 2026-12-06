<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\UserTag */
class UserTagResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'tag_id' => $this->tag_id,
            'source_type' => $this->source_type,
            'source_id' => $this->source_id,
            'rule_execution_id' => $this->rule_execution_id,
            'assigned_at' => $this->assigned_at?->toISOString(),
            'removed_at' => $this->removed_at?->toISOString(),
            'removed_source_type' => $this->removed_source_type,
            'removed_source_id' => $this->removed_source_id,
            'removed_rule_execution_id' => $this->removed_rule_execution_id,
            'user' => $this->whenLoaded('user', fn (): array => [
                'id' => $this->user->id,
                'email' => $this->user->email,
            ]),
            'tag' => $this->whenLoaded('tag', fn (): array => [
                'id' => $this->tag->id,
                'code' => $this->tag->code,
                'name' => $this->tag->name,
            ]),
            'assigned_rule_execution' => $this->whenLoaded('assignedRuleExecution', fn (): array => [
                'id' => $this->assignedRuleExecution->id,
                'rule_id' => $this->assignedRuleExecution->rule_id,
                'status' => $this->assignedRuleExecution->status,
                'matched_at' => $this->assignedRuleExecution->matched_at?->toISOString(),
            ]),
            'removed_rule_execution' => $this->whenLoaded('removedRuleExecution', fn (): ?array => $this->removedRuleExecution === null
                ? null
                : [
                    'id' => $this->removedRuleExecution->id,
                    'rule_id' => $this->removedRuleExecution->rule_id,
                    'status' => $this->removedRuleExecution->status,
                    'matched_at' => $this->removedRuleExecution->matched_at?->toISOString(),
                ]),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
