<?php

namespace EgyptPayments\Data;

use EgyptPayments\Enums\PaymentStatus;

final class WebhookEvent
{
    /** @param  array<string, mixed>  $raw */
    public function __construct(
        public readonly string $gateway,
        public readonly PaymentStatus $status,
        public readonly ?string $orderReference = null,
        public readonly ?string $transactionId = null,
        public readonly int $amountMinor = 0,
        public readonly string $currency = 'EGP',
        public readonly ?string $event = null,
        public readonly bool $verified = false,
        public readonly ?string $message = null,
        public readonly array $raw = [],
    ) {
    }

    public function isSuccessful(): bool
    {
        return $this->status->isSuccessful();
    }
}
