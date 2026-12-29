<?php

namespace EgyptPayments\Data;

final class VoidRequest
{
    /**
     * @param  string  $transactionId  The gateway transaction to cancel (Paymob's transaction id).
     * @param  string|null  $orderReference  Your order reference; Kashier addresses the order by it.
     */
    public function __construct(
        public readonly string $transactionId,
        public readonly ?string $orderReference = null,
    ) {
    }

    public static function for(string $transactionId, ?string $orderReference = null): self
    {
        return new self($transactionId, $orderReference);
    }
}
