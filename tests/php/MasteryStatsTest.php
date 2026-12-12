<?php

declare(strict_types=1);

namespace Tests;

use App\Modules\Progress\MasteryLevel;
use App\Modules\Progress\MasteryStats;
use PHPUnit\Framework\TestCase;

final class MasteryStatsTest extends TestCase
{
    public function testCountsHaveEveryLevel(): void
    {
        $this->assertSame([0 => 2, 1 => 0, 2 => 1, 3 => 0, 4 => 1], MasteryStats::counts([0, 0, 2, 4]));
        $this->assertSame([0 => 0, 1 => 0, 2 => 0, 3 => 0, 4 => 0], MasteryStats::counts([]));
    }

    public function testRingIsZeroWithNoSkillsAndNeverDividesByZero(): void
    {
        $this->assertSame(0, MasteryStats::ringPercent(MasteryStats::counts([])));
        $this->assertSame(0, MasteryStats::ringPercent([]));
    }

    public function testRingIsTheSumOfLevelsOverFourTimesSkills(): void
    {
        $this->assertSame(0, MasteryStats::ringPercent(MasteryStats::counts([0, 0, 0])));
        $this->assertSame(100, MasteryStats::ringPercent(MasteryStats::counts([4, 4])));
        $this->assertSame(50, MasteryStats::ringPercent(MasteryStats::counts([2, 2])));
        $this->assertSame(25, MasteryStats::ringPercent(MasteryStats::counts([1, 1, 1])));
        // (0 + 1 + 3 + 4) / (4 * 4) = 0.5
        $this->assertSame(50, MasteryStats::ringPercent(MasteryStats::counts([0, 1, 3, 4])));
        // (1 + 0 + 0) / 12 = 8.33 percent, rounded
        $this->assertSame(8, MasteryStats::ringPercent(MasteryStats::counts([1, 0, 0])));
    }

    public function testProficientPlusCountsLevelsThreeAndFour(): void
    {
        $this->assertSame(3, MasteryStats::proficientPlus(MasteryStats::counts([0, 2, 3, 3, 4])));
        $this->assertSame(0, MasteryStats::proficientPlus(MasteryStats::counts([])));
    }

    public function testBarSegmentsAreContiguousAndFillTheBar(): void
    {
        $bar = MasteryStats::bar([0 => 6, 1 => 0, 2 => 0, 3 => 3, 4 => 1]);
        $this->assertSame(['0.00', '60.00', '60.00', '60.00', '90.00'], array_column($bar, 'x'));
        $this->assertSame(['60.00', '0.00', '0.00', '30.00', '10.00'], array_column($bar, 'width'));
        $this->assertSame(['Not started', 'Introduced', 'Practising', 'Proficient', 'Mastered'], array_column($bar, 'label'));
        foreach (MasteryStats::bar([]) as $seg) {
            $this->assertSame('0.00', $seg['width']);
        }
    }

    public function testLadderMarksTheCurrentStep(): void
    {
        $ladder = MasteryLevel::ladder(MasteryLevel::Practising);
        $this->assertSame(['done', 'done', 'current', 'todo', 'todo'], array_column($ladder, 'state'));
        $this->assertSame('Pass one mastery assessment.', $ladder[3]['rule']);
        $this->assertSame(
            'Pass a second time 7 or more days later, one of the two being applied (performance or challenge).',
            $ladder[4]['rule']
        );
        $this->assertSame(['current', 'todo', 'todo', 'todo', 'todo'], array_column(MasteryLevel::ladder(MasteryLevel::NotStarted), 'state'));
        $this->assertNull(MasteryLevel::Mastered->next());
        $this->assertSame(MasteryLevel::Introduced, MasteryLevel::NotStarted->next());
    }
}
