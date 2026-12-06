<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RuleExecution extends Model
{
    use HasFactory;

    protected $fillable = [
        'rule_id',
        'user_id',
        'event_id',
        'status',
        'matched_at',
        'context_json',
        'error_message',
        'dedupe_key',
    ];

    protected function casts(): array
    {
        return [
            'rule_id' => 'int',
            'user_id' => 'int',
            'event_id' => 'int',
            'matched_at' => 'datetime',
            'context_json' => 'array',
        ];
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(Rule::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function assignedUserTags(): HasMany
    {
        return $this->hasMany(UserTag::class, 'rule_execution_id');
    }

    public function removedUserTags(): HasMany
    {
        return $this->hasMany(UserTag::class, 'removed_rule_execution_id');
    }
}
