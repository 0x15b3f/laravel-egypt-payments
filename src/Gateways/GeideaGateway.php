<?php

namespace EgyptPayments\Gateways;

use EgyptPayments\Data\Capabilities;
use EgyptPayments\Data\PaymentRequest;
use EgyptPayments\Data\PaymentResult;
use EgyptPayments\Data\WebhookEvent;
use EgyptPayments\Enums\PaymentMethod;
use EgyptPayments\Enums\PaymentStatus;
use EgyptPayments\Exceptions\InvalidSignatureException;
use EgyptPayments\Exceptions\PaymentException;
use EgyptPayments\Support\Amount;
use EgyptPayments\Support\Signatures;

/**
 * Geidea — create session, then hand the session id to Geidea's checkout JS.
 *
 * Docs: https://docs.geidea.net/docs/geidea-checkout-v2 (session + signature + hosts)
 *       https://docs.geidea.net/reference/create-session-v2-1 (Create Session API)
 *
 * Geidea has no hosted redirect URL in this flow: the customer pays inside the
 * Geidea checkout component on your page, so createPayment returns the session id
 * and the checkout script URL instead of a redirect URL.
 */
final class GeideaGateway extends AbstractGateway
{
    private const HOSTS = [
        'egypt' => 'https://api.merchant.geidea.net',
        'ksa' => 'https://api.ksamerchant.geidea.net',
        'uae' => 'https://api.geidea.ae',
    ];

    private const HPP = [
        'egypt' => 'https://www.merchant.geidea.net/hpp/geideaCheckout.min.js',
        'ksa' => 'https://www.ksamerchant.geidea.net/hpp/geideaCheckout.min.js',
        'uae' => 'https://payments.geidea.ae/hpp/geideaCheckout.min.js',
    ];

    public function name(): string
    {
        return 'geidea';
    }

    public function createPayment(PaymentRequest $request): PaymentResult
    {
        $timestamp = gmdate('Y-m-d\TH:i:s.v\Z');
        $amount = Amount::format($request->amountMinor);
        $currency = $request->currency((string) ($this->config('currency') ?? 'EGP'));
        $publicKey = $this->requireConfig('public_key');

        $payload = array_filter([
            'amount' => (float) $amount,
            'currency' => $currency,
            'timestamp' => $timestamp,
            'merchantReferenceId' => $request->orderReference,
            'signature' => $this->signature($publicKey, $amount, $currency, $request->orderReference, $timestamp),
            'paymentOperation' => 'Pay',
            'language' => $request->locale ?: (string) $this->config('language', 'en'),
            'callbackUrl' => $request->webhookUrl ?: $this->config('callback_url'),
            'returnUrl' => $request->returnUrl ?: $this->config('return_url'),
            'description' => $request->description,
            'customer' => $request->customer ? array_filter([
                'email' => $request->customer->email,
                'phoneNumber' => $request->customer->normalizedPhone(),
                'firstName' => $request->customer->firstName(),
                'lastName' => $request->customer->lastName(),
            ]) : null,
        ], fn ($value) => $value !== null && $value !== '');

        $response = $this->ensureSuccessful(
            $this->client()
                ->withBasicAuth($publicKey, $this->requireConfig('api_password'))
                ->post($this->baseUrl().'/payment-intent/api/v2/direct/session', $payload),
            'Geidea create session',
        );

        $data = $this->json($response);
        $sessionId = data_get($data, 'session.id');

        if ($sessionId === null) {
            throw new PaymentException('Geidea did not return a session id: '.mb_substr(json_encode($data) ?: '', 0, 200));
        }

        return new PaymentResult(
            gateway: $this->name(),
            status: PaymentStatus::Pending,
            orderReference: $request->orderReference,
            reference: (string) $sessionId,
            amountMinor: $request->amountMinor,
            currency: $currency,
            message: (string) ($data['detailedResponseMessage'] ?? 'Session created'),
            raw: $data,
            extra: [
                'session_id' => (string) $sessionId,
                'checkout_script' => $this->hppScript(),
                'redirect_url' => $this->hppUrl($sessionId),
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $headers
     * @param  array<string, string>  $query
     */
    public function parseWebhook(array $payload, array $headers = [], array $query = [], ?string $rawBody = null): WebhookEvent
    {
        // Geidea posts the order result to callbackUrl; it carries the order id and
        // responseCode. Signature verification of the callback is not documented
        // publicly, so the event is marked unverified instead of pretending.
        $code = (string) ($payload['responseCode'] ?? ($payload['detailedResponseCode'] ?? ''));

        return new WebhookEvent(
            gateway: $this->name(),
            status: $code === '000' ? PaymentStatus::Paid : PaymentStatus::Failed,
            orderReference: (string) ($payload['merchantReferenceId'] ?? ''),
            transactionId: isset($payload['orderId']) ? (string) $payload['orderId'] : null,
            amountMinor: Amount::toMinor((float) ($payload['amount'] ?? 0)),
            currency: (string) ($payload['currency'] ?? 'EGP'),
            event: 'callback',
            verified: false,
            message: (string) ($payload['detailedResponseMessage'] ?? ''),
            raw: $payload,
        );
    }

    /** base64(HMAC-SHA256(publicKey + amount(2dp) + currency + merchantReferenceId + timestamp, apiPassword)). */
    public function signature(string $publicKey, string $amount, string $currency, string $merchantReferenceId, string $timestamp): string
    {
        $data = $publicKey.number_format((float) $amount, 2, '.', '').$currency.$merchantReferenceId.$timestamp;

        return Signatures::hmacSha256Base64($data, $this->requireConfig('api_password'));
    }

    public function capabilities(): Capabilities
    {
        return new Capabilities(
            hostedCheckout: true,
            paymentRequest: false,
            refund: false,
            partialRefund: false,
            void: false,
            status: false,
            methods: [PaymentMethod::Card, PaymentMethod::Wallet, PaymentMethod::Bnpl, PaymentMethod::BankInstallments],
            notes: [
                'Checkout is embedded through Geidea\'s JS component (GeideaCheckout) using the returned session id; there is no hosted redirect URL.',
                'Refunds, voids and status lookups are not exposed in this version because Geidea does not publish those endpoints in its public checkout docs.',
                'Callback signature verification is not publicly documented; webhook events are returned with verified=false.',
            ],
        );
    }

    private function hppUrl(?string $sessionId = null): ?string
    {
        $base = $this->config('hpp_url');

        if (! is_string($base) || $base === '') {
            return null;
        }

        return $sessionId === null ? $base : rtrim($base, '/').'?sessionId='.urlencode($sessionId);
    }

    private function hppScript(): string
    {
        $region = strtolower((string) $this->config('region', 'egypt'));

        return self::HPP[$region] ?? self::HPP['egypt'];
    }

    private function baseUrl(): string
    {
        $configured = $this->config('base_url');

        if (is_string($configured) && $configured !== '') {
            return rtrim($configured, '/');
        }

        $region = strtolower((string) $this->config('region', 'egypt'));

        return self::HOSTS[$region] ?? self::HOSTS['egypt'];
    }
}
