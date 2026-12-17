<?php

namespace Tests\Unit;

use App\Support\Money;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_formats_cents_as_pesos(): void
    {
        $this->assertSame('$0.00', Money::format(0));
        $this->assertSame('$0.05', Money::format(5));
        $this->assertSame('$116.00', Money::format(11600));
        $this->assertSame('$1,234.56', Money::format(123456));
        $this->assertSame('-$1,234.56', Money::format(-123456));
    }
}
