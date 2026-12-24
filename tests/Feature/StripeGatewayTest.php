<?php

namespace EgyptPayments\Tests\Feature;

use EgyptPayments\Data\PaymentRequest;
use EgyptPayments\Enums\PaymentStatus;
use EgyptPayments\Exceptions\InvalidSignatureException;
use EgyptPayments\Support\Signatures;
use EgyptPayments\Tests\TestCase;

class StripeGatewayTest extends TestCase
{
    public function test_it_creates_a_checkout_session(): void
    {
        $http = $this->fakeHttp([
            'api.stripe.com/*' => $this->response([
                'id' => 'cs_test_a1',
                'url' => 'https://checkout.stripe.com/c/pay/cs_test_a1',
                'currency' => 'egp',
            ]),
        ]);

        $result = $this->manager($http)->gateway('stripe')->createPayment(
            PaymentRequest::for(199.5, 'ORDER-STRIPE', 'Stripe order', null, \EgyptPayments\Enums\PaymentMethod::Card, 'https://example.com/return'),
        );

        $this->assertSame('cs_test_a1', $result->reference);
        $this->assertStringStartsWith('https://checkout.stripe.com/', (string) $result->redirectUrl);

        $recorded = $http->recorded();
        $this->assertSame('https://api.stripe.com/v1/checkout/sessions', $recorded[0][0]->url());
        $this->assertSame(19950, $recorded[0][0]->data()['line_items'][0]['price_data']['unit_amount']);
        $this->assertSame('ORDER-STRIPE', $recorded[0][0]->data()['client_reference_id']);
    }

    public function test_it_verifies_the_stripe_signature_header(): void
    {
        $gateway = $this->manager()->gateway('stripe');

        $raw = json_encode([
            'type' => 'checkout.session.completed',
            'data' => ['object' => ['client_reference_id' => 'ORDER-STRIPE', 'amount_total' => 19950, 'currency' => 'egp', 'payment_intent' => 'pi_1']],
        ]);

        $timestamp = '1700000000';
        $header = 't='.$timestamp.',v1='.Signatures::hmacSha256Hex($timestamp.'.'.$raw, 'whsec_test');

        $event = $gateway->parseWebhook(json_decode($raw, true), ['stripe-signature' => $header], [], $raw);

        $this->assertTrue($event->verified);
        $this->assertSame(PaymentStatus::Paid, $event->status);
        $this->assertSame(19950, $event->amountMinor);
    }

    public function test_it_rejects_a_bad_stripe_signature(): void
    {
        $this->expectException(InvalidSignatureException::class);

        $raw = json_encode(['type' => 'checkout.session.completed', 'data' => ['object' => []]]);

        $this->manager()->gateway('stripe')->parseWebhook(
            json_decode($raw, true),
            ['stripe-signature' => 't=1700000000,v1=deadbeef'],
            [],
            $raw,
        );
    }
}
