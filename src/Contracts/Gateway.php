<?php

namespace EgyptPayments\Contracts;

use EgyptPayments\Data\Capabilities;
use EgyptPayments\Data\PaymentRequest;
use EgyptPayments\Data\PaymentResult;
use EgyptPayments\Data\RefundRequest;
use EgyptPayments\Data\RefundResult;
use EgyptPayments\Data\VoidRequest;
use EgyptPayments\Data\VoidResult;
use EgyptPayments\Data\WebhookEvent;

/**
 * Every gateway exposes the same five operations. A gateway that cannot do one
 * of them throws UnsupportedOperation instead of pretending it worked.
 */
interface Gateway
{
    /** Machine name used in config, webhook URLs and the facade. */
    public function name(): string;

    /** Hosted checkout: returns a URL to redirect the customer to. */
    public function createPayment(PaymentRequest $request): PaymentResult;

    /** Payment request/link you send to the customer (WhatsApp, SMS, email). */
    public function createPaymentRequest(PaymentRequest $request): PaymentResult;

    /** Refund all or part of a paid transaction. */
    public function refund(RefundRequest $request): RefundResult;

    /** Cancel an authorized transaction before it is captured. */
    public function void(VoidRequest $request): VoidResult;

    /** Ask the gateway for the current state of a payment. */
    public function fetch(string $reference): PaymentResult;

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $headers
     * @param  array<string, string>  $query
     */
    public function parseWebhook(array $payload, array $headers = [], array $query = [], ?string $rawBody = null): WebhookEvent;

    public function capabilities(): Capabilities;
}
