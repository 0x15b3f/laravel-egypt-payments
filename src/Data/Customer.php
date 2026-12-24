<?php

namespace EgyptPayments\Data;

use EgyptPayments\Support\EgyptianPhone;

final class Customer
{
    public function __construct(
        public readonly string $name,
        public readonly ?string $email = null,
        public readonly ?string $phone = null,
        public readonly ?string $address = null,
        public readonly ?string $city = null,
        public readonly string $country = 'EG',
    ) {
    }

    public static function make(string $name, ?string $email = null, ?string $phone = null): self
    {
        return new self($name, $email, $phone);
    }

    public function firstName(): string
    {
        $parts = preg_split('/\s+/', trim($this->name)) ?: [];

        return $parts[0] ?? $this->name;
    }

    public function lastName(): string
    {
        $parts = preg_split('/\s+/', trim($this->name)) ?: [];

        return count($parts) > 1 ? implode(' ', array_slice($parts, 1)) : $this->firstName();
    }

    public function normalizedPhone(): ?string
    {
        return EgyptianPhone::normalize($this->phone);
    }
}
