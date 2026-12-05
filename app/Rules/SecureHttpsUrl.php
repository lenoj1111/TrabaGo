<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validates that a submitted URL uses secure HTTPS and does not contain unsafe schemes/scripts.
 */
class SecureHttpsUrl implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || trim((string) $value) === '') {
            return;
        }

        $url = trim((string) $value);

        if (preg_match('/^\s*(javascript|data|vbscript):/i', $url)) {
            $fail("The {$attribute} contains an unsafe link scheme.");
            return;
        }

        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            $fail("The {$attribute} must be a valid URL.");
            return;
        }

        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = $parts['host'] ?? '';

        if ($scheme !== 'https' || $host === '') {
            $fail("The {$attribute} must be a secure HTTPS link (https://...).");
        }
    }
}
