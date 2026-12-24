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
use EgyptPayments\Exceptions\PaymentException;
use EgyptPayments\Support\Signatures;

/**
 * Stripe — Checkout Sessions + webhook signature verification.
 *
 * Docs: https://docs.stripe.com/api/checkout/sessions/create
 *       https://docs.stripe.com/webhooks/signature
 *
 * Stripe does not onboard businesses registered in Egypt: Egypt is not on the
 * supported-country list (https://stripe.com/global) and an account needs a legal
 * entity, tax ID and bank account in the country where it is opened
 * (https://support.stripe.com/questions/requirements-to-open-a-stripe-account-in-another-country).
 * This driver is for merchants whose entity is outside Egypt.
 */
final class StripeGateway extends AbstractGateway
{
    public function name(): string
    {
        return 'stripe';
    }

    public function createPayment(PaymentRequest $request): PaymentResult
    {
        $payload = array_filter([
            'mode' => 'payment',
            'success_url' => $this->appendStatus($request->returnUrl, 'success'),
            'cancel_url' => $this->appendStatus($request->returnUrl, 'canceled'),
            'client_reference_id' => $request->orderReference,
            'customer_email' => $request->customer?->email,
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => strtolower($request->currency((string) ($this->config('currency') ?? 'EGP'))),
                    'unit_amount' => $request->amountMinor,
                    'product_data' => ['name' => $request->description ?: $request->orderReference],
                ],
            ]],
            'metadata' => $request->metadata ?: null,
        ], fn ($value) => $value !== null && $value !== '');

        $response = $this->ensureSuccessful(
            $this->client()
                ->asForm()
                ->withToken($this->requireConfig('secret'))
                ->post($this->baseUrl().'/v1/checkout/sessions', $payload),
            'Stripe checkout session',
        );

        $data = $this->json($response);

        return new PaymentResult(
            gateway: $this->name(),
            status: PaymentStatus::Pending,
            orderReference: $request->orderReference,
            reference: isset($data['id']) ? (string) $data['id'] : null,
            redirectUrl: isset($data['url']) ? (string) $data['url'] : null,
            amountMinor: $request->amountMinor,
            currency: strtoupper((string) ($data['currency'] ?? 'EGP')),
            message: 'Checkout session created',
            raw: $data,
        );
    }

    /** Stripe's session URL is a payable link you can send instead of redirecting. */
    public function createPaymentRequest(PaymentRequest $request): PaymentResult
    {
        return $this->createPayment($request);
    }

    public function refund(RefundRequest $request): RefundResult
    {
        $payload = ['payment_intent' => $request->transactionId];

        if ($request->amountMinor !== null) {
            $payload['amount'] = $request->amountMinor;
        }

        $response = $this->ensureSuccessful(
            $this->client()->asForm()->withToken($this->requireConfig('secret'))->post($this->baseUrl().'/v1/refunds', $payload),
            'Stripe refund',
        );

        $data = $this->json($response);

        return new RefundResult(
            gateway: $this->name(),
            status: ($data['status'] ?? '') === 'failed' ? PaymentStatus::Failed : ($request->isPartial() ? PaymentStatus::PartiallyRefunded : PaymentStatus::Refunded),
            refundId: isset($data['id']) ? (string) $data['id'] : null,
            amountMinor: isset($data['amount']) ? (int) $data['amount'] : $request->amountMinor,
            message: (string) ($data['status'] ?? ''),
            raw: $data,
        );
    }

    public function fetch(string $reference): PaymentResult
    {
        $response = $this->ensureSuccessful(
            $this->client()->withToken($this->requireConfig('secret'))->get($this->baseUrl().'/v1/checkout/sessions/'.urlencode($reference)),
            'Stripe session lookup',
        );

        $data = $this->json($response);

        return new PaymentResult(
            gateway: $this->name(),
            status: match ($data['payment_status'] ?? '') {
                'paid' => PaymentStatus::Paid,
                'unpaid' => PaymentStatus::Pending,
                'no_payment_required' => PaymentStatus::Paid,
                default => PaymentStatus::Unknown,
            },
            orderReference: (string) ($data['client_reference_id'] ?? ''),
            reference: (string) ($data['id'] ?? $reference),
            transactionId: isset($data['payment_intent']) ? (string) $data['payment_intent'] : null,
            amountMinor: (int) ($data['amount_total'] ?? 0),
            currency: strtoupper((string) ($data['currency'] ?? 'EGP')),
            raw: $data,
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $headers
     * @param  array<string, string>  $query
     */
    public function parseWebhook(array $payload, array $headers = [], array $query = [], ?string $rawBody = null): WebhookEvent
    {
        $header = $headers['stripe-signature'] ?? '';
        $expected = $this->webhookSignature($rawBody ?? (string) json_encode($payload), $header);
        $given = $this->signatureFromHeader($header);

        if (! Signatures::equals($expected, $given)) {
            throw InvalidSignatureException::forGateway($this->name());
        }

        $type = (string) ($payload['type'] ?? '');
        $object = (array) ($payload['data']['object'] ?? []);

        $status = match ($type) {
            'checkout.session.completed', 'payment_intent.succeeded' => PaymentStatus::Paid,
            'payment_intent.payment_failed' => PaymentStatus::Failed,
            'charge.refunded', 'refund.updated' => PaymentStatus::Refunded,
            'checkout.session.expired' => PaymentStatus::Expired,
            default => PaymentStatus::Unknown,
        };

        return new WebhookEvent(
            gateway: $this->name(),
            status: $status,
            orderReference: (string) ($object['client_reference_id'] ?? ''),
            transactionId: isset($object['payment_intent']) ? (string) $object['payment_intent'] : (isset($object['id']) ? (string) $object['id'] : null),
            amountMinor: (int) ($object['amount_total'] ?? ($object['amount'] ?? 0)),
            currency: strtoupper((string) ($object['currency'] ?? 'EGP')),
            event: $type,
            verified: true,
            raw: $payload,
        );
    }

    /** Stripe signs "{t}.{payload}" with the endpoint secret; v1 is HMAC-SHA256 in hex. */
    public function webhookSignature(string $rawBody, string $header): string
    {
        $timestamp = null;

        foreach (explode(',', $header) as $part) {
            if (str_starts_with($part, 't=')) {
                $timestamp = substr($part, 2);
            }
        }

        if ($timestamp === null) {
            throw new PaymentException('Stripe-Signature header has no timestamp.');
        }

        return Signatures::hmacSha256Hex($timestamp.'.'.$rawBody, $this->requireConfig('webhook_secret'));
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
            methods: [PaymentMethod::Card, PaymentMethod::ApplePay],
            notes: [
                'Stripe does not support businesses registered in Egypt; use this driver only with an entity in a supported country.',
                'Egyptian and international cards for an Egyptian merchant run through Paymob, Kashier, Geidea, XPay or PayTabs instead.',
            ],
        );
    }

    private function signatureFromHeader(string $header): ?string
    {
        foreach (explode(',', $header) as $part) {
            if (str_starts_with($part, 'v1=')) {
                return substr($part, 3);
            }
        }

        return null;
    }

    private function appendStatus(?string $url, string $status): ?string
    {
        if ($url === null || $url === '') {
            return $url;
        }

        return $url.(str_contains($url, '?') ? '&' : '?').'status='.$status;
    }

    private function baseUrl(): string
    {
        return rtrim((string) $this->config('base_url', 'https://api.stripe.com'), '/');
    }
}
