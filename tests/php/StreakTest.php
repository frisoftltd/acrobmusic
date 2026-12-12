<?php

declare(strict_types=1);

namespace Tests;

use App\Modules\Dashboard\Streak;
use PHPUnit\Framework\TestCase;

final class StreakTest extends TestCase
{
    private const TODAY = '2026-12-12';

    public function testNoSessionsIsZero(): void
    {
        $this->assertSame(0, Streak::current([], self::TODAY));
    }

    public function testTodayOnlyIsOne(): void
    {
        $this->assertSame(1, Streak::current(['2026-12-12'], self::TODAY));
    }

    public function testYesterdayKeepsTheStreakAlive(): void
    {
        $this->assertSame(2, Streak::current(['2026-12-11', '2026-12-10'], self::TODAY));
    }

    public function testNothingTodayOrYesterdayIsZero(): void
    {
        $this->assertSame(0, Streak::current(['2026-12-10', '2026-12-09'], self::TODAY));
    }

    public function testGapBreaksTheRun(): void
    {
        $this->assertSame(2, Streak::current(['2026-12-12', '2026-12-11', '2026-12-09', '2026-12-08'], self::TODAY));
    }

    public function testLongRunAcrossMonthAndYearBoundary(): void
    {
        $dates = [];
        for ($i = 0; $i < 45; $i++) {
            $dates[] = (new \DateTimeImmutable('2026-12-12'))->modify("-{$i} days")->format('Y-m-d');
        }
        $this->assertSame(45, Streak::current($dates, self::TODAY));
        $this->assertSame(45, Streak::current($dates, '2026-12-12'));
        $this->assertSame(3, Streak::current(['2026-01-02', '2026-01-01', '2025-12-31'], '2026-01-02'));
    }

    public function testDuplicateDatesCountOnce(): void
    {
        $this->assertSame(2, Streak::current(['2026-12-12', '2026-12-12', '2026-12-11', '2026-12-11'], self::TODAY));
    }

    public function testDatesInTheFutureAreIgnored(): void
    {
        $this->assertSame(0, Streak::current(['2026-12-13'], self::TODAY));
    }
}
