<?php

namespace EgyptPayments\Tests\Feature;

use EgyptPayments\Events\PaymentSucceeded;
use EgyptPayments\Http\Controllers\WebhookController;
use EgyptPayments\Support\Signatures;
use EgyptPayments\Tests\TestCase;
use Illuminate\Events\Dispatcher;
use Illuminate\Http\Request;

class WebhookControllerTest extends TestCase
{
    public function test_it_accepts_a_signed_webhook_and_dispatches_an_event(): void
    {
        $payload = ['order_reference' => 'ORDER-1', 'status' => 'paid', 'amount_minor' => 5000, 'currency' => 'EGP'];
        $raw = json_encode($payload);

        $request = Request::create(
            '/egypt-payments/webhook/fake',
            'POST',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_X_FAKE_SIGNATURE' => Signatures::hmacSha256Hex($raw, 'fake-secret')],
            $raw,
        );

        $events = new Dispatcher($this->container);
        $captured = [];
        $events->listen(PaymentSucceeded::class, function ($event) use (&$captured) {
            $captured[] = $event;
        });

        $response = (new WebhookController())($request, $this->manager(), $events, 'fake');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('ok', $response->getData(true)['status']);
        $this->assertCount(1, $captured);
        $this->assertSame('ORDER-1', $captured[0]->event->orderReference);
        $this->assertSame(5000, $captured[0]->event->amountMinor);
    }

    public function test_it_rejects_a_webhook_with_a_bad_signature(): void
    {
        $request = Request::create(
            '/egypt-payments/webhook/fake',
            'POST',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_X_FAKE_SIGNATURE' => 'nope'],
            json_encode(['order_reference' => 'ORDER-1', 'status' => 'paid']),
        );

        $response = (new WebhookController())($request, $this->manager(), new Dispatcher($this->container), 'fake');

        $this->assertSame(401, $response->getStatusCode());
    }
}
