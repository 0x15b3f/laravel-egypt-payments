<?php

namespace EgyptPayments\Gateways;

use EgyptPayments\Contracts\Gateway;
use EgyptPayments\Data\PaymentRequest;
use EgyptPayments\Data\PaymentResult;
use EgyptPayments\Data\RefundRequest;
use EgyptPayments\Data\RefundResult;
use EgyptPayments\Data\VoidRequest;
use EgyptPayments\Data\VoidResult;
use EgyptPayments\Exceptions\GatewayRequestException;
use EgyptPayments\Exceptions\PaymentException;
use EgyptPayments\Exceptions\UnsupportedOperationException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

abstract class AbstractGateway implements Gateway
{
    /** @param  array<string, mixed>  $config */
    public function __construct(
        protected readonly array $config,
        protected readonly Factory $http,
    ) {
    }

    public function createPaymentRequest(PaymentRequest $request): PaymentResult
    {
        throw UnsupportedOperationException::forGateway($this->name(), 'payment requests');
    }

    public function refund(RefundRequest $request): RefundResult
    {
        throw UnsupportedOperationException::forGateway($this->name(), 'refunds');
    }

    public function fetch(string $reference): PaymentResult
    {
        throw UnsupportedOperationException::forGateway($this->name(), 'payment lookups');
    }

    public function void(VoidRequest $request): VoidResult
    {
        throw UnsupportedOperationException::forGateway($this->name(), 'voids');
    }

    /** Dot-notation read from this gateway's config block. */
    protected function config(string $key, mixed $default = null): mixed
    {
        return data_get($this->config, $key, $default);
    }

    protected function requireConfig(string $key): string
    {
        $value = $this->config($key);

        if ($value === null || $value === '') {
            throw new PaymentException(sprintf('Missing %s.%s in config/egypt-payments.php (or the matching .env key).', $this->name(), $key));
        }

        return (string) $value;
    }

    protected function client(): PendingRequest
    {
        return $this->http
            ->timeout((int) ($this->config('http_timeout') ?? 30))
            ->connectTimeout((int) ($this->config('http_connect_timeout') ?? 10))
            ->acceptJson();
    }

    protected function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new PaymentException($message);
        }
    }

    protected function ensureSuccessful(Response $response, string $context): Response
    {
        if ($response->successful()) {
            return $response;
        }

        throw new GatewayRequestException(
            sprintf('%s request failed with HTTP %d: %s', $context, $response->status(), mb_substr($response->body(), 0, 300)),
            $response->status(),
            (array) ($response->json() ?? []),
        );
    }

    /** @return array<string, mixed> */
    protected function json(Response $response): array
    {
        $payload = $response->json();

        return is_array($payload) ? $payload : [];
    }

    protected function bool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}
