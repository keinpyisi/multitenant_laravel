<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * JapanesePhone
 *
 * Custom validation rule for Japanese phone numbers.
 * Supports mobile (070, 080, 090), landline (0X...), IP phones (050), and toll-free numbers (0120).
 *
 * This rule strips hyphens and whitespace before validation.
 */
class JapanesePhone implements ValidationRule
{
    /**
     * Run the validation rule.
     *
     * @param  string  $attribute  The name of the attribute under validation.
     * @param  mixed  $value  The value of the attribute under validation.
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     *                                                                        Closure to call on validation failure, with the error message.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // If empty and nullable, pass validation
        if (empty($value)) {
            return;
        }

        // Remove spaces and hyphens for validation
        $number = preg_replace('/[-\s]/', '', $value);

        // Japanese phone number patterns
        $patterns = [
            // Mobile (060,070, 080, 090)
            '/^(?:070|080|060|090)\d{8}$/',

            // Fixed Line (0XX-XXX-XXXX)
            '/^0\d{9}$/',

            // IP Phone (050)
            '/^050\d{8}$/',

            // Free Dial (0120)
            '/^0120\d{6}$/',
        ];

        // Check if number matches any valid pattern
        $isValid = false;
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $number)) {
                $isValid = true;
                break;
            }
        }

        if (! $isValid) {
            $fail('電話番号の形式が正しくありません。');
        }
    }
}
