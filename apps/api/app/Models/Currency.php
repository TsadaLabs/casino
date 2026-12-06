<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Currency extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'name',
        'symbol',
        'precision',
        'is_default',
        'is_enabled',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'bool',
            'is_enabled' => 'bool',
            'precision' => 'int',
            'sort_order' => 'int',
        ];
    }

    public function wallets(): HasMany
    {
        return $this->hasMany(Wallet::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function games(): BelongsToMany
    {
        return $this->belongsToMany(Game::class, 'game_currency');
    }

    public function providerCurrencyRoutes(): HasMany
    {
        return $this->hasMany(ProviderCurrencyRoute::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
