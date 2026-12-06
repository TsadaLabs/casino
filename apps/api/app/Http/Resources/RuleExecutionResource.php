<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\RuleExecution */
class RuleExecutionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'rule_id' => $this->rule_id,
            'user_id' => $this->user_id,
            'event_id' => $this->event_id,
            'status' => $this->status,
            'matched_at' => $this->matched_at?->toISOString(),
            'context_json' => $this->context_json,
            'error_message' => $this->error_message,
            'dedupe_key' => $this->dedupe_key,
            'rule' => $this->whenLoaded('rule', fn (): array => [
                'id' => $this->rule->id,
                'name' => $this->rule->name,
                'code' => $this->rule->code,
            ]),
            'event' => $this->whenLoaded('event', fn (): array => [
                'id' => $this->event->id,
                'event_id' => $this->event->event_id,
                'event_type' => $this->event->event_type,
                'timestamp' => $this->event->timestamp?->toISOString(),
            ]),
            'user' => $this->whenLoaded('user', fn (): array => [
                'id' => $this->user->id,
                'email' => $this->user->email,
            ]),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
