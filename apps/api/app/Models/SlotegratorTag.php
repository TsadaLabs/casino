<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SlotegratorTag extends Model
{
    protected $connection = 'slotegrator';

    protected $table = 'slotegrator_tags';

    protected $fillable = [
        'code',
        'label',
        'category',
        'source_payload_hash',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'category' => 'array',
            'synced_at' => 'datetime',
        ];
    }
}
