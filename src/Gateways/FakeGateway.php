<?php

namespace EgyptPayments\Gateways;

use EgyptPayments\Data\Capabilities;
use EgyptPayments\Data\PaymentRequest;
use EgyptPayments\Data\PaymentResult;
use EgyptPayments\Data\RefundRequest;
use EgyptPayments\Data\RefundResult;
use EgyptPayments\Data\WebhookEvent;
use EgyptPayments\Enums\PaymentMethod;
use EgyptPayments\Enums\PaymentStatus;
use EgyptPayments\Exceptions\InvalidSignatureException;
use EgyptPayments\Support\Signatures;

/**
 * A gateway that never leaves the process. Use it in tests and local development
 * so an app can build the whole checkout flow without gateway credentials.
 */
final class FakeGateway extends AbstractGateway
{
    public function name(): string
    {
        return 'fake';
    }

    public function createPayment(PaymentRequest $request): PaymentResult
    {
        return new PaymentResult(
            gateway: $this->name(),
            status: PaymentStatus::Pending,
            orderReference: $request->orderReference,
            reference: 'fake_'.$request->orderReference,
            redirectUrl: 'https://fake.test/checkout/'.urlencode($request->orderReference),
            amountMinor: $request->amountMinor,
            currency: $request->currency('EGP'),
            message: 'Fake payment created',
            raw: ['order' => $request->orderReference],
        );
    }

    public function createPaymentRequest(PaymentRequest $request): PaymentResult
    {
        return $this->createPayment($request);
    }

    public function refund(RefundRequest $request): RefundResult
    {
        return new RefundResult(
            gateway: $this->name(),
            status: $request->isPartial() ? PaymentStatus::PartiallyRefunded : PaymentStatus::Refunded,
            refundId: 'fake_refund_'.$request->transactionId,
            amountMinor: $request->amountMinor,
            message: 'Fake refund',
        );
    }

    public function fetch(string $reference): PaymentResult
    {
        return new PaymentResult(
            gateway: $this->name(),
            status: PaymentStatus::Paid,
            orderReference: $reference,
            reference: $reference,
            transactionId: 'fake_txn_'.$reference,
            amountMinor: 0,
            currency: 'EGP',
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $headers
     * @param  array<string, string>  $query
     */
    public function parseWebhook(array $payload, array $headers = [], array $query = [], ?string $rawBody = null): WebhookEvent
    {
        $expected = Signatures::hmacSha256Hex($rawBody ?? (string) json_encode($payload), (string) $this->config('secret', 'fake-secret'));
        $given = $headers['x-fake-signature'] ?? null;

        if (! Signatures::equals($expected, $given)) {
            throw InvalidSignatureException::forGateway($this->name());
        }

        return new WebhookEvent(
            gateway: $this->name(),
            status: PaymentStatus::from((string) ($payload['status'] ?? 'paid')),
            orderReference: (string) ($payload['order_reference'] ?? ''),
            transactionId: isset($payload['transaction_id']) ? (string) $payload['transaction_id'] : null,
            amountMinor: (int) ($payload['amount_minor'] ?? 0),
            currency: (string) ($payload['currency'] ?? 'EGP'),
            event: 'payment',
            verified: true,
            raw: $payload,
        );
    }

    public function capabilities(): Capabilities
    {
        return new Capabilities(
            hostedCheckout: true,
            paymentRequest: true,
            refund: true,
            partialRefund: true,
            void: false,
            status: true,
            methods: [PaymentMethod::Card, PaymentMethod::Wallet, PaymentMethod::Instapay],
            notes: ['Test double: no network calls, no real money.'],
        );
    }
}
