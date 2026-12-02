<?php

namespace App\Services;

/** Normalizes Israeli mobile numbers to E.164 (+9725XXXXXXXX). */
class PhoneNumber
{
    public static function normalize(string $input): ?string
    {
        $digits = preg_replace('/\D+/', '', $input);

        if (str_starts_with($digits, '972')) {
            $digits = substr($digits, 3);
        }
        $digits = ltrim($digits, '0');

        // Israeli mobile numbers: 5X followed by 7 digits.
        if (! preg_match('/^5\d{8}$/', $digits)) {
            return null;
        }

        return '+972'.$digits;
    }
}
