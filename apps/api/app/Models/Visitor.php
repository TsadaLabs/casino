<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Visitor extends Model
{
    use HasFactory;

    protected $fillable = [
        'visitor_id',
        'first_seen_at',
        'last_seen_at',
        'first_user_agent',
        'first_ip',
        'first_country',
    ];

    protected function casts(): array
    {
        return [
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    public function frontendSessions(): HasMany
    {
        return $this->hasMany(FrontendSession::class);
    }
}