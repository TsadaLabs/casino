<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Rule */
class RuleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'description' => $this->description,
            'entity_type' => $this->entity_type,
            'trigger_type' => $this->trigger_type,
            'event_type' => $this->event_type,
            'conditions_json' => $this->conditions_json,
            'is_active' => $this->is_active,
            'priority' => $this->priority,
            'cooldown_seconds' => $this->cooldown_seconds,
            'outcome_type' => $this->outcome_type,
            'outcome_payload_json' => $this->outcome_payload_json,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
