<?php

namespace App\Support\Rules;

use Illuminate\Support\Arr;

class ConditionValidator
{
    /**
     * @param array<string, mixed> $conditions
     */
    public function validate(array $conditions): void
    {
        $this->validateNode($conditions, 'conditions_json');
    }

    /**
     * @param array<string, mixed> $node
     */
    private function validateNode(array $node, string $path): void
    {
        $this->requireString($node, 'id', $path);
        $type = $this->requireString($node, 'type', $path);
        $this->requireBoolean($node, 'enabled', $path);
        $this->requireBoolean($node, 'negate', $path);

        if (! in_array($type, ConditionSchema::SUPPORTED_TYPES, true)) {
            throw new ConditionValidationException($path.'.type must be one of: '.implode(', ', ConditionSchema::SUPPORTED_TYPES));
        }

        $params = $this->requireArray($node, 'params', $path);

        match ($type) {
            ConditionSchema::TYPE_GROUP => $this->validateGroup($params, $path.'.params'),
            ConditionSchema::TYPE_EVENT_FIELD => $this->validateEventField($params, $path.'.params'),
            ConditionSchema::TYPE_AGGREGATE_COUNT => $this->validateAggregateCount($params, $path.'.params'),
            ConditionSchema::TYPE_AGGREGATE_SUM => $this->validateAggregateSum($params, $path.'.params'),
            ConditionSchema::TYPE_UNIQUE_USER_EVENT => $this->validateUniqueEvent($params, $path.'.params'),
            ConditionSchema::TYPE_INACTIVITY => $this->validateInactivity($params, $path.'.params'),
            default => null,
        };
    }

    /**
     * @param array<string, mixed> $params
     */
    private function validateGroup(array $params, string $path): void
    {
        $operator = strtoupper($this->requireString($params, 'operator', $path));
        if (! in_array($operator, ConditionSchema::GROUP_OPERATORS, true)) {
            throw new ConditionValidationException($path.'.operator must be AND or OR');
        }

        $conditions = $params['conditions'] ?? null;
        if (! is_array($conditions) || $conditions === []) {
            throw new ConditionValidationException($path.'.conditions must be a non-empty array');
        }

        foreach ($conditions as $index => $condition) {
            if (! is_array($condition)) {
                throw new ConditionValidationException($path.'.conditions['.$index.'] must be an object');
            }

            $this->validateNode($condition, $path.'.conditions['.$index.']');
        }
    }

    /**
     * @param array<string, mixed> $params
     */
    private function validateEventField(array $params, string $path): void
    {
        $this->requireString($params, 'field', $path);
        $operator = strtolower($this->requireString($params, 'operator', $path));
        if (! in_array($operator, ConditionSchema::EVENT_FIELD_OPERATORS, true)) {
            throw new ConditionValidationException($path.'.operator is not supported for event_field');
        }

        if (! Arr::exists($params, 'value')) {
            throw new ConditionValidationException($path.'.value is required');
        }
    }

    /**
     * @param array<string, mixed> $params
     */
    private function validateAggregateCount(array $params, string $path): void
    {
        $this->validateNullableString($params, 'event_type', $path);
        $this->validateComparisonOperator($params, $path);
        $this->requireNumeric($params, 'value', $path);
        $this->validatePeriod($params, $path);
    }

    /**
     * @param array<string, mixed> $params
     */
    private function validateAggregateSum(array $params, string $path): void
    {
        $this->validateNullableString($params, 'event_type', $path);
        $this->requireString($params, 'value_path', $path);
        $this->validateComparisonOperator($params, $path);
        $this->requireNumeric($params, 'value', $path);
        $this->validatePeriod($params, $path);
    }

    /**
     * @param array<string, mixed> $params
     */
    private function validateUniqueEvent(array $params, string $path): void
    {
        $this->requireString($params, 'event_type', $path);
        $this->requireInteger($params, 'max_occurrences', $path);
        $this->validatePeriod($params, $path);
    }

    /**
     * @param array<string, mixed> $params
     */
    private function validateInactivity(array $params, string $path): void
    {
        $this->validateNullableString($params, 'event_type', $path);
        $this->validatePeriod($params, $path);
    }

    /**
     * @param array<string, mixed> $params
     */
    private function validatePeriod(array $params, string $path): void
    {
        $period = $params['period'] ?? null;
        if (! is_array($period)) {
            throw new ConditionValidationException($path.'.period must be an object');
        }

        $value = $period['value'] ?? null;
        if (! is_numeric($value) || (int) $value < 1) {
            throw new ConditionValidationException($path.'.period.value must be integer >= 1');
        }

        $unit = $period['unit'] ?? null;
        if (! is_string($unit) || ! in_array($unit, ConditionSchema::PERIOD_UNITS, true)) {
            throw new ConditionValidationException($path.'.period.unit must be one of: '.implode(', ', ConditionSchema::PERIOD_UNITS));
        }
    }

    /**
     * @param array<string, mixed> $params
     */
    private function validateComparisonOperator(array $params, string $path): void
    {
        $operator = $params['operator'] ?? null;
        if (! is_string($operator) || ! in_array($operator, ConditionSchema::COMPARISON_OPERATORS, true)) {
            throw new ConditionValidationException($path.'.operator must be one of: '.implode(', ', ConditionSchema::COMPARISON_OPERATORS));
        }
    }

    /**
     * @param array<string, mixed> $node
     */
    private function requireArray(array $node, string $key, string $path): array
    {
        $value = $node[$key] ?? null;
        if (! is_array($value)) {
            throw new ConditionValidationException($path.'.'.$key.' must be an object');
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $node
     */
    private function requireString(array $node, string $key, string $path): string
    {
        $value = $node[$key] ?? null;
        if (! is_string($value) || trim($value) === '') {
            throw new ConditionValidationException($path.'.'.$key.' must be a non-empty string');
        }

        return trim($value);
    }

    /**
     * @param array<string, mixed> $node
     */
    private function requireBoolean(array $node, string $key, string $path): bool
    {
        $value = $node[$key] ?? null;
        if (! is_bool($value)) {
            throw new ConditionValidationException($path.'.'.$key.' must be a boolean');
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $node
     */
    private function requireNumeric(array $node, string $key, string $path): float
    {
        $value = $node[$key] ?? null;
        if (! is_numeric($value)) {
            throw new ConditionValidationException($path.'.'.$key.' must be numeric');
        }

        return (float) $value;
    }

    /**
     * @param array<string, mixed> $node
     */
    private function requireInteger(array $node, string $key, string $path): int
    {
        $value = $node[$key] ?? null;
        if (! is_int($value) && ! (is_numeric($value) && (string) (int) $value === (string) $value)) {
            throw new ConditionValidationException($path.'.'.$key.' must be an integer');
        }

        return (int) $value;
    }

    /**
     * @param array<string, mixed> $node
     */
    private function validateNullableString(array $node, string $key, string $path): void
    {
        if (! array_key_exists($key, $node) || $node[$key] === null) {
            return;
        }

        if (! is_string($node[$key])) {
            throw new ConditionValidationException($path.'.'.$key.' must be string or null');
        }
    }
}
