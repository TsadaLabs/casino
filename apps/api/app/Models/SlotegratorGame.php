<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SlotegratorGame extends Model
{
    protected $connection = 'slotegrator';

    protected $table = 'slotegrator_games';

    protected $fillable = [
        'game_id',
        'uuid',
        'name',
        'image',
        'type',
        'provider',
        'technology',
        'has_lobby',
        'is_mobile',
        'has_freespins',
        'has_tables',
        'freespin_valid_until_full_day',
        'label',
        'parameters',
        'is_active',
        'source_payload_hash',
        'synced_at',
    ];

    protected $casts = [
        'has_lobby' => 'boolean',
        'is_mobile' => 'boolean',
        'has_freespins' => 'boolean',
        'has_tables' => 'boolean',
        'freespin_valid_until_full_day' => 'boolean',
        'parameters' => 'array',
        'is_active' => 'boolean',
        'synced_at' => 'datetime',
    ];

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }
}
