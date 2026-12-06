<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RankXpEntry extends Model
{
    protected $fillable = [
        'user_id',
        'rank_id',
        'currency_id',
        'bet_id',
        'source_type',
        'source_id',
        'xp_delta',
        'awarded_wager_minor',
        'xp_per_major_unit',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'int',
            'rank_id' => 'int',
            'currency_id' => 'int',
            'bet_id' => 'int',
            'source_id' => 'int',
            'xp_delta' => 'int',
            'awarded_wager_minor' => 'int',
            'xp_per_major_unit' => 'decimal:6',
            'meta' => 'array',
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

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function bet(): BelongsTo
    {
        return $this->belongsTo(Bet::class);
    }
}
