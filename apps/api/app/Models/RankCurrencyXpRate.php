<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RankCurrencyXpRate extends Model
{
    protected $fillable = [
        'currency_id',
        'xp_per_major_unit',
    ];

    protected function casts(): array
    {
        return [
            'currency_id' => 'int',
            'xp_per_major_unit' => 'decimal:6',
        ];
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }
}
