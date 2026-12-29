<?php

namespace EgyptPayments\Tests\Feature;

use EgyptPayments\Data\Customer;
use EgyptPayments\Data\PaymentRequest;
use EgyptPayments\Data\RefundRequest;
use EgyptPayments\Data\VoidRequest;
use EgyptPayments\Enums\PaymentStatus;
use EgyptPayments\Tests\TestCase;

class PaymobGatewayTest extends TestCase
{
    private function request(): PaymentRequest
    {
        return PaymentRequest::for(
            amount: 100,
            orderReference: 'ORDER-9',
            description: 'Tera guide subscription',
            customer: Customer::make('Ismail Mohamed', 'ismail@example.com', '01012345678'),
            returnUrl: 'https://example.com/return',
            webhookUrl: 'https://example.com/webhook/paymob',
        );
    }

    public function test_it_creates_an_intention_and_returns_the_unified_checkout_url(): void
    {
        $http = $this->fakeHttp([
            'accept.paymob.com/*' => $this->response(['id' => 555, 'client_secret' => 'cs_test_123']),
        ]);

        $result = $this->manager($http)->gateway('paymob')->createPayment($this->request());

        $this->assertSame(PaymentStatus::Pending, $result->status);
        $this->assertSame('555', $result->reference);
        $this->assertStringStartsWith('https://eg.checkout.paymob.com/?publicKey=pk_test_paymob&clientSecret=cs_test_123', (string) $result->redirectUrl);

        $recorded = $http->recorded();
        $this->assertCount(1, $recorded);
        $this->assertSame('https://accept.paymob.com/v1/intention/', $recorded[0][0]->url());
        $this->assertSame('Token sk_test_paymob', $recorded[0][0]->header('Authorization')[0]);
        $this->assertSame(10000, $recorded[0][0]->data()['amount']);
        $this->assertSame('+201012345678', $recorded[0][0]->data()['billing_data']['phone_number']);
        $this->assertSame([123456], $recorded[0][0]->data()['payment_methods']);
    }

    public function test_it_returns_a_sendable_link_for_a_payment_request(): void
    {
        $http = $this->fakeHttp([
            'accept.paymob.com/*' => $this->response(['id' => 556, 'client_secret' => 'cs_test_456']),
        ]);

        $result = $this->manager($http)->gateway('paymob')->createPaymentRequest($this->request());

        $this->assertStringContainsString('clientSecret=cs_test_456', (string) $result->redirectUrl);
    }

    public function test_it_refunds_a_transaction(): void
    {
        $http = $this->fakeHttp([
            'accept.paymob.com/*' => $this->response(['id' => 9, 'amount_cents' => 5000]),
        ]);

        $result = $this->manager($http)->gateway('paymob')->refund(RefundRequest::partial('777', 5000));

        $this->assertSame(PaymentStatus::PartiallyRefunded, $result->status);
        $this->assertSame(5000, $result->amountMinor);

        $recorded = $http->recorded();
        $this->assertSame('https://accept.paymob.com/api/acceptance/void_refund/refund', $recorded[0][0]->url());
        $this->assertSame('5000', $recorded[0][0]->data()['amount_cents']);
    }

    public function test_it_voids_a_transaction(): void
    {
        $http = $this->fakeHttp([
            'accept.paymob.com/*' => $this->response(['id' => 901, 'is_voided' => true, 'success' => true]),
        ]);

        $result = $this->manager($http)->gateway('paymob')->void(VoidRequest::for('777'));

        $this->assertSame(PaymentStatus::Canceled, $result->status);
        $this->assertTrue($result->isSuccessful());
        $this->assertSame('777', $result->transactionId);

        $recorded = $http->recorded();
        $this->assertSame('https://accept.paymob.com/api/acceptance/void_refund/void', $recorded[0][0]->url());
        $this->assertSame('Token sk_test_paymob', $recorded[0][0]->header('Authorization')[0]);
        $this->assertSame(['transaction_id' => '777'], $recorded[0][0]->data());
    }

    public function test_it_maps_a_declined_transaction(): void
    {
        $http = $this->fakeHttp([
            'accept.paymob.com/*' => $this->response(['id' => 778, 'success' => false, 'pending' => false, 'amount_cents' => 10000]),
        ]);

        $result = $this->manager($http)->gateway('paymob')->fetch('778');

        $this->assertSame(PaymentStatus::Failed, $result->status);
    }
}
