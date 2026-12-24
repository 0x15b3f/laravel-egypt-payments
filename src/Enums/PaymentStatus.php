<?php

namespace EgyptPayments\Enums;

enum PaymentStatus: string
{
    case Pending = 'pending';
    case Authorized = 'authorized';
    case Paid = 'paid';
    case Failed = 'failed';
    case Canceled = 'canceled';
    case Refunded = 'refunded';
    case PartiallyRefunded = 'partially_refunded';
    case Expired = 'expired';
    case Unknown = 'unknown';

    public function isSuccessful(): bool
    {
        return $this === self::Paid || $this === self::Authorized;
    }

    public function isFinal(): bool
    {
        return in_array($this, [
            self::Paid, self::Failed, self::Canceled, self::Refunded, self::PartiallyRefunded, self::Expired,
        ], true);
    }
}
