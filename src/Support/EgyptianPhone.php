<?php

namespace EgyptPayments\Support;

final class EgyptianPhone
{
    /**
     * Normalises Egyptian mobile numbers to +201xxxxxxxxx.
     * Accepts 01012345678, 1012345678, 201012345678, +201012345678, 00201012345678.
     */
    public static function normalize(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '0020')) {
            $digits = substr($digits, 4);
        } elseif (str_starts_with($digits, '20') && strlen($digits) === 12) {
            $digits = substr($digits, 2);
        }

        $digits = ltrim($digits, '0');

        return '+20'.$digits;
    }

    public static function isValid(?string $phone): bool
    {
        $normalized = self::normalize($phone);

        return $normalized !== null && preg_match('/^\+201[0125]\d{8}$/', $normalized) === 1;
    }
}
