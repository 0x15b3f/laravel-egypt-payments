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
 * Kashier — payment sessions (hosted checkout) + Direct API order operations.
 *
 * Docs: https://developers.kashier.io/docs/api-reference/payment-sessions/createPaymentSession
 *       https://developers.kashier.io/docs/direct-api/hashing
 *       https://developers.kashier.io/docs/webhooks
 *       https://developers.kashier.io/docs/accept-payments/instapay
 */
final class KashierGateway extends AbstractGateway
{
    public function name(): string
    {
        return 'kashier';
    }

    public function createPayment(PaymentRequest $request): PaymentResult
    {
        $session = $this->createSession($request);

        return $this->sessionResult($request, $session);
    }

    /** A Kashier session URL is a payable link: send it and the customer pays on it. */
    public function createPaymentRequest(PaymentRequest $request): PaymentResult
    {
        return $this->createPayment($request);
    }

    public function refund(RefundRequest $request): RefundResult
    {
        $orderId = $request->orderReference ?: $request->transactionId;

        $body = [
            'apiOperation' => 'REFUND',
            'merchantId' => $this->requireConfig('merchant_id'),
        ];

        if ($request->amountMinor !== null) {
            $body['transaction'] = ['amount' => Amount::toMajor($request->amountMinor)];
        }

        $response = $this->ensureSuccessful(
            $this->client()
                ->withHeaders([
                    'Authorization' => $this->requireConfig('secret_key'),
                    'api-key' => $this->requireConfig('api_key'),
                ])
                ->put($this->fepUrl().'/v3/orders/'.urlencode($orderId), $body),
            'Kashier refund',
        );

        $data = $this->json($response);

        return new RefundResult(
            gateway: $this->name(),
            status: $request->isPartial() ? PaymentStatus::PartiallyRefunded : PaymentStatus::Refunded,
            refundId: isset($data['transactionId']) ? (string) $data['transactionId'] : null,
            amountMinor: $request->amountMinor,
            message: (string) ($data['status'] ?? 'Refund submitted'),
            raw: $data,
        );
    }

    /** Kashier voids through the same order endpoint as refunds; only apiOperation differs. */
    public function void(VoidRequest $request): VoidResult
    {
        $orderId = $request->orderReference ?: $request->transactionId;

        $response = $this->ensureSuccessful(
            $this->client()
                ->withHeaders([
                    'Authorization' => $this->requireConfig('secret_key'),
                    'api-key' => $this->requireConfig('api_key'),
                ])
                ->put($this->fepUrl().'/v3/orders/'.urlencode($orderId), [
                    'apiOperation' => 'VOID',
                ]),
            'Kashier void',
        );

        $data = $this->json($response);
        $status = strtoupper((string) (data_get($data, 'status') ?? data_get($data, 'response.status') ?? ''));

        return new VoidResult(
            gateway: $this->name(),
            status: in_array($status, ['FAILURE', 'FAILED', 'DECLINED', 'REJECTED'], true)
                ? PaymentStatus::Failed
                : PaymentStatus::Canceled,
            transactionId: $request->transactionId,
            message: (string) ($status !== '' ? $status : 'Order voided'),
            raw: $data,
        );
    }

