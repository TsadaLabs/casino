<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserRankProgress extends Model
{
    protected $table = 'user_rank_progress';

    protected $fillable = [
        'user_id',
        'rank_id',
        'lifetime_xp',
        'rank_assigned_at',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'int',
            'rank_id' => 'int',
            'lifetime_xp' => 'int',
            'rank_assigned_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function rank(): BelongsTo
    {
        return $this->belongsTo(CasinoRank::class, 'rank_id');
    }
}
