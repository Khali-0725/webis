<?php

namespace App\Rules;

use App\Services\ChatModerationService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Implements no profanity logic used by the Laravel application.
 */
class NoProfanity implements ValidationRule
{
    /**
     * Handles validate for no profanity. It uses validated input. Receives $attribute, $value,
     * $fail.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && app(ChatModerationService::class)->containsProfanity($value)) {
            $fail('This name contains language that is not allowed.');
        }
    }
}
