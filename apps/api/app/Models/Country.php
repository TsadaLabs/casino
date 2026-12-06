<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Country extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'name',
        'phone_code',
        'is_restricted',
        'is_enabled',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_restricted' => 'bool',
            'is_enabled' => 'bool',
            'sort_order' => 'int',
        ];
    }
}
