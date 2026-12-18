<?php

namespace Tests\Unit;

use App\Support\Dates;
use PHPUnit\Framework\TestCase;

class DatesTest extends TestCase
{
    public function test_parses_a_valid_day(): void
    {
        $day = Dates::parseDay('2026-02-28', 'America/Mexico_City');

        $this->assertNotNull($day);
        $this->assertSame('2026-02-28', $day->toDateString());
    }

    public function test_rejects_overflowing_and_malformed_days(): void
    {
        $this->assertNull(Dates::parseDay('2026-02-30', 'America/Mexico_City'));
        $this->assertNull(Dates::parseDay('2026-2-3', 'America/Mexico_City'));
        $this->assertNull(Dates::parseDay('abc', 'America/Mexico_City'));
        $this->assertNull(Dates::parseDay(null, 'America/Mexico_City'));
    }
}
