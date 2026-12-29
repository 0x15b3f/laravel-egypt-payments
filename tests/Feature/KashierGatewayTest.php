<?php

namespace EgyptPayments\Tests\Feature;

use EgyptPayments\Data\PaymentRequest;
use EgyptPayments\Data\VoidRequest;
use EgyptPayments\Enums\PaymentMethod;
use EgyptPayments\Enums\PaymentStatus;
use EgyptPayments\Tests\TestCase;

class KashierGatewayTest extends TestCase
{
    public function test_it_creates_a_payment_session(): void
    {
        $http = $this->fakeHttp([
            'test-api.kashier.io/*' => $this->response([
                '_id' => 'sess_1',
                'sessionUrl' => 'https://payments.kashier.io/session/sess_1?mode=test',
            ]),
        ]);

        $result = $this->manager($http)->gateway('kashier')->createPayment(
            PaymentRequest::for(100, 'ORDER-1', 'Test order', null, PaymentMethod::Card, 'https://example.com/return'),
        );

        $this->assertSame(PaymentStatus::Pending, $result->status);
        $this->assertSame('sess_1', $result->reference);
        $this->assertStringContainsString('mode=test', (string) $result->redirectUrl);

        $recorded = $http->recorded();
        $this->assertSame('https://test-api.kashier.io/v3/payment/sessions', $recorded[0][0]->url());
        $this->assertSame('100.00', $recorded[0][0]->data()['amount']);
        $this->assertSame('MID-123-123', $recorded[0][0]->data()['merchantId']);
        $this->assertSame('kashier_secret_key', $recorded[0][0]->header('Authorization')[0]);
        $this->assertSame('kashier_api_key', $recorded[0][0]->header('api-key')[0]);
    }

    public function test_it_voids_an_order(): void
    {
        $http = $this->fakeHttp([
            'test-fep.kashier.io/*' => $this->response(['status' => 'SUCCESS']),
        ]);

        $result = $this->manager($http)->gateway('kashier')->void(VoidRequest::for('TX-9', 'ORD-9'));

        $this->assertSame(PaymentStatus::Canceled, $result->status);
        $this->assertTrue($result->isSuccessful());
        $this->assertSame('SUCCESS', $result->message);

        $recorded = $http->recorded();
        $this->assertSame('PUT', $recorded[0][0]->method());
        $this->assertSame('https://test-fep.kashier.io/v3/orders/ORD-9', $recorded[0][0]->url());
        $this->assertSame(['apiOperation' => 'VOID'], $recorded[0][0]->data());
        $this->assertSame('kashier_secret_key', $recorded[0][0]->header('Authorization')[0]);
    }

    public function test_it_asks_kashier_for_instapay_when_the_caller_wants_it(): void
    {
        $http = $this->fakeHttp([
            'test-api.kashier.io/*' => $this->response(['_id' => 'sess_2', 'sessionUrl' => 'https://payments.kashier.io/session/sess_2?mode=test']),
        ]);

        $this->manager($http)->gateway('kashier')->createPayment(
            PaymentRequest::for(50, 'ORDER-2', 'Instapay order', null, PaymentMethod::Instapay),
        );

        $this->assertSame('instapay', $http->recorded()[0][0]->data()['allowedMethods']);
    }
}
