<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserTag extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'tag_id',
        'source_type',
        'source_id',
        'rule_execution_id',
        'assigned_at',
        'removed_at',
        'removed_source_type',
        'removed_source_id',
        'removed_rule_execution_id',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'int',
            'tag_id' => 'int',
            'source_id' => 'int',
            'rule_execution_id' => 'int',
            'removed_source_id' => 'int',
            'removed_rule_execution_id' => 'int',
            'assigned_at' => 'datetime',
            'removed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function tag(): BelongsTo
    {
        return $this->belongsTo(Tag::class);
    }

    public function assignedRuleExecution(): BelongsTo
    {
        return $this->belongsTo(RuleExecution::class, 'rule_execution_id');
    }

    public function removedRuleExecution(): BelongsTo
    {
        return $this->belongsTo(RuleExecution::class, 'removed_rule_execution_id');
    }
}
