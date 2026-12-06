<?php

namespace App\Support\Rules;

use App\Models\Event;
use Illuminate\Support\Arr;
use RuntimeException;

class RuleConditionEvaluator
{
    /**
     * @param array<string, mixed> $conditions
     * @return array{matched: bool, context: array<string, mixed>}
     */
    public function evaluate(array $conditions, Event $event): array
    {
        $matched = $this->evaluateNode($conditions, $event);

        return [
            'matched' => $matched,
            'context' => [
                'event_id' => $event->id,
                'event_type' => $event->event_type,
                'user_id' => $event->user_id,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $node
     */
    private function evaluateNode(array $node, Event $event): bool
    {
        $enabled = (bool) ($node['enabled'] ?? true);
        if (! $enabled) {
            return true;
        }

        $type = (string) ($node['type'] ?? '');
        $params = is_array($node['params'] ?? null)
            ? $node['params']
            : $node;

        $result = match ($type) {
            'group' => $this->evaluateGroup($params, $event),
            'event_field' => $this->evaluateEventField($params, $event),
            'aggregate_count' => $this->evaluateAggregateCount($params, $event),
            'aggregate_sum' => $this->evaluateAggregateSum($params, $event),
            'unique_user_event', 'unique_event' => $this->evaluateUniqueEvent($params, $event),
            'inactivity' => $this->evaluateInactivity($params, $event),
            default => throw new RuntimeException('Unsupported condition type: '.$type),
        };

        $negate = (bool) ($node['negate'] ?? false);

        return $negate ? ! $result : $result;
    }

    /**
     * @param array<string, mixed> $node
     */
    private function evaluateGroup(array $params, Event $event): bool
    {
        $operator = strtoupper((string) ($params['operator'] ?? 'AND'));
        $conditions = $params['conditions'] ?? null;

        if (! is_array($conditions) || $conditions === []) {
            throw new RuntimeException('Group condition must contain conditions array.');
        }

        $enabledConditions = array_values(array_filter($conditions, function ($condition): bool {
            return is_array($condition) && (bool) ($condition['enabled'] ?? true);
        }));

        if ($enabledConditions === []) {
            return false;
        }

        $results = array_map(function ($condition) use ($event): bool {
            if (! is_array($condition)) {
                throw new RuntimeException('Every group condition must be an object.');
            }

            return $this->evaluateNode($condition, $event);
        }, $enabledConditions);

        if ($operator === 'OR') {
            return in_array(true, $results, true);
        }

        return ! in_array(false, $results, true);
    }

    /**
     * @param array<string, mixed> $node
     */
    private function evaluateEventField(array $params, Event $event): bool
    {
        $field = (string) ($params['field'] ?? 'event_type');
        $operator = (string) ($params['operator'] ?? 'equals');
        $expected = $params['value'] ?? null;

        $actual = $this->extractEventValue($event, $field);

        return $this->compare($actual, $operator, $expected);
    }

    /**
     * @param array<string, mixed> $node
     */
    private function evaluateAggregateCount(array $params, Event $event): bool
    {
        if ($event->user_id === null) {
            return false;
        }

        $query = Event::query()->where('user_id', $event->user_id);
        $eventType = $params['event_type'] ?? null;

        if (is_string($eventType) && trim($eventType) !== '') {
            $query->where('event_type', $eventType);
        }

        $query->where('timestamp', '>=', now()->subSeconds($this->periodSeconds($params)));

        $count = $query->count();

        return $this->compare($count, (string) ($params['operator'] ?? '>='), (int) ($params['value'] ?? 1));
    }

    /**
     * @param array<string, mixed> $node
     */
    private function evaluateAggregateSum(array $params, Event $event): bool
    {
        if ($event->user_id === null) {
            return false;
        }

        $query = Event::query()->where('user_id', $event->user_id);
        $eventType = $params['event_type'] ?? null;

        if (is_string($eventType) && trim($eventType) !== '') {
            $query->where('event_type', $eventType);
        }

        $query->where('timestamp', '>=', now()->subSeconds($this->periodSeconds($params)));

        $path = (string) ($params['value_path'] ?? 'amount_minor');

        $sum = $query->get()->sum(function (Event $item) use ($path): float {
            $value = Arr::get($item->event_details ?? [], $path);

            return is_numeric($value) ? (float) $value : 0.0;
        });

        return $this->compare($sum, (string) ($params['operator'] ?? '>='), (float) ($params['value'] ?? 0));
    }

    /**
     * @param array<string, mixed> $node
     */
    private function evaluateUniqueEvent(array $params, Event $event): bool
    {
        if ($event->user_id === null) {
            return false;
        }

        $eventType = (string) ($params['event_type'] ?? $event->event_type);
        $maxOccurrences = (int) ($params['max_occurrences'] ?? 1);

        $count = Event::query()
            ->where('user_id', $event->user_id)
            ->where('event_type', $eventType)
            ->where('timestamp', '>=', now()->subSeconds($this->periodSeconds($params)))
            ->count();

        return $count <= $maxOccurrences;
    }

    /**
     * @param array<string, mixed> $node
     */
    private function evaluateInactivity(array $params, Event $event): bool
    {
        if ($event->user_id === null) {
            return false;
        }

        $query = Event::query()
            ->where('user_id', $event->user_id)
            ->where('timestamp', '>=', now()->subSeconds($this->periodSeconds($params)));

        $eventType = $params['event_type'] ?? null;
        if (is_string($eventType) && trim($eventType) !== '') {
            $query->where('event_type', $eventType);
        }

        return ! $query->exists();
    }

    /**
     * @param array<string, mixed> $node
     */
    private function periodSeconds(array $params): int
    {
        $period = $params['period'] ?? null;
        if (! is_array($period)) {
            if (isset($params['period_seconds']) && is_numeric($params['period_seconds'])) {
                return max(1, (int) $params['period_seconds']);
            }

            if (isset($params['period_hours']) && is_numeric($params['period_hours'])) {
                return max(1, (int) $params['period_hours'] * 3600);
            }

            if (isset($params['period_days']) && is_numeric($params['period_days'])) {
                return max(1, (int) $params['period_days'] * 86400);
            }

            return 86400;
        }

        $value = isset($period['value']) && is_numeric($period['value'])
            ? max(1, (int) $period['value'])
            : 1;

        $unit = (string) ($period['unit'] ?? 'days');

        return match ($unit) {
            'seconds' => $value,
            'hours' => $value * 3600,
            'days' => $value * 86400,
            default => 86400,
        };
    }

    private function extractEventValue(Event $event, string $field): mixed
    {
        if (str_starts_with($field, 'event_details.')) {
            return Arr::get($event->event_details ?? [], substr($field, strlen('event_details.')));
        }

        return match ($field) {
            'event_type' => $event->event_type,
            'user_id' => $event->user_id,
            'source' => $event->source,
            'error_code' => $event->error_code,
            'provider_name' => $event->provider_name,
            default => null,
        };
    }

    private function compare(mixed $actual, string $operator, mixed $expected): bool
    {
        return match (strtolower($operator)) {
            'equals', 'eq', '==' => $actual == $expected,
            'not_equals', 'neq', '!=' => $actual != $expected,
            'gt', '>' => (float) $actual > (float) $expected,
            'gte', '>=' => (float) $actual >= (float) $expected,
            'lt', '<' => (float) $actual < (float) $expected,
            'lte', '<=' => (float) $actual <= (float) $expected,
            'contains' => is_string($actual) && is_string($expected) && str_contains($actual, $expected),
            'in' => is_array($expected) && in_array($actual, $expected, true),
            default => throw new RuntimeException('Unsupported operator: '.$operator),
        };
    }
}
