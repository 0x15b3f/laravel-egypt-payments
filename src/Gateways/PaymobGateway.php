<?php

namespace EgyptPayments\Gateways;

use EgyptPayments\Data\Capabilities;
use EgyptPayments\Data\PaymentRequest;
use EgyptPayments\Data\PaymentResult;
use EgyptPayments\Data\RefundRequest;
use EgyptPayments\Data\RefundResult;
use EgyptPayments\Data\VoidRequest;
use EgyptPayments\Data\VoidResult;
use EgyptPayments\Data\WebhookEvent;
use EgyptPayments\Enums\PaymentMethod;
use EgyptPayments\Enums\PaymentStatus;
use EgyptPayments\Exceptions\InvalidSignatureException;
use EgyptPayments\Exceptions\PaymentException;
use EgyptPayments\Support\Amount;
use EgyptPayments\Support\Signatures;

/**
 * Paymob (Accept) — Intention API + Unified Checkout.
 *
 * Docs: https://developers.paymob.com/paymob-docs/intention-apis/create-intention.md
 *       https://developers.paymob.com/paymob-docs/checkout-experiences/unified-checkout-redirection.md
 *       https://developers.paymob.com/paymob-docs/developers/webhook-callbacks-and-hmac/hmac/hmac-transaction-callback
 */
final class PaymobGateway extends AbstractGateway
{
    /** Field order is fixed by Paymob's HMAC documentation. */
    private const HMAC_FIELDS = [
        'amount_cents',
        'created_at',
        'currency',
        'error_occured',
        'has_parent_transaction',
        'obj.id',
        'integration_id',
        'is_3d_secure',
        'is_auth',
        'is_capture',
        'is_refunded',
        'is_standalone_payment',
        'is_voided',
        'order.id',
        'owner',
        'pending',
        'source_data.pan',
        'source_data.sub_type',
        'source_data.type',
        'success',
    ];

    public function name(): string
    {
        return 'paymob';
    }

    public function createPayment(PaymentRequest $request): PaymentResult
    {
        return $this->intention($request);
    }

    /** The intention's Unified Checkout URL is the payment link: send it to the customer. */
    public function createPaymentRequest(PaymentRequest $request): PaymentResult
    {
        return $this->intention($request);
    }

    private function intention(PaymentRequest $request): PaymentResult
    {
        $customer = $request->customer;
        $billing = array_filter([
            'first_name' => $customer?->firstName(),
            'last_name' => $customer?->lastName(),
            'email' => $customer?->email,
            'phone_number' => $customer?->normalizedPhone(),
            'country' => $customer?->country ?? 'EG',
            'city' => $customer?->city ?? 'NA',
            'street' => $customer?->address ?? 'NA',
            'building' => 'NA',
            'floor' => 'NA',
            'apartment' => 'NA',
            'state' => 'NA',
            'postal_code' => 'NA',
        ], fn ($value) => $value !== null && $value !== '');

        $payload = array_filter([
            'amount' => $request->amountMinor,
            'currency' => $request->currency((string) ($this->config('currency') ?? 'EGP')),
            'payment_methods' => $this->integrationIds($request->method),
            'items' => [[
                'name' => $request->description ?: $request->orderReference,
                'amount' => $request->amountMinor,
                'quantity' => 1,
            ]],
            'billing_data' => $billing,
            'customer' => array_filter([
                'first_name' => $customer?->firstName(),
                'last_name' => $customer?->lastName(),
                'email' => $customer?->email,
            ]),
            'special_reference' => $request->orderReference,
            'notification_url' => $request->webhookUrl,
            'redirection_url' => $request->returnUrl,
            'extras' => $request->metadata ?: null,
        ], fn ($value) => $value !== null && $value !== []);

        $response = $this->ensureSuccessful(
            $this->client()
                ->withToken($this->requireConfig('secret_key'), 'Token')
                ->post($this->baseUrl().'/v1/intention/', $payload),
            'Paymob intention',
        );

        $data = $this->json($response);
        $clientSecret = $data['client_secret'] ?? null;

        if ($clientSecret === null) {
            throw new PaymentException('Paymob did not return a client_secret for the intention.');
        }

        $redirect = rtrim((string) $this->config('checkout_url', 'https://eg.checkout.paymob.com'), '/')
            .'/?publicKey='.urlencode($this->requireConfig('public_key'))
            .'&clientSecret='.urlencode((string) $clientSecret);

        return new PaymentResult(
            gateway: $this->name(),
            status: PaymentStatus::Pending,
            orderReference: $request->orderReference,
            reference: isset($data['id']) ? (string) $data['id'] : null,
            transactionId: null,
            redirectUrl: $redirect,
            amountMinor: $request->amountMinor,
            currency: (string) ($payload['currency'] ?? 'EGP'),
            message: 'Intention created',
            raw: $data,
        );
    }

