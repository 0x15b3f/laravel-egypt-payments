<?php

namespace EgyptPayments\Tests\Unit;

use EgyptPayments\Enums\PaymentStatus;
use EgyptPayments\Exceptions\InvalidSignatureException;
use EgyptPayments\Tests\TestCase;

class KashierHashTest extends TestCase
{
    /** Vector printed in https://developers.kashier.io/docs/direct-api/hashing */
    public function test_it_matches_the_documented_order_hash(): void
    {
        $this->config->set('egypt-payments.gateways.kashier.api_key', '11111');
        $gateway = $this->manager()->gateway('kashier');

        $this->assertSame(
            '606a8a1307d64caf4e2e9bb724738f115a8972c27eccb2a8acd9194c357e4bec',
            $gateway->orderHash('mid-0-1', '99', '20', 'EGP'),
        );
    }

    public function test_it_verifies_the_webhook_signature_over_sorted_keys(): void
    {
        $gateway = $this->manager()->gateway('kashier');

        $data = [
            'merchantOrderId' => '1642935044835',
            'kashierOrderId' => 'ORDER_ID',
            'transactionId' => 'TX-1',
            'status' => 'SUCCESS',
            'method' => 'card',
            'amount' => 11334,
            'currency' => 'EGP',
            'transactionResponseCode' => '00',
            'signatureKeys' => ['amount', 'currency', 'kashierOrderId', 'merchantOrderId', 'method', 'status', 'transactionId', 'transactionResponseCode'],
        ];

        $data['signature'] = $gateway->webhookSignature($data);

        $event = $gateway->parseWebhook(['event' => 'pay', 'data' => $data]);

        $this->assertSame(PaymentStatus::Paid, $event->status);
        $this->assertSame('1642935044835', $event->orderReference);
        $this->assertSame(1133400, $event->amountMinor);
    }

    public function test_it_rejects_a_tampered_webhook(): void
    {
        $gateway = $this->manager()->gateway('kashier');

        $this->expectException(InvalidSignatureException::class);

        $gateway->parseWebhook(['event' => 'pay', 'data' => [
            'merchantOrderId' => '1',
            'status' => 'SUCCESS',
            'amount' => 100,
            'signatureKeys' => ['amount', 'merchantOrderId', 'status'],
            'signature' => 'deadbeef',
        ]]);
    }
}
