<?php

namespace EgyptPayments\Tests\Feature;

use EgyptPayments\Data\Customer;
use EgyptPayments\Data\PaymentRequest;
use EgyptPayments\Enums\PaymentStatus;
use EgyptPayments\Exceptions\InvalidSignatureException;
use EgyptPayments\Tests\TestCase;

class FawryGatewayTest extends TestCase
{
    public function test_it_creates_a_reference_number_payment_request(): void
    {
        $http = $this->fakeHttp([
            'atfawry.fawrystaging.com/*' => $this->response(['referenceNumber' => '931011122', 'statusDescription' => 'Operation done successfully']),
        ]);

        $result = $this->manager($http)->gateway('fawry')->createPaymentRequest(
            PaymentRequest::for(250, 'ORDER-77', 'Fawry order', Customer::make('Ismail', 'ismail@example.com', '01012345678')),
        );

        $this->assertSame(PaymentStatus::Pending, $result->status);
        $this->assertSame('931011122', $result->reference);

        $recorded = $http->recorded();
        $this->assertSame('https://atfawry.fawrystaging.com/fawrypay-api/api/payments/init', $recorded[0][0]->url());
        $this->assertSame('merchant_code_fawry', $recorded[0][0]->data()['merchantCode']);
        $this->assertSame(250.0, (float) $recorded[0][0]->data()['amount']);
        $this->assertNotEmpty($recorded[0][0]->data()['signature']);
    }

    public function test_it_verifies_the_v2_server_callback_signature(): void
    {
        $gateway = $this->manager()->gateway('fawry');

        $payload = [
            'merchantRefNumber' => 'ORDER-77',
            'orderAmount' => 250.00,
            'orderStatus' => 'PAID',
            'paymentMethod' => 'PAYATFAWRY',
            'paymentRefNumber' => '88112233',
        ];

        $payload['messageSignature'] = $gateway->webhookSignature($payload);

        $event = $gateway->parseWebhook($payload);

        $this->assertSame(PaymentStatus::Paid, $event->status);
        $this->assertSame('ORDER-77', $event->orderReference);
        $this->assertSame(25000, $event->amountMinor);
    }

    public function test_it_rejects_a_callback_with_the_wrong_signature(): void
    {
        $this->expectException(InvalidSignatureException::class);

        $this->manager()->gateway('fawry')->parseWebhook([
            'merchantRefNumber' => 'ORDER-77',
            'orderAmount' => 250.00,
            'orderStatus' => 'PAID',
            'messageSignature' => 'nope',
        ]);
    }
}
