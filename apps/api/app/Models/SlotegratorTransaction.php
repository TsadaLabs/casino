<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SlotegratorTransaction extends Model
{
    protected $connection = 'slotegrator';

    protected $table = 'slotegrator_transactions';

    public const ACTION_BALANCE = 'balance';

    public const ACTION_BET = 'bet';

    public const ACTION_WIN = 'win';

    public const ACTION_REFUND = 'refund';

    public const ACTION_ROLLBACK = 'rollback';

    public const STATUS_RECEIVED = 'received';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_PROCESSED = 'processed';

    public const STATUS_PENDING_RESOLUTION = 'pending_resolution';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'bet_id',
        'action',
        'provider_transaction_id',
        'bet_transaction_id',
        'player_id',
        'currency_code',
        'game_uuid',
        'session_id',
        'round_id',
        'transaction_type',
        'raw_amount',
        'amount_minor',
        'ledger_entry_id',
        'integrator_transaction_id',
        'status',
        'error_code',
        'error_description',
        'request_payload',
        'response_payload',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'bet_id' => 'int',
            'amount_minor' => 'int',
            'ledger_entry_id' => 'int',
            'request_payload' => 'array',
            'response_payload' => 'array',
            'processed_at' => 'datetime',
        ];
    }

    public function rollbackItems(): HasMany
    {
        return $this->hasMany(SlotegratorRollbackItem::class, 'slotegrator_webhook_transaction_id');
    }

    public function bet(): BelongsTo
    {
        return $this->belongsTo(Bet::class, 'bet_id');
    }
}
