<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FrontendSession extends Model
{
    use HasFactory;

    protected $table = 'frontend_sessions';

    protected $fillable = [
        'session_id',
        'visitor_id',
        'user_id',
        'started_at',
        'last_activity_at',
        'entry_url',
        'entry_path',
        'entry_referrer',
        'entry_user_agent',
        'entry_accept_language',
        'entry_ip',
        'entry_country',
        'entry_cf_ray',
        'utm_source',
        'utm_medium',
        'utm_campaign',
        'utm_content',
        'utm_term',
        'gclid',
        'fbclid',
        'ttclid',
        'msclkid',
        'affiliate_code',
        'promo_code',
        'is_first_session_for_visitor',
    ];

    protected function casts(): array
    {
        return [
            'visitor_id' => 'int',
            'user_id' => 'int',
            'started_at' => 'datetime',
            'last_activity_at' => 'datetime',
            'is_first_session_for_visitor' => 'bool',
        ];
    }

    public function visitor(): BelongsTo
    {
        return $this->belongsTo(Visitor::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}