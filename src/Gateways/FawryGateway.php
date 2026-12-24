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
use EgyptPayments\Support\Amount;
use EgyptPayments\Support\Signatures;

/**
 * Fawry (FawryPay) — hosted charge init, reference numbers, status, refund.
 *
 * Endpoints: https://developers.fawrystaging.com/fawrypay/expressCheckout/valuHostedPayment
 *            https://documenter.getpostman.com/view/18669092/2s935uG13d (FawryPay Integration APIs)
 * Signature scheme: Fawry's official SDK https://github.com/fawry-api/fawry-go
 *
 * Fawry issues merchantCode/secureKey only after a merchant agreement, and its
 * documentation site was unreachable while this driver was written: the request
 * and callback field order below follows Fawry's official SDK and Postman
 * collection. Treat this driver as the one to smoke-test first on a real account.
 */
final class FawryGateway extends AbstractGateway
{
    public function name(): string
    {
        return 'fawry';
    }

    public function createPayment(PaymentRequest $request): PaymentResult
    {
        return $this->initPayment($request);
    }

    /** Fawry's reference number is the payment request: the customer pays it at any outlet or wallet. */
    public function createPaymentRequest(PaymentRequest $request): PaymentResult
    {
        return $this->initPayment($request);
    }

    public function refund(RefundRequest $request): RefundResult
    {
        $reference = $request->orderReference ?: $request->transactionId;

        $signature = Signatures::sha256Hex(implode(',', [
            $this->requireConfig('merchant_code'),
            $reference,
            Amount::format((int) ($request->amountMinor ?? 0)),
            $request->reason ?? '',
            $this->requireConfig('secure_key'),
        ]));

        $response = $this->ensureSuccessful(
            $this->client()->post($this->baseUrl().'/ECommerceWeb/Fawry/payments/refund', [
                'merchantCode' => $this->requireConfig('merchant_code'),
                'referenceNumber' => $reference,
                'refundAmount' => $request->amountMinor !== null ? Amount::toMajor($request->amountMinor) : null,
                'reason' => $request->reason ?? 'Refund',
                'signature' => $signature,
            ]),
            'Fawry refund',
        );

        $data = $this->json($response);

        return new RefundResult(
            gateway: $this->name(),
            status: ($data['statusCode'] ?? 200) == 200
                ? ($request->isPartial() ? PaymentStatus::PartiallyRefunded : PaymentStatus::Refunded)
                : PaymentStatus::Failed,
            refundId: isset($data['fawryRefNumber']) ? (string) $data['fawryRefNumber'] : null,
            amountMinor: $request->amountMinor,
            message: (string) ($data['statusDescription'] ?? ''),
            raw: $data,
        );
    }

