<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Language extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'name',
        'native_name',
        'locale',
        'is_default',
        'is_enabled',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'bool',
            'is_enabled' => 'bool',
            'sort_order' => 'int',
        ];
    }
}
