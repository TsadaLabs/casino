<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Game extends Model
{
    use HasFactory;

    protected $connection = 'pgsql';

    protected $fillable = [
        'provider_id',
        'publisher_id',
        'name',
        'slug',
        'description',
        'game_type',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::deleting(function (Game $game): void {
            $game->images()->delete();
        });
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(Publisher::class);
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class);
    }

    public function currencies(): BelongsToMany
    {
        return $this->belongsToMany(Currency::class, 'game_currency');
    }

    public function slotegratorGames(): HasMany
    {
        return $this->hasMany(SlotegratorGame::class);
    }

    public function images(): MorphMany
    {
        return $this->morphMany(Image::class, 'imageable')
            ->orderByDesc('is_primary')
            ->orderBy('id');
    }

    public function primaryImage(): ?Image
    {
        $images = $this->relationLoaded('images')
            ? $this->images
            : $this->images()->with('variants')->get();

        return $images->firstWhere('is_primary', true);
    }

    public function primaryImageUrl(): ?string
    {
        return $this->primaryImage()?->preferredVariant()?->url;
    }

    public function gamingDbxGames(): HasMany
    {
        return $this->hasMany(GamingDbxGame::class);
    }
}
