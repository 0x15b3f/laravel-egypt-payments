<?php

namespace EgyptPayments\Exceptions;

class UnsupportedOperationException extends PaymentException
{
    public static function forGateway(string $gateway, string $operation): self
    {
        return new self("The {$gateway} driver does not support {$operation}.");
    }
}
