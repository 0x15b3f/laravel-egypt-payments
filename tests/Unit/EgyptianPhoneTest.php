<?php

namespace EgyptPayments\Tests\Unit;

use EgyptPayments\Support\EgyptianPhone;
use EgyptPayments\Tests\TestCase;

class EgyptianPhoneTest extends TestCase
{
    public function test_it_normalises_every_way_egyptians_write_a_mobile_number(): void
    {
        foreach (['01012345678', '1012345678', '201012345678', '+201012345678', '00201012345678', '0101 234 5678'] as $input) {
            $this->assertSame('+201012345678', EgyptianPhone::normalize($input), $input);
        }
    }

    public function test_it_validates_egyptian_mobile_prefixes(): void
    {
        $this->assertTrue(EgyptianPhone::isValid('01012345678'));
        $this->assertTrue(EgyptianPhone::isValid('01512345678'));
        $this->assertFalse(EgyptianPhone::isValid('03012345678'));
        $this->assertFalse(EgyptianPhone::isValid(null));
    }
}
