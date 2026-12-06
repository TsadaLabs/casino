<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SlotegratorRollbackItem extends Model
{
    protected $connection = 'slotegrator';

    protected $table = 'slotegrator_rollback_items';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_PROCESSED = 'processed';

    public const STATUS_PENDING_RESOLUTION = 'pending_resolution';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'slotegrator_webhook_transaction_id',
        'provider_transaction_id',
        'action',
        'transaction_type',
        'raw_amount',
        'amount_minor',
        'ledger_entry_id',
        'integrator_transaction_id',
        'status',
        'payload',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'int',
            'ledger_entry_id' => 'int',
            'payload' => 'array',
            'processed_at' => 'datetime',
        ];
    }

    public function parentTransaction(): BelongsTo
    {
        return $this->belongsTo(SlotegratorTransaction::class, 'slotegrator_webhook_transaction_id');
    }
}
