<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BannerPlacement extends Model
{
    /** @use HasFactory<\Database\Factories\BannerPlacementFactory> */
    use HasFactory;

    protected $fillable = [
        'key',
        'label',
        'is_active',
        'include_in_bootstrap',
        'max_items',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'bool',
            'include_in_bootstrap' => 'bool',
            'max_items' => 'int',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(BannerPlacementItem::class, 'placement_id');
    }

    public function banners(): BelongsToMany
    {
        return $this->belongsToMany(Banner::class, 'banner_placement_items', 'placement_id', 'banner_id')
            ->using(BannerPlacementItem::class)
            ->withPivot([
                'id',
                'sort_order',
                'is_active',
                'starts_at',
                'ends_at',
            ])
            ->withTimestamps();
    }
}
