<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Event extends Model
{
    use HasFactory;

    protected $fillable = [
        'event_id',
        'event_type',
        'user_id',
        'timestamp',
        'event_details',
        'incident_id',
        'error_code',
        'provider_name',
        'source',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'int',
            'timestamp' => 'datetime',
            'event_details' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $event): void {
            if (! is_string($event->event_id) || trim($event->event_id) === '') {
                $event->event_id = (string) Str::uuid();
            }

            if ($event->timestamp === null) {
                $event->timestamp = now();
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
