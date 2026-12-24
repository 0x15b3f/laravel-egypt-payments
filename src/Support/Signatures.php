<?php

namespace EgyptPayments\Support;

final class Signatures
{
    public static function hmacSha256Hex(string $data, string $key): string
    {
        return hash_hmac('sha256', $data, $key);
    }

    public static function hmacSha256Base64(string $data, string $key): string
    {
        return base64_encode(hash_hmac('sha256', $data, $key, true));
    }

    public static function hmacSha512Hex(string $data, string $key): string
    {
        return hash_hmac('sha512', $data, $key);
    }

    public static function sha256Hex(string $data): string
    {
        return hash('sha256', $data);
    }

    public static function equals(?string $known, ?string $given): bool
    {
        if ($known === null || $given === null || $known === '' || $given === '') {
            return false;
        }

        return hash_equals(strtolower($known), strtolower($given));
    }

    /**
     * @param  array<int, string|null>  $candidates
     */
    public static function equalsAny(array $candidates, ?string $given): bool
    {
        foreach ($candidates as $candidate) {
            if (self::equals($candidate, $given)) {
                return true;
            }
        }

        return false;
    }
}
