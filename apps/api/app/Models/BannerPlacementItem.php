<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

class BannerPlacementItem extends Pivot
{
    protected $table = 'banner_placement_items';

    public $incrementing = true;

    protected $fillable = [
        'banner_id',
        'placement_id',
        'sort_order',
        'is_active',
        'starts_at',
        'ends_at',
    ];

    protected function casts(): array
    {
        return [
            'banner_id' => 'int',
            'placement_id' => 'int',
            'sort_order' => 'int',
            'is_active' => 'bool',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    public function banner(): BelongsTo
    {
        return $this->belongsTo(Banner::class);
    }

    public function placement(): BelongsTo
    {
        return $this->belongsTo(BannerPlacement::class, 'placement_id');
    }
}
