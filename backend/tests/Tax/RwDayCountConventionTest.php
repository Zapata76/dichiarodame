<?php

declare(strict_types=1);

/**
 * Purpose: Locks inclusive RW day counts at year and leap-year boundaries.
 * Boundaries:
 * - Exercises calendar arithmetic only.
 */

namespace DichiaroDaMe\Tests\Tax;

use DichiaroDaMe\Tax\Italy\Y2025\RwDayCountConvention;
use PHPUnit\Framework\TestCase;

final class RwDayCountConventionTest extends TestCase
{
    public function testLeapAndBoundaryDates(): void
    {
        $days = new RwDayCountConvention();

        self::assertSame(365, $days->yearDays('2025'));
        self::assertSame(366, $days->yearDays('2024'));
        self::assertSame(1, $days->days('2025-12-31', '2025-12-31', '2025'));
        self::assertSame(2, $days->days('2024-02-28', '2024-02-29', '2024'));
        self::assertSame(365, $days->days('2025-01-01', '2025-12-31', '2025'));
    }
}
