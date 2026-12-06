<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Event */
class EventResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'event_id' => $this->event_id,
            'event_type' => $this->event_type,
            'user_id' => $this->user_id,
            'user_email' => $this->user?->email,
            'timestamp' => $this->timestamp?->toISOString(),
            'event_details' => $this->event_details,
            'incident_id' => $this->incident_id,
            'error_code' => $this->error_code,
            'provider_name' => $this->provider_name,
            'source' => $this->source,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
