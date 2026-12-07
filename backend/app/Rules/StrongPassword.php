<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Implements strong password logic used by the Laravel application.
 */
class StrongPassword implements ValidationRule
{
    /**
     * Handles validate for strong password. It uses validated input. Receives $attribute, $value,
     * $fail.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! preg_match('/\p{Lu}/u', $value)
            || ! preg_match('/[0-9]/', $value) || ! preg_match('/[\p{P}\p{S}]/u', $value)) {
            $fail('Include at least one uppercase letter, one number, and one special character.');
        }
    }
}