    public function refund(RefundRequest $request): RefundResult
    {
        $body = ['transaction_id' => $request->transactionId];

        if ($request->amountMinor !== null) {
            $body['amount_cents'] = (string) $request->amountMinor;
        }

        $response = $this->ensureSuccessful(
            $this->client()
                ->withToken($this->requireConfig('secret_key'), 'Token')
                ->post($this->baseUrl().'/api/acceptance/void_refund/refund', $body),
            'Paymob refund',
        );

        $data = $this->json($response);

        return new RefundResult(
            gateway: $this->name(),
            status: $request->isPartial() ? PaymentStatus::PartiallyRefunded : PaymentStatus::Refunded,
            refundId: isset($data['id']) ? (string) $data['id'] : null,
            amountMinor: isset($data['amount_cents']) ? (int) $data['amount_cents'] : $request->amountMinor,
            message: $data['data']['message'] ?? 'Refund submitted',
            raw: $data,
        );
    }

    /**
     * Voids sit next to refunds on the same endpoint family: same token, same
     * transaction id, no amount (a void cancels the whole authorization).
     */
    public function void(VoidRequest $request): VoidResult
    {
        $response = $this->ensureSuccessful(
            $this->client()
                ->withToken($this->requireConfig('secret_key'), 'Token')
                ->post($this->baseUrl().'/api/acceptance/void_refund/void', [
                    'transaction_id' => $request->transactionId,
                ]),
            'Paymob void',
        );

        $data = $this->json($response);
        $voided = $this->bool($data['is_voided'] ?? false);
        $declined = ! $voided && array_key_exists('success', $data) && ! $this->bool($data['success']);

        return new VoidResult(
            gateway: $this->name(),
            status: $declined ? PaymentStatus::Failed : PaymentStatus::Canceled,
            transactionId: $request->transactionId,
            message: data_get($data, 'data.message') ?? 'Transaction voided',
            raw: $data,
        );
    }

