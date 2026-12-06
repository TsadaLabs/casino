<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Bet extends Model
{
    use HasFactory;

    public const PROVIDER_SLOTEGRATOR = 'slotegrator';

    public const STATUS_OPEN = 'open';

    public const STATUS_PENDING_RESOLUTION = 'pending_resolution';

    public const STATUS_CLOSED = 'closed';

    public const STATUS_INCONSISTENT = 'inconsistent';

    protected $fillable = [
        'provider_id',
        'player_id',
        'currency_id',
        'game_id',
        'session_id',
        'status',
        'is_closed',
        'close_reason',
        'bet_minor',
        'payout_minor',
        'has_final_flag',
        'started_at',
        'last_transaction_at',
        'closed_at',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'provider_id' => 'int',
            'player_id' => 'int',
            'currency_id' => 'int',
            'game_id' => 'int',
            'session_id' => 'int',
            'is_closed' => 'bool',
            'bet_minor' => 'int',
            'payout_minor' => 'int',
            'has_final_flag' => 'bool',
            'started_at' => 'datetime',
            'last_transaction_at' => 'datetime',
            'closed_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    public function player(): BelongsTo
    {
        return $this->belongsTo(User::class, 'player_id');
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class, 'provider_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_id');
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class, 'game_id');
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(Session::class, 'session_id');
    }

    public function slotegratorTransactions(): HasMany
    {
        return $this->hasMany(SlotegratorTransaction::class, 'bet_id');
    }

    public function rankXpEntry(): HasOne
    {
        return $this->hasOne(RankXpEntry::class);
    }
}
