<?php

namespace Tests\Services;

use App\Services\MembershipYear;
use PHPUnit\Framework\TestCase;

class MembershipYearTest extends TestCase
{
    public function testOlderMembershipYears(): void
    {
        self::assertTrue(MembershipYear::isOlderThanOneYear('MY2024', 2026));
        self::assertTrue(MembershipYear::isOlderThanOneYear('MY2025', 2026));
        self::assertFalse(MembershipYear::isOlderThanOneYear('MY2026', 2026));
        self::assertFalse(MembershipYear::isOlderThanOneYear('MY2027', 2026));
        self::assertFalse(MembershipYear::isOlderThanOneYear('', 2026));
        self::assertFalse(MembershipYear::isOlderThanOneYear('MY2024 invalid', 2026));
        self::assertTrue(MembershipYear::isOlderThanOneYear(' my2024 ', 2026));
    }
}