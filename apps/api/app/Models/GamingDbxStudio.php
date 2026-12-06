<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GamingDbxStudio extends Model
{
    protected $table = 'gamingdbx_studios';

    protected $fillable = [
        'uuid',
        'publisher_id',
        'last_seen_run_id',
        'name',
        'slug',
        'about',
        'website_url',
        'logo_url',
        'logo_background_color',
        'social_links',
        'is_active',
        'source_updated_at',
        'synced_at',
        'tombstoned_at',
        'source_payload_hash',
    ];

    protected function casts(): array
    {
        return [
            'social_links' => 'array',
            'is_active' => 'boolean',
            'source_updated_at' => 'datetime',
            'synced_at' => 'datetime',
            'tombstoned_at' => 'datetime',
        ];
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(Publisher::class);
    }

    public function lastSeenRun(): BelongsTo
    {
        return $this->belongsTo(CatalogSyncRun::class, 'last_seen_run_id');
    }
}
