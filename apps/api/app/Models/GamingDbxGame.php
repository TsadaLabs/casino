<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GamingDbxGame extends Model
{
    protected $table = 'gamingdbx_games';

    protected $fillable = [
        'uuid',
        'studio_uuid',
        'game_id',
        'last_seen_run_id',
        'is_game_managed',
        'name',
        'slug',
        'public_slug',
        'description',
        'game_type',
        'image_url',
        'vertical_image_url',
        'vertical_image_variants',
        'is_active',
        'source_updated_at',
        'synced_at',
        'tombstoned_at',
        'source_payload_hash',
    ];

    protected function casts(): array
    {
        return [
            'vertical_image_variants' => 'array',
            'is_active' => 'boolean',
            'is_game_managed' => 'boolean',
            'source_updated_at' => 'datetime',
            'synced_at' => 'datetime',
            'tombstoned_at' => 'datetime',
        ];
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    public function lastSeenRun(): BelongsTo
    {
        return $this->belongsTo(CatalogSyncRun::class, 'last_seen_run_id');
    }
}