    public function fetch(string $reference): PaymentResult
    {
        $response = $this->ensureSuccessful(
            $this->client()
                ->withHeaders([
                    'Authorization' => $this->requireConfig('secret_key'),
                    'api-key' => $this->requireConfig('api_key'),
                ])
                ->get($this->apiUrl().'/v3/payment/sessions/'.urlencode($reference)),
            'Kashier session lookup',
        );

        $data = $this->json($response);
        $status = strtoupper((string) (data_get($data, 'status') ?? ''));

        return new PaymentResult(
            gateway: $this->name(),
            status: match ($status) {
                'PAID', 'CAPTURED', 'SUCCESS' => PaymentStatus::Paid,
                'FAILED', 'DECLINED', 'REJECTED' => PaymentStatus::Failed,
                'CANCELLED', 'CANCELED', 'VOIDED' => PaymentStatus::Canceled,
                'REFUNDED' => PaymentStatus::Refunded,
                'EXPIRED' => PaymentStatus::Expired,
                default => PaymentStatus::Pending,
            },
            orderReference: (string) (data_get($data, 'paymentParams.order') ?? ''),
            reference: (string) (data_get($data, '_id') ?? $reference),
            amountMinor: Amount::toMinor((float) (data_get($data, 'paymentParams.amount') ?? 0)),
            currency: (string) (data_get($data, 'paymentParams.currency') ?? 'EGP'),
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
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : $payload;
        $given = $data['signature'] ?? ($headers['x-kashier-signature'] ?? ($query['signature'] ?? null));
        $expected = $this->webhookSignature($data);

        if (! Signatures::equals($expected, is_string($given) ? $given : null)) {
            throw InvalidSignatureException::forGateway($this->name());
        }

        $status = strtoupper((string) ($data['status'] ?? ''));
        $event = (string) ($payload['event'] ?? 'pay');

        $mapped = match (true) {
            in_array($event, ['refund', 'partial_refund'], true) => $event === 'partial_refund'
                ? PaymentStatus::PartiallyRefunded
                : PaymentStatus::Refunded,
            $status === 'SUCCESS' => PaymentStatus::Paid,
            $status === 'FAILURE' => PaymentStatus::Failed,
            $status === 'PENDING' => PaymentStatus::Pending,
            default => PaymentStatus::Unknown,
        };

        return new WebhookEvent(
            gateway: $this->name(),
            status: $mapped,
            orderReference: (string) ($data['merchantOrderId'] ?? ''),
            transactionId: isset($data['transactionId']) ? (string) $data['transactionId'] : null,
            amountMinor: (int) round(((float) ($data['amount'] ?? 0)) * 100),
            currency: (string) ($data['currency'] ?? 'EGP'),
            event: $event,
            verified: true,
            message: (string) (data_get($data, 'transactionResponseMessage.en') ?? ''),
            raw: $payload,
        );
    }

    /**
     * Kashier signs the alphabetically sorted signatureKeys as a query string,
     * HMAC-SHA256 with the Payment API Key.
     *
     * @param  array<string, mixed>  $data
     */
    public function webhookSignature(array $data): string
    {
        $keys = $data['signatureKeys'] ?? [];

        if (! is_array($keys) || $keys === []) {
            throw new PaymentException('Kashier webhook payload has no signatureKeys array.');
        }

        sort($keys);

        $pairs = [];

        foreach ($keys as $key) {
            $pairs[] = $key.'='.rawurlencode((string) ($data[$key] ?? ''));
        }

        return Signatures::hmacSha256Hex(implode('&', $pairs), $this->requireConfig('api_key'));
    }

    /**
     * Order hash used by Kashier's hosted checkout link and Direct API:
     * HMAC-SHA256 over "/?payment={mid}.{order}.{amount}.{currency}".
     *
     * Docs: https://developers.kashier.io/docs/direct-api/hashing
     */
    public function orderHash(string $merchantId, string $orderId, string $amount, string $currency, string $customerReference = ''): string
    {
        $path = '/?payment='.$merchantId.'.'.$orderId.'.'.$amount.'.'.$currency;

        if ($customerReference !== '') {
            $path .= '.'.$customerReference;
        }

        return Signatures::hmacSha256Hex($path, $this->requireConfig('api_key'));
    }

    /** @return array<string, mixed> */
    private function createSession(PaymentRequest $request): array
    {
        $payload = array_filter([
            'expireAt' => $request->expiresAt ?? gmdate('Y-m-d\TH:i:s\Z', time() + 86400),
            'maxFailureAttempts' => 3,
            'paymentType' => 'credit',
            'amount' => Amount::format($request->amountMinor),
            'currency' => $request->currency((string) ($this->config('currency') ?? 'EGP')),
            'order' => $request->orderReference,
            'merchantId' => $this->requireConfig('merchant_id'),
            'merchantRedirect' => $request->returnUrl,
            'serverWebhook' => $request->webhookUrl,
            'display' => $request->locale ?: (string) $this->config('display', 'en'),
            'type' => 'one-time',
            'allowedMethods' => $this->allowedMethods($request->method),
            'description' => $request->description,
            'enable3DS' => true,
            'customer' => $request->customer ? array_filter([
                'email' => $request->customer->email,
                'reference' => $request->customer->phone,
            ]) : null,
        ], fn ($value) => $value !== null && $value !== []);

        $response = $this->ensureSuccessful(
            $this->client()
                ->withHeaders([
                    'Authorization' => $this->requireConfig('secret_key'),
                    'api-key' => $this->requireConfig('api_key'),
                ])
                ->post($this->apiUrl().'/v3/payment/sessions', $payload),
            'Kashier payment session',
        );

        return $this->json($response);
    }

    /** @param  array<string, mixed>  $session */
    private function sessionResult(PaymentRequest $request, array $session): PaymentResult
    {
        $url = $session['sessionUrl'] ?? null;

        if ($url === null) {
            throw new PaymentException('Kashier did not return a sessionUrl.');
        }

        return new PaymentResult(
            gateway: $this->name(),
            status: PaymentStatus::Pending,
            orderReference: $request->orderReference,
            reference: isset($session['_id']) ? (string) $session['_id'] : null,
            redirectUrl: (string) $url,
            amountMinor: $request->amountMinor,
            currency: $request->currency('EGP'),
            message: 'Payment session created',
            raw: $session,
        );
    }

    private function allowedMethods(PaymentMethod $method): string
    {
        return match ($method) {
            PaymentMethod::Wallet => 'wallet',
            PaymentMethod::Instapay => 'instapay',
            default => 'card,wallet',
        };
    }

    private function apiUrl(): string
    {
        return $this->sandbox() ? 'https://test-api.kashier.io' : 'https://api.kashier.io';
    }

    private function fepUrl(): string
    {
        return $this->sandbox() ? 'https://test-fep.kashier.io' : 'https://fep.kashier.io';
    }

    private function sandbox(): bool
    {
        return (bool) $this->config('sandbox', true);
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
            methods: [PaymentMethod::Card, PaymentMethod::Wallet, PaymentMethod::Instapay, PaymentMethod::Bnpl],
            notes: [
                'InstaPay is collected through Kashier (allowedMethods=instapay); it has no separate driver.',
                'A session URL is a payable link, so payment requests reuse the checkout session.',
            ],
        );
    }
}
