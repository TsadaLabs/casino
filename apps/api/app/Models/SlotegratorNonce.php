<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SlotegratorNonce extends Model
{
    protected $connection = 'slotegrator';

    protected $table = 'slotegrator_nonces';

    protected $fillable = [
        'merchant_id',
        'nonce',
        'action',
        'received_at',
    ];

    protected function casts(): array
    {
        return [
            'received_at' => 'datetime',
        ];
    }
}
