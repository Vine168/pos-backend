<?php

declare(strict_types=1);

namespace App\Services\Otp;

/**
 * Cambodian mobile numbers in E.164 (+855…). Accepts "012 345 678", "12345678",
 * "+855 12 345 678" or "85512345678"; anything else is not a phone number.
 */
final class PhoneNumber
{
    public static function normalize(?string $input): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $input) ?? '';

        if (str_starts_with($digits, '855')) {
            $digits = substr($digits, 3);
        }
        $digits = ltrim($digits, '0');

        // Cambodian mobile numbers: 8 or 9 digits after the country code, starting 1–9.
        if (preg_match('/^[1-9]\d{7,8}$/', $digits) !== 1) {
            return null;
        }

        return '+855'.$digits;
    }

    /** "+85512345678" → "+855 12 345 678" (for screens and messages). */
    public static function display(string $e164): string
    {
        $local = substr($e164, 4);

        return '+855 '.substr($local, 0, 2).' '.substr($local, 2, 3).' '.substr($local, 5);
    }
}
