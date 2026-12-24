<?php

namespace EgyptPayments\Tests\Feature;

use EgyptPayments\Gateways\FakeGateway;
use EgyptPayments\Gateways\KashierGateway;
use EgyptPayments\Gateways\PaymobGateway;
use EgyptPayments\Tests\TestCase;

class ManagerTest extends TestCase
{
    public function test_it_resolves_every_bundled_driver(): void
    {
        $manager = $this->manager();

        $this->assertInstanceOf(PaymobGateway::class, $manager->gateway('paymob'));
        $this->assertInstanceOf(KashierGateway::class, $manager->gateway('kashier'));
        $this->assertInstanceOf(FakeGateway::class, $manager->gateway('fake'));
        $this->assertSame('paymob', $manager->getDefaultDriver());
    }

    public function test_it_reports_capabilities_honestly(): void
    {
        $geidea = $this->manager()->gateway('geidea')->capabilities();

        $this->assertTrue($geidea->hostedCheckout);
        $this->assertFalse($geidea->paymentRequest);
        $this->assertFalse($geidea->refund);
        $this->assertNotEmpty($geidea->notes);
    }

    public function test_an_unknown_gateway_throws(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->manager()->gateway('nope');
    }
}