    public function fetch(string $reference): PaymentResult
    {
        $signature = Signatures::sha256Hex(implode(',', [
            $this->requireConfig('merchant_code'),
            $reference,
            $this->requireConfig('secure_key'),
        ]));

        $response = $this->ensureSuccessful(
            $this->client()->get($this->baseUrl().'/ECommerceWeb/Fawry/payments/status/v2', [
                'merchantCode' => $this->requireConfig('merchant_code'),
                'merchantRefNumber' => $reference,
                'signature' => $signature,
            ]),
            'Fawry payment status',
        );

        $data = $this->json($response);
        $status = strtoupper((string) ($data['paymentStatus'] ?? ''));

        return new PaymentResult(
            gateway: $this->name(),
            status: match ($status) {
                'PAID' => PaymentStatus::Paid,
                'NEW', 'PENDING', 'UNPAID' => PaymentStatus::Pending,
                'EXPIRED' => PaymentStatus::Expired,
                'CANCELED', 'CANCELLED' => PaymentStatus::Canceled,
                'REFUNDED' => PaymentStatus::Refunded,
                'FAILED', 'REJECTED' => PaymentStatus::Failed,
                default => PaymentStatus::Unknown,
            },
            orderReference: (string) ($data['merchantRefNumber'] ?? $reference),
            reference: isset($data['fawryRefNumber']) ? (string) $data['fawryRefNumber'] : null,
            transactionId: isset($data['paymentRefrenceNumber']) ? (string) $data['paymentRefrenceNumber'] : null,
            amountMinor: Amount::toMinor((float) ($data['paymentAmount'] ?? 0)),
            currency: 'EGP',
            message: $status,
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
        $given = $payload['messageSignature'] ?? ($query['messageSignature'] ?? null);
        $expected = $this->webhookSignature($payload);

        if (! Signatures::equals($expected, is_string($given) ? $given : null)) {
            throw InvalidSignatureException::forGateway($this->name());
        }

        $status = strtoupper((string) ($payload['orderStatus'] ?? ''));

        return new WebhookEvent(
            gateway: $this->name(),
            status: match ($status) {
                'PAID' => PaymentStatus::Paid,
                'NEW', 'UNPAID' => PaymentStatus::Pending,
                'EXPIRED' => PaymentStatus::Expired,
                'CANCELED', 'CANCELLED' => PaymentStatus::Canceled,
                'REFUNDED' => PaymentStatus::Refunded,
                default => PaymentStatus::Failed,
            },
            orderReference: (string) ($payload['merchantRefNumber'] ?? ''),
            transactionId: isset($payload['paymentRefNumber']) ? (string) $payload['paymentRefNumber'] : null,
            amountMinor: Amount::toMinor((float) ($payload['paymentAmount'] ?? ($payload['orderAmount'] ?? 0))),
            currency: 'EGP',
            event: 'callback.v2',
            verified: true,
            message: $status,
            raw: $payload,
        );
    }

    /**
     * Fawry v2 server callback signature:
     * sha256(merchantRefNumber + orderAmount + orderStatus + paymentMethod + paymentRefNumber + secureKey).
     *
     * @param  array<string, mixed>  $payload
     */
    public function webhookSignature(array $payload): string
    {
        return Signatures::sha256Hex(implode('', [
            (string) ($payload['merchantRefNumber'] ?? ''),
            number_format((float) ($payload['orderAmount'] ?? 0), 2, '.', ''),
            (string) ($payload['orderStatus'] ?? ''),
            (string) ($payload['paymentMethod'] ?? ''),
            (string) ($payload['paymentRefNumber'] ?? ''),
            $this->requireConfig('secure_key'),
        ]));
    }

    /** @return PaymentResult */
    private function initPayment(PaymentRequest $request): PaymentResult
    {
        $method = (string) $this->config('payment_method', 'PAYATFAWRY');
        $merchantCode = $this->requireConfig('merchant_code');
        $amount = Amount::format($request->amountMinor);

        $signature = Signatures::sha256Hex(implode(',', [
            $merchantCode,
            $request->orderReference,
            $method,
            $amount,
            $this->requireConfig('secure_key'),
        ]));

        $payload = array_filter([
            'merchantCode' => $merchantCode,
            'merchantRefNum' => $request->orderReference,
            'customerName' => $request->customer?->name,
            'customerMobile' => $request->customer?->normalizedPhone(),
            'customerEmail' => $request->customer?->email,
            'customerProfileId' => $request->metadata['customer_profile_id'] ?? null,
            'amount' => (float) $amount,
            'currencyCode' => $request->currency('EGP'),
            'language' => $request->locale ?: (string) $this->config('language', 'en-gb'),
            'chargeItems' => [[
                'itemId' => $request->orderReference,
                'description' => $request->description ?: $request->orderReference,
                'price' => (float) $amount,
                'quantity' => 1,
            ]],
            'paymentMethod' => $method,
            'description' => $request->description ?: $request->orderReference,
            'returnUrl' => $request->returnUrl,
            'authCaptureModePayment' => false,
            'signature' => $signature,
        ], fn ($value) => $value !== null && $value !== '');

        $response = $this->ensureSuccessful(
            $this->client()->post($this->baseUrl().'/fawrypay-api/api/payments/init', $payload),
            'Fawry payment init',
        );

        $data = $this->json($response);
        $reference = $data['referenceNumber'] ?? ($data['fawryRefNumber'] ?? null);

        if ($reference === null && empty($data['paymentUrl'])) {
            throw new PaymentException('Fawry did not return a referenceNumber or paymentUrl: '.mb_substr(json_encode($data) ?: '', 0, 200));
        }

        return new PaymentResult(
            gateway: $this->name(),
            status: PaymentStatus::Pending,
            orderReference: $request->orderReference,
            reference: $reference !== null ? (string) $reference : null,
            redirectUrl: $data['paymentUrl'] ?? null,
            amountMinor: $request->amountMinor,
            currency: $request->currency('EGP'),
            message: $data['statusDescription'] ?? 'Payment request created',
            raw: $data,
            extra: ['payment_method' => $method],
        );
    }

    private function baseUrl(): string
    {
        $configured = $this->config('base_url');

        if (is_string($configured) && $configured !== '') {
            return rtrim($configured, '/');
        }

        return $this->config('sandbox', true)
            ? 'https://atfawry.fawrystaging.com'
            : 'https://www.atfawry.com';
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
            methods: [PaymentMethod::Card, PaymentMethod::Wallet, PaymentMethod::Kiosk, PaymentMethod::Valu],
            notes: [
                'With PAYATFAWRY the customer pays a reference number at any Fawry outlet or wallet.',
                'Fawry issues merchantCode and secureKey only after a merchant agreement.',
                'Signature field order follows the official Fawry SDK; smoke-test on a real account before production.',
            ],
        );
    }
}
