<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\SlotegratorSyncRun */
class SlotegratorSyncRunResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $totalItems = (int) $this->total_items;
        $processedItems = (int) $this->processed_items;

        return [
            'id' => $this->id,
            'status' => $this->status,
            'mode' => $this->mode,
            'resource' => $this->getAttribute('resource'),
            'per_page' => (int) $this->per_page,
            'current_page' => (int) $this->current_page,
            'processed_items' => $processedItems,
            'total_items' => $totalItems,
            'failed_items' => (int) $this->failed_items,
            'progress_percent' => $totalItems > 0
                ? min(100, (int) floor(($processedItems / $totalItems) * 100))
                : 0,
            'started_at' => $this->started_at,
            'finished_at' => $this->finished_at,
            'cancelled_at' => $this->cancelled_at,
            'heartbeat_at' => $this->heartbeat_at,
            'last_error' => $this->last_error,
            'meta' => $this->meta,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
