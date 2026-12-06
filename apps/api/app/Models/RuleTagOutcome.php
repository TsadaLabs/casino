<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RuleTagOutcome extends Model
{
    use HasFactory;

    protected $fillable = [
        'rule_id',
        'tag_id',
        'operation',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'rule_id' => 'int',
            'tag_id' => 'int',
            'is_active' => 'bool',
        ];
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(Rule::class);
    }

    public function tag(): BelongsTo
    {
        return $this->belongsTo(Tag::class);
    }
}
