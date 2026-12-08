<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class StrongPassword implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $checks = [
            '/\A.{8,}\z/su' => 'Password must contain at least 8 characters.',
            '/[A-Z]/' => 'Password must contain at least one uppercase letter.',
            '/[a-z]/' => 'Password must contain at least one lowercase letter.',
            '/[0-9]/' => 'Password must contain at least one number.',
            '/[\p{P}\p{S}]/u' => 'Password must contain at least one special character.',
        ];

        foreach ($checks as $pattern => $message) {
            if (! preg_match($pattern, $value)) {
                $fail($message);
            }
        }

        if (strlen($value) > 72 || str_contains($value, "\0")) {
            $fail('Password must be at most 72 bytes and must not contain a null character.');
        }
    }
}
