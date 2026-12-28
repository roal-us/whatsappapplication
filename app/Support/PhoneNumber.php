<?php

namespace App\Support;

class PhoneNumber
{
    /**
     * Normalize to international digits (no "+"), the form WaAPI expects before "@c.us".
     * Returns null when the input cannot be a valid E.164 number.
     */
    public static function normalize(?string $input, string $defaultCountryCode): ?string
    {
        $input = trim((string) $input);

        // Letters mean it is not a phone number; this also catches Excel's "9.23E+11".
        if ($input === '' || ! preg_match('/^[+]?[\d\s().\-\/]+$/', $input)) {
            return null;
        }

        $isInternational = str_starts_with($input, '+');
        $digits = preg_replace('/\D/', '', $input);

        if (! $isInternational && str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
            $isInternational = true;
        }

        if (! $isInternational && $defaultCountryCode !== '') {
            if (str_starts_with($digits, '0')) {
                $digits = $defaultCountryCode.ltrim($digits, '0');
            } elseif (strlen($digits) <= 10 || ! str_starts_with($digits, $defaultCountryCode)) {
                $digits = strlen($digits) <= 10 ? $defaultCountryCode.$digits : $digits;
            }
        }

        return preg_match('/^[1-9]\d{9,14}$/', $digits) ? $digits : null;
    }

    public static function mask(?string $phone): string
    {
        $phone = (string) $phone;

        return strlen($phone) < 8 ? str_repeat('•', strlen($phone)) : substr($phone, 0, 4).str_repeat('•', strlen($phone) - 7).substr($phone, -3);
    }
}
