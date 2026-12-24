<?php

namespace EgyptPayments\Data;

use EgyptPayments\Enums\PaymentMethod;
use EgyptPayments\Support\Amount;

final class PaymentRequest
{
    /**
     * @param  array<string, mixed>  $metadata
     * @param  array<int, array{name: string, amount: int, quantity?: int}>  $items
     */
    public function __construct(
        public readonly int $amountMinor,
        public readonly string $orderReference,
        public readonly ?string $description = null,
        public readonly ?Customer $customer = null,
        public readonly PaymentMethod $method = PaymentMethod::Card,
        public readonly ?string $returnUrl = null,
        public readonly ?string $webhookUrl = null,
        public readonly ?string $locale = null,
        public readonly array $metadata = [],
        public readonly ?string $currency = null,
        public readonly array $items = [],
        public readonly ?string $expiresAt = null,
    ) {
        Amount::assertPositive($this->amountMinor);
    }

    /** @param  array<string, mixed>  $metadata */
    public static function for(
        float|int|string $amount,
        string $orderReference,
        ?string $description = null,
        ?Customer $customer = null,
        PaymentMethod $method = PaymentMethod::Card,
        ?string $returnUrl = null,
        ?string $webhookUrl = null,
        ?string $locale = null,
        array $metadata = [],
        ?string $currency = null,
    ): self {
        return new self(
            amountMinor: Amount::toMinor($amount),
            orderReference: $orderReference,
            description: $description,
            customer: $customer,
            method: $method,
            returnUrl: $returnUrl,
            webhookUrl: $webhookUrl,
            locale: $locale,
            metadata: $metadata,
            currency: $currency,
        );
    }

    public function currency(string $default = 'EGP'): string
    {
        return $this->currency ?: $default;
    }

    public function amount(): float
    {
        return Amount::toMajor($this->amountMinor);
    }
}
