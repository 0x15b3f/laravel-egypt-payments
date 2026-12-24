<?php

namespace EgyptPayments\Tests\Unit;

use EgyptPayments\Exceptions\PaymentException;
use EgyptPayments\Support\Amount;
use EgyptPayments\Tests\TestCase;

class AmountTest extends TestCase
{
    public function test_it_converts_pounds_to_piasters(): void
    {
        $this->assertSame(12345, Amount::toMinor(123.45));
        $this->assertSame(10000, Amount::toMinor('100'));
        $this->assertSame(99, Amount::toMinor(0.99));
    }

    public function test_it_formats_for_gateways_that_want_two_decimals(): void
    {
        $this->assertSame('123.45', Amount::format(12345));
        $this->assertSame('100.00', Amount::format(10000));
        $this->assertSame('0.05', Amount::format(5));
    }

    public function test_it_refuses_zero_amounts(): void
    {
        $this->expectException(PaymentException::class);

        Amount::assertPositive(0);
    }
}
