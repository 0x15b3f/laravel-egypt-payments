<?php

namespace EgyptPayments\Support;

use EgyptPayments\Exceptions\PaymentException;

/**
 * Egyptian gateways disagree on how money travels: Paymob and Stripe want
 * minor units (piasters), Kashier and Geidea want a decimal string.
 * Everything inside the package is an integer number of piasters.
 */
final class Amount
{
    public static function toMinor(float|int|string $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    public static function toMajor(int $minor): float
    {
        return round($minor / 100, 2);
    }

    public static function format(int $minor): string
    {
        return number_format($minor / 100, 2, '.', '');
    }

    public static function assertPositive(int $minor): int
    {
        if ($minor <= 0) {
            throw new PaymentException('Amount must be a positive number of piasters, got '.$minor.'.');
        }

        return $minor;
    }
}
