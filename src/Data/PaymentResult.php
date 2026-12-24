<?php

namespace EgyptPayments\Data;

use EgyptPayments\Enums\PaymentStatus;

final class PaymentResult
{
    /**
     * @param  array<string, mixed>  $raw
     * @param  array<string, mixed>  $extra
     */
    public function __construct(
        public readonly string $gateway,
        public readonly PaymentStatus $status,
        public readonly string $orderReference,
        public readonly ?string $reference = null,
        public readonly ?string $transactionId = null,
        public readonly ?string $redirectUrl = null,
        public readonly int $amountMinor = 0,
        public readonly string $currency = 'EGP',
        public readonly ?string $message = null,
        public readonly array $raw = [],
        public readonly array $extra = [],
    ) {
    }

    public function isSuccessful(): bool
    {
        return $this->status->isSuccessful();
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'gateway' => $this->gateway,
            'status' => $this->status->value,
            'order_reference' => $this->orderReference,
            'reference' => $this->reference,
            'transaction_id' => $this->transactionId,
            'redirect_url' => $this->redirectUrl,
            'amount_minor' => $this->amountMinor,
            'currency' => $this->currency,
            'message' => $this->message,
            'extra' => $this->extra,
        ];
    }
}
