<?php

namespace EgyptPayments\Exceptions;

class InvalidSignatureException extends PaymentException
{
    public static function forGateway(string $gateway): self
    {
        return new self("The {$gateway} webhook signature could not be verified.");
    }
}
