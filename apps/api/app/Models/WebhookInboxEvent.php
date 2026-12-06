<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WebhookInboxEvent extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_PROCESSED = 'processed';

    public const STATUS_UNMATCHED = 'unmatched';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'provider',
        'deduplication_key',
        'external_event_id',
        'event_type',
        'external_wallet_id',
        'provider_transaction_id',
        'status',
        'receipt_count',
        'processing_attempts',
        'payload',
        'result',
        'last_error',
        'source_ip',
        'user_agent',
        'first_received_at',
        'last_received_at',
        'processing_started_at',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'receipt_count' => 'int',
            'processing_attempts' => 'int',
            'payload' => 'array',
            'result' => 'array',
            'first_received_at' => 'datetime',
            'last_received_at' => 'datetime',
            'processing_started_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }

    public static function statuses(): array
    {
        return [
            self::STATUS_PENDING,
            self::STATUS_PROCESSING,
            self::STATUS_PROCESSED,
            self::STATUS_UNMATCHED,
            self::STATUS_FAILED,
        ];
    }
}
