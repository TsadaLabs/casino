<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CatalogSyncRun extends Model
{
    public const STATUS_QUEUED = 'queued';

    public const STATUS_RUNNING = 'running';

    public const STATUS_CANCELLING = 'cancelling';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_FAILED = 'failed';

    public const STATUS_COMPLETED = 'completed';

    public const MODE_FULL = 'full';

    public const MODE_INCREMENTAL = 'incremental';

    protected $fillable = [
        'provider_id',
        'status',
        'mode',
        'per_page',
        'processed_items',
        'total_items',
        'failed_items',
        'snapshot_cursor',
        'committed_cursor',
        'started_at',
        'finished_at',
        'cancelled_at',
        'heartbeat_at',
        'last_error',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'heartbeat_at' => 'datetime',
        ];
    }

    public static function activeStatuses(): array
    {
        return [
            self::STATUS_QUEUED,
            self::STATUS_RUNNING,
            self::STATUS_CANCELLING,
        ];
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }
}
