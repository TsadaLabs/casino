<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\RuleTagOutcome */
class RuleTagOutcomeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'rule_id' => $this->rule_id,
            'tag_id' => $this->tag_id,
            'operation' => $this->operation,
            'is_active' => $this->is_active,
            'rule' => $this->whenLoaded('rule', fn (): array => [
                'id' => $this->rule->id,
                'code' => $this->rule->code,
                'name' => $this->rule->name,
            ]),
            'tag' => $this->whenLoaded('tag', fn (): array => [
                'id' => $this->tag->id,
                'code' => $this->tag->code,
                'name' => $this->tag->name,
                'is_active' => $this->tag->is_active,
            ]),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
