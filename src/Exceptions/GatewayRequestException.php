<?php

namespace EgyptPayments\Exceptions;

use Throwable;

class GatewayRequestException extends PaymentException
{
    /** @param  array<string, mixed>  $response */
    public function __construct(
        string $message,
        public readonly ?int $status = null,
        public readonly array $response = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
