<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\CatalogSyncRun */
class CatalogSyncRunResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $totalItems = (int) $this->total_items;
        $processedItems = (int) $this->processed_items;

        return [
            'id' => $this->id,
            'provider_id' => $this->provider_id,
            'status' => $this->status,
            'mode' => $this->mode,
            'per_page' => (int) $this->per_page,
            'processed_items' => $processedItems,
            'total_items' => $totalItems,
            'failed_items' => (int) $this->failed_items,
            'progress_percent' => $totalItems > 0
                ? min(100, (int) floor(($processedItems / $totalItems) * 100))
                : ($this->status === 'completed' ? 100 : 0),
            'has_snapshot_cursor' => is_string($this->snapshot_cursor) && $this->snapshot_cursor !== '',
            'has_committed_cursor' => is_string($this->committed_cursor) && $this->committed_cursor !== '',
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
