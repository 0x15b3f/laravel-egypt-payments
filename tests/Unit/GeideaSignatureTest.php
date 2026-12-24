<?php

namespace EgyptPayments\Tests\Unit;

use EgyptPayments\Tests\TestCase;

/**
 * Signature rule from https://docs.geidea.net/docs/geidea-checkout-v2:
 * base64(HMAC-SHA256(publicKey + amount(2dp) + currency + merchantReferenceId + timestamp, apiPassword)).
 */
class GeideaSignatureTest extends TestCase
{
    public function test_it_signs_the_documented_concatenation(): void
    {
        $gateway = $this->manager()->gateway('geidea');

        $expected = base64_encode(hash_hmac(
            'sha256',
            'geidea_public_key1850.00EGPorder-1232024-02-21T05:16:48.000Z',
            'geidea_api_password',
            true,
        ));

        $this->assertSame(
            $expected,
            $gateway->signature('geidea_public_key', '1850', 'EGP', 'order-123', '2024-02-21T05:16:48.000Z'),
        );
    }
}
