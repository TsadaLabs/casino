<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SlotegratorSyncRun extends Model
{
    protected $connection = 'slotegrator';

    public const STATUS_QUEUED = 'queued';

    public const STATUS_RUNNING = 'running';

    public const STATUS_CANCELLING = 'cancelling';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_FAILED = 'failed';

    public const STATUS_COMPLETED = 'completed';

    public const RESOURCE_GAMES = 'games';

    public const RESOURCE_TAGS = 'tags';

    public const RESOURCE_CATALOG_LINK = 'catalog-link';

    public const RESOURCE_VALIDATION = 'validation';

    protected $fillable = [
        'status',
        'mode',
        'resource',
        'per_page',
        'current_page',
        'processed_items',
        'total_items',
        'failed_items',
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
            'resource' => 'string',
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

    public function isActive(): bool
    {
        return in_array($this->status, self::activeStatuses(), true);
    }
}
