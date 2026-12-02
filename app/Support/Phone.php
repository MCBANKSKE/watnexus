<?php

namespace App\Support;

/**
 * Phone number helpers. WhatsApp expects international numbers made of
 * digits only (country code + national number, no "+" or leading zero).
 */
class Phone
{
    /**
     * Normalize a number to WhatsApp's digits-only international format.
     *
     * "+254 712-345-678" -> "254712345678"
     * "00254712345678"   -> "254712345678"
     * "0712345678" with default country code 254 -> "254712345678"
     */
    public static function normalize(?string $raw, ?string $defaultCountryCode = null): string
    {
        $raw = trim((string) $raw);
        $hasPlus = str_starts_with($raw, '+');
        $digits = preg_replace('/\D+/', '', $raw) ?? '';

        if ($hasPlus) {
            return $digits;
        }

        if (str_starts_with($digits, '00')) {
            return substr($digits, 2);
        }

        $cc = preg_replace('/\D+/', '', (string) $defaultCountryCode);

        if ($cc !== '') {
            // Local format with trunk prefix: 0712345678 -> 254712345678
            if (str_starts_with($digits, '0')) {
                return $cc.ltrim($digits, '0');
            }

            // Short local number without the 0: 712345678 -> 254712345678
            if (strlen($digits) <= 9 && ! str_starts_with($digits, $cc)) {
                return $cc.$digits;
            }
        }

        return $digits;
    }

    /**
     * Normalize a number typed for a specific country (picked in the UI).
     *
     * "+44 7911 123456" -> "447911123456" (explicit code always wins)
     * "07911 123456" with 44 -> "447911123456"
     * "447911123456" with 44 -> "447911123456" (already includes the code)
     */
    public static function withCountry(?string $raw, ?string $countryCode): string
    {
        $raw = trim((string) $raw);
        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        $cc = preg_replace('/\D+/', '', (string) $countryCode) ?? '';

        if ($cc === '' || str_starts_with($raw, '+') || str_starts_with($digits, '00')) {
            return static::normalize($raw);
        }

        // Already typed with this country's code (and long enough to be a full number).
        if (str_starts_with($digits, $cc) && strlen($digits) >= strlen($cc) + 7) {
            return $digits;
        }

        return $cc.ltrim($digits, '0');
    }

    /**
     * Whether the normalized number has a plausible E.164 length.
     */
    public static function isValid(?string $raw): bool
    {
        $digits = static::normalize($raw);

        return strlen($digits) >= 8 && strlen($digits) <= 15;
    }
}
