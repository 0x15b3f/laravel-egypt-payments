<?php

namespace EgyptPayments\Data;

use EgyptPayments\Enums\PaymentStatus;

final class VoidResult
{
    /** @param  array<string, mixed>  $raw */
    public function __construct(
        public readonly string $gateway,
        public readonly PaymentStatus $status,
        public readonly ?string $transactionId = null,
        public readonly ?string $message = null,
        public readonly array $raw = [],
    ) {
    }

    public function isSuccessful(): bool
    {
        return in_array($this->status, [PaymentStatus::Canceled, PaymentStatus::Pending], true);
    }
}
