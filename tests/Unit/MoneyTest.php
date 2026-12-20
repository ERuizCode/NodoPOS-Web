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

    public function test_formats_cents_as_plain_decimal(): void
    {
        $this->assertSame('0.00', Money::decimal(0));
        $this->assertSame('12.50', Money::decimal(1250));
        $this->assertSame('-1.05', Money::decimal(-105));
    }

    public function test_converts_decimals_to_cents(): void
    {
        $this->assertSame(1250, Money::toCents('12.50'));
        $this->assertSame(10, Money::toCents('0.1'));
        $this->assertSame((int) round(10.005 * 100), Money::toCents('10.005'));
        $this->assertSame(0, Money::toCents(0));
    }

    public function test_converts_decimals_to_thousandths(): void
    {
        $this->assertSame(1500, Money::toThousandths('1.5'));
        $this->assertSame(1, Money::toThousandths('0.001'));
    }
}
