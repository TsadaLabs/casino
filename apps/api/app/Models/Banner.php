<?php

namespace App\Models;

use App\Support\Banners\BannerAudience;
use App\Support\Banners\BannerStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Banner extends Model
{
    /** @use HasFactory<\Database\Factories\BannerFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $fillable = [
        'title',
        'subtitle',
        'cta_label',
        'image_url',
        'mobile_image_url',
        'link_type',
        'link_target',
        'bonus_id',
        'status',
        'starts_at',
        'ends_at',
        'audience',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'title' => 'array',
            'subtitle' => 'array',
            'cta_label' => 'array',
            'bonus_id' => 'int',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function bonus(): BelongsTo
    {
        return $this->belongsTo(Bonus::class);
    }

    public function placementItems(): HasMany
    {
        return $this->hasMany(BannerPlacementItem::class);
    }

    public function placements(): BelongsToMany
    {
        return $this->belongsToMany(BannerPlacement::class, 'banner_placement_items', 'banner_id', 'placement_id')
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

    public function scopeActiveForDisplay(Builder $query): Builder
    {
        return $query
            ->where('banners.status', BannerStatus::ACTIVE)
            ->where(function (Builder $query): void {
                $query->whereNull('banners.starts_at')
                    ->orWhere('banners.starts_at', '<=', now());
            })
            ->where(function (Builder $query): void {
                $query->whereNull('banners.ends_at')
                    ->orWhere('banners.ends_at', '>=', now());
            });
    }

    public function scopeForAudience(Builder $query, string $audience): Builder
    {
        $allowedAudiences = $audience === BannerAudience::AUTHENTICATED
            ? [BannerAudience::ALL, BannerAudience::AUTHENTICATED]
            : [BannerAudience::ALL, BannerAudience::GUESTS];

        return $query->whereIn('banners.audience', $allowedAudiences);
    }
}
