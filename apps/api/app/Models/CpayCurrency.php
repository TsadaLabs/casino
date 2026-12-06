<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CpayCurrency extends Model
{
    use HasFactory;

    protected $fillable = [
        'cpay_currency_id',
        'name',
        'title',
        'node_type',
        'currency_type',
        'main_currency_id',
        'replenish_minimum_value',
        'decimals',
        'support_swap',
        'support_multisend',
        'support_recurring_payment',
        'is_in_checkout',
        'contract_address',
        'meta',
        'last_synced_at',
    ];

    protected function casts(): array
    {
        return [
            'replenish_minimum_value' => 'decimal:8',
            'decimals' => 'int',
            'support_swap' => 'bool',
            'support_multisend' => 'bool',
            'support_recurring_payment' => 'bool',
            'is_in_checkout' => 'bool',
            'contract_address' => 'array',
            'meta' => 'array',
            'last_synced_at' => 'datetime',
        ];
    }
}
