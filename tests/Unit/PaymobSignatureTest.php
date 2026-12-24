<?php

namespace EgyptPayments\Tests\Unit;

use EgyptPayments\Enums\PaymentStatus;
use EgyptPayments\Exceptions\InvalidSignatureException;
use EgyptPayments\Tests\TestCase;

/**
 * The expected string is the one printed in Paymob's HMAC documentation:
 * https://developers.paymob.com/paymob-docs/developers/webhook-callbacks-and-hmac/hmac/hmac-transaction-callback
 */
class PaymobSignatureTest extends TestCase
{
    private function sampleCallback(): array
    {
        return [
            'type' => 'TRANSACTION',
            'obj' => [
                'id' => 192036465,
                'pending' => false,
                'amount_cents' => 100000,
                'success' => true,
                'is_auth' => false,
                'is_capture' => false,
                'is_standalone_payment' => true,
                'is_voided' => false,
                'is_refunded' => false,
                'is_3d_secure' => true,
                'integration_id' => 4097558,
                'has_parent_transaction' => false,
                'created_at' => '2024-06-13T11:33:44.592345',
                'currency' => 'EGP',
                'error_occured' => false,
                'owner' => 302852,
                'order' => ['id' => 217503754, 'merchant_order_id' => 'ORDER-1'],
                'source_data' => ['pan' => '2346', 'sub_type' => 'MasterCard', 'type' => 'card'],
            ],
        ];
    }

    public function test_it_builds_the_exact_string_from_paymobs_docs(): void
    {
        $gateway = $this->manager()->gateway('paymob');

        $this->assertSame(
            '1000002024-06-13T11:33:44.592345EGPfalsefalse1920364654097558truefalsefalsefalsetruefalse217503754302852false2346MasterCardcardtrue',
            $gateway->hmacPayload($this->sampleCallback()),
        );
    }

    public function test_it_accepts_a_callback_signed_with_the_hmac_secret(): void
    {
        $gateway = $this->manager()->gateway('paymob');
        $payload = $this->sampleCallback();
        $hmac = $gateway->webhookSignature($payload);

        $event = $gateway->parseWebhook($payload, [], ['hmac' => $hmac]);

        $this->assertTrue($event->verified);
        $this->assertSame(PaymentStatus::Paid, $event->status);
        $this->assertSame('ORDER-1', $event->orderReference);
        $this->assertSame(100000, $event->amountMinor);
    }

    public function test_it_rejects_a_callback_signed_with_another_secret(): void
    {
        $gateway = $this->manager()->gateway('paymob');

        $this->expectException(InvalidSignatureException::class);

        $gateway->parseWebhook($this->sampleCallback(), [], ['hmac' => str_repeat('a', 128)]);
    }
}
