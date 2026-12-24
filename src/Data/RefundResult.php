<?php

namespace EgyptPayments\Data;

use EgyptPayments\Enums\PaymentStatus;

final class RefundResult
{
    /** @param  array<string, mixed>  $raw */
    public function __construct(
        public readonly string $gateway,
        public readonly PaymentStatus $status,
        public readonly ?string $refundId = null,
        public readonly ?int $amountMinor = null,
        public readonly ?string $message = null,
        public readonly array $raw = [],
    ) {
    }

    public function isSuccessful(): bool
    {
        return in_array($this->status, [PaymentStatus::Refunded, PaymentStatus::PartiallyRefunded, PaymentStatus::Pending], true);
    }
}
