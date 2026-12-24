<?php

namespace EgyptPayments\Data;

use EgyptPayments\Enums\PaymentMethod;

final class Capabilities
{
    /**
     * @param  array<int, PaymentMethod>  $methods
     * @param  array<int, string>  $notes
     */
    public function __construct(
        public readonly bool $hostedCheckout = false,
        public readonly bool $paymentRequest = false,
        public readonly bool $refund = false,
        public readonly bool $partialRefund = false,
        public readonly bool $void = false,
        public readonly bool $status = false,
        public readonly array $methods = [],
        public readonly array $notes = [],
    ) {
    }

    public function supports(PaymentMethod $method): bool
    {
        return in_array($method, $this->methods, true);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'hosted_checkout' => $this->hostedCheckout,
            'payment_request' => $this->paymentRequest,
            'refund' => $this->refund,
            'partial_refund' => $this->partialRefund,
            'void' => $this->void,
            'status' => $this->status,
            'methods' => array_map(fn (PaymentMethod $m) => $m->value, $this->methods),
            'notes' => $this->notes,
        ];
    }
}
