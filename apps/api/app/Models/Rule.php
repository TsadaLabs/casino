<?php

namespace App\Models;

use App\Support\Rules\RuleTypes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Rule extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'name',
        'code',
        'description',
        'entity_type',
        'trigger_type',
        'event_type',
        'conditions_json',
        'is_active',
        'priority',
        'cooldown_seconds',
        'outcome_type',
        'outcome_payload_json',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'bool',
            'priority' => 'int',
            'cooldown_seconds' => 'int',
            'conditions_json' => 'array',
            'outcome_payload_json' => 'array',
        ];
    }

    public function executions(): HasMany
    {
        return $this->hasMany(RuleExecution::class);
    }

    public function tagOutcomes(): HasMany
    {
        return $this->hasMany(RuleTagOutcome::class);
    }

    public function isEventTriggered(Event $event): bool
    {
        if ($this->trigger_type !== RuleTypes::TRIGGER_EVENT || ! $this->is_active) {
            return false;
        }

        if ($this->event_type === null || trim($this->event_type) === '') {
            return true;
        }

        return $this->event_type === $event->event_type;
    }

    public function isInCooldown(?int $userId): bool
    {
        if ($this->cooldown_seconds <= 0) {
            return false;
        }

        $lastMatch = $this->executions()
            ->where('status', RuleTypes::STATUS_MATCHED)
            ->when($userId !== null, fn ($query) => $query->where('user_id', $userId))
            ->orderByDesc('matched_at')
            ->first();

        if ($lastMatch === null || $lastMatch->matched_at === null) {
            return false;
        }

        return $lastMatch->matched_at->greaterThan(now()->subSeconds($this->cooldown_seconds));
    }
}
