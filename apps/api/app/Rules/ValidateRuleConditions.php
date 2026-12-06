<?php

namespace App\Rules;

use App\Support\Rules\ConditionValidationException;
use App\Support\Rules\ConditionValidator;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ValidateRuleConditions implements ValidationRule
{
    public function __construct(
        private readonly ConditionValidator $validator,
    ) {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_array($value)) {
            $fail($attribute.' must be an object.');
            return;
        }

        try {
            $this->validator->validate($value);
        } catch (ConditionValidationException $exception) {
            $fail($exception->getMessage());
        }
    }
}