    public function fetch(string $reference): PaymentResult
    {
        $response = $this->ensureSuccessful(
            $this->client()
                ->withToken($this->requireConfig('secret_key'), 'Token')
                ->get($this->baseUrl().'/api/acceptance/transactions/'.urlencode($reference)),
            'Paymob transaction inquiry',
        );

        $data = $this->json($response);

        return new PaymentResult(
            gateway: $this->name(),
            status: $this->mapStatus($data),
            orderReference: (string) (data_get($data, 'order.merchant_order_id') ?? data_get($data, 'order.id') ?? ''),
            reference: isset($data['id']) ? (string) $data['id'] : $reference,
            transactionId: isset($data['id']) ? (string) $data['id'] : null,
            amountMinor: (int) ($data['amount_cents'] ?? 0),
            currency: (string) ($data['currency'] ?? 'EGP'),
            message: data_get($data, 'data.message'),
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
        $given = $query['hmac'] ?? $payload['hmac'] ?? ($headers['hmac'] ?? null);
        $expected = $this->webhookSignature($payload);

        if (! Signatures::equals($expected, is_string($given) ? $given : null)) {
            throw InvalidSignatureException::forGateway($this->name());
        }

        $obj = is_array($payload['obj'] ?? null) ? $payload['obj'] : $payload;

        return new WebhookEvent(
            gateway: $this->name(),
            status: $this->mapStatus($obj),
            orderReference: (string) (data_get($obj, 'order.merchant_order_id') ?? data_get($obj, 'order.id') ?? ''),
            transactionId: isset($obj['id']) ? (string) $obj['id'] : null,
            amountMinor: (int) ($obj['amount_cents'] ?? 0),
            currency: (string) ($obj['currency'] ?? 'EGP'),
            event: is_string($payload['type'] ?? null) ? $payload['type'] : 'TRANSACTION',
            verified: true,
            message: data_get($obj, 'data.message'),
            raw: $payload,
        );
    }

    /** Builds the exact string Paymob documents, then HMAC-SHA512 it. */
    public function webhookSignature(array $payload): string
    {
        return Signatures::hmacSha512Hex($this->hmacPayload($payload), $this->requireConfig('hmac_secret'));
    }

    /** The concatenated values Paymob lists, in their fixed order. */
    public function hmacPayload(array $payload): string
    {
        $hasObj = is_array($payload['obj'] ?? null);
        $obj = $hasObj ? $payload['obj'] : $payload;

        $values = [];

        foreach (self::HMAC_FIELDS as $field) {
            $lookup = $field;

            // POST callbacks nest everything under "obj"; GET responses do not.
            if ($field === 'obj.id') {
                $lookup = $hasObj ? 'id' : 'obj.id';
            } elseif ($hasObj && str_starts_with($field, 'obj.')) {
                $lookup = substr($field, 4);
            }

            $values[] = $this->hmacValue($obj, $lookup);
        }

        return implode('', $values);
    }

    /** @return array<int, int|string> */
    private function integrationIds(PaymentMethod $method): array
    {
        $ids = (array) $this->config('integration_ids', []);
        $key = $method->value;

        if (! empty($ids[$key])) {
            return [(int) $ids[$key]];
        }

        if (! empty($ids['card'])) {
            return [(int) $ids['card']];
        }

        throw new PaymentException('No Paymob integration ID configured for '.$method->value.'.');
    }

    private function hmacValue(array $data, string $field): string
    {
        $value = data_get($data, $field);

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        return $value === null ? '' : (string) $value;
    }

    private function mapStatus(array $data): PaymentStatus
    {
        if ($this->bool($data['is_voided'] ?? false)) {
            return PaymentStatus::Canceled;
        }

        if ($this->bool($data['is_refunded'] ?? false)) {
            $refunded = (int) ($data['refunded_amount_cents'] ?? 0);
            $total = (int) ($data['amount_cents'] ?? 0);

            return ($refunded > 0 && $total > 0 && $refunded < $total)
                ? PaymentStatus::PartiallyRefunded
                : PaymentStatus::Refunded;
        }

        if ($this->bool($data['pending'] ?? false)) {
            return PaymentStatus::Pending;
        }

        if ($this->bool($data['success'] ?? false)) {
            return PaymentStatus::Paid;
        }

        if (array_key_exists('success', $data)) {
            return PaymentStatus::Failed;
        }

        return PaymentStatus::Unknown;
    }

    private function baseUrl(): string
    {
        return rtrim((string) $this->config('base_url', 'https://accept.paymob.com'), '/');
    }

    public function capabilities(): Capabilities
    {
        return new Capabilities(
            hostedCheckout: true,
            paymentRequest: true,
            refund: true,
            partialRefund: true,
            void: true,
            status: true,
            methods: [PaymentMethod::Card, PaymentMethod::Wallet, PaymentMethod::Bnpl, PaymentMethod::Kiosk],
            notes: [
                'Payment requests use the intention Unified Checkout URL, which can be sent to the customer.',
                'Available methods depend on which integration IDs your Paymob account has enabled.',
            ],
        );
    }
}
