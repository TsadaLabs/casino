<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FooterSection extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'title' => 'array',
            'sort_order' => 'int',
            'is_active' => 'bool',
        ];
    }

    public function links(): HasMany
    {
        return $this->hasMany(FooterLink::class)
            ->orderBy('sort_order')
            ->orderBy('id');
    }
}
