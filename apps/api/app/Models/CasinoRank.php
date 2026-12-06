<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CasinoRank extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'name',
        'threshold_xp',
        'sort_order',
        'is_active',
        'benefits',
        'avatar_path',
    ];

    protected function casts(): array
    {
        return [
            'threshold_xp' => 'int',
            'sort_order' => 'int',
            'is_active' => 'bool',
            'benefits' => 'array',
        ];
    }

    public function userProgress(): HasMany
    {
        return $this->hasMany(UserRankProgress::class, 'rank_id');
    }
}
