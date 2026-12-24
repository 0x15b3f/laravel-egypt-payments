<?php

namespace EgyptPayments\Data;

final class RefundRequest
{
    public function __construct(
        public readonly string $transactionId,
        public readonly ?int $amountMinor = null,
        public readonly ?string $reason = null,
        public readonly ?string $orderReference = null,
    ) {
    }

    public static function full(string $transactionId, ?string $reason = null): self
    {
        return new self($transactionId, null, $reason);
    }

    public static function partial(string $transactionId, int $amountMinor, ?string $reason = null): self
    {
        return new self($transactionId, $amountMinor, $reason);
    }

    public function isPartial(): bool
    {
        return $this->amountMinor !== null;
    }
}
