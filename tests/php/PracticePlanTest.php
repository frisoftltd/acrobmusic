<?php

declare(strict_types=1);

namespace Tests;

use App\Modules\Practice\PlanStreak;
use App\Modules\Practice\WeekPlan;
use App\Modules\Progress\MasteryRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The weekly shape of the plan, the plan streak and the practice mastery rule. */
final class PracticePlanTest extends TestCase
{
    private const PILLARS = ['soloing', 'harmony', 'scales_modes', 'fretboard', 'ear', 'styles'];

    public function testDaysAndMasks(): void
    {
        $this->assertSame([0, 2, 4], WeekPlan::days(WeekPlan::DEFAULT_MASK));
        $this->assertSame(0b1010101, WeekPlan::mask([0, 2, 4, 6]));
        $this->assertTrue(WeekPlan::validMask(0b0010101));
        $this->assertTrue(WeekPlan::validMask(0b0011111));
        $this->assertFalse(WeekPlan::validMask(0b0000011), 'two days');
        $this->assertFalse(WeekPlan::validMask(0b0111111), 'six days');
        $this->assertSame(5, WeekPlan::dayIndex('2026-12-12'), 'a Saturday');
        $this->assertSame('2026-12-07', WeekPlan::weekStart('2026-12-12'));
        $this->assertSame('2027-01-01', WeekPlan::addDays('2026-12-31', 1));
    }

    /** @return array<string,array{0:int,1:array<string,int>}> */
    public static function allocations(): array
    {
        return [
            '3 days' => [9, ['soloing' => 3, 'harmony' => 2, 'scales_modes' => 1, 'fretboard' => 1, 'ear' => 1, 'styles' => 1]],
            '4 days' => [12, ['soloing' => 4, 'harmony' => 3, 'scales_modes' => 2, 'fretboard' => 1, 'ear' => 1, 'styles' => 1]],
            '5 days' => [15, ['soloing' => 5, 'harmony' => 3, 'scales_modes' => 2, 'fretboard' => 2, 'ear' => 2, 'styles' => 1]],
        ];
    }

    /** @param array<string,int> $want */
    #[DataProvider('allocations')]
    public function testEveryPillarEveryWeekWeightedToSoloingThenHarmony(int $sessions, array $want): void
    {
        $got = WeekPlan::allocate($sessions, self::PILLARS);
        $this->assertSame($want, $got);
        $this->assertSame($sessions, array_sum($got));
    }

    public function testLayoutNeverRepeatsAPillarOnADayAndSoloingOpensTheDay(): void
    {
        foreach ([0b0010101, 0b0001111, 0b0011111, 0b1100001, 0b1010101] as $mask) {
            $layout = WeekPlan::layout($mask, self::PILLARS);
            $this->assertSame(WeekPlan::days($mask), array_keys($layout));
            foreach ($layout as $day => $slots) {
                $this->assertSame([1, 2, 3], array_keys($slots), "day {$day}");
                $this->assertSame(3, count(array_unique($slots)), "day {$day} repeats a pillar");
                $this->assertSame('soloing', $slots[1]);
            }
        }
        $this->assertSame(
            [0 => [1 => 'soloing', 2 => 'harmony', 3 => 'fretboard'], 2 => [1 => 'soloing', 2 => 'harmony', 3 => 'ear'], 4 => [1 => 'soloing', 2 => 'scales_modes', 3 => 'styles']],
            WeekPlan::layout(WeekPlan::DEFAULT_MASK, self::PILLARS)
        );
    }

    public function testRebalanceAtTheStartOfAWeekIsTheLayout(): void
    {
        foreach ([0b0010101, 0b0001111, 0b0011111, 0b1100001, 0b1010101, 0b0000011, 0b0000001, 0b1111111] as $mask) {
            $days = WeekPlan::days($mask);
            $target = WeekPlan::allocate(count($days) * 3, self::PILLARS);
            if (array_sum($target) === count($days) * 3) {
                $this->assertSame(WeekPlan::layout($mask, self::PILLARS), WeekPlan::rebalance($target, [], $days), "mask {$mask}");
            }
        }
    }

    public function testMissedDaysAreSharedOutOverTheDaysLeft(): void
    {
        $target = WeekPlan::allocate(9, self::PILLARS); // Mon, Wed, Fri
        // Monday missed: Wednesday and Friday give every pillar a turn before any gets a second.
        $plan = WeekPlan::rebalance($target, [], [2, 4]);
        $this->assertSame([2, 4], array_keys($plan));
        $all = array_merge(...array_values($plan));
        sort($all);
        $want = self::PILLARS;
        sort($want);
        $this->assertSame($want, $all);
        foreach ($plan as $day => $slots) {
            $this->assertSame([1, 2, 3], array_keys($slots));
            $this->assertCount(3, array_unique($slots), "day {$day} repeats a pillar");
        }
        $this->assertSame('soloing', $plan[2][1]);

        // Monday done, Wednesday missed: Friday takes the most owed, soloing and harmony first.
        $have = ['soloing' => 1, 'harmony' => 1, 'fretboard' => 1];
        $fri = WeekPlan::rebalance($target, $have, [4])[4];
        $this->assertSame([1 => 'scales_modes', 2 => 'ear', 3 => 'styles'], $fri);

        // Everything already done: an extra day goes to the pillars furthest behind their share.
        $done = $target;
        $extra = WeekPlan::rebalance($target, $done, [5])[5];
        $this->assertCount(3, array_unique($extra));
        $this->assertSame([], WeekPlan::rebalance($target, [], []));
        $this->assertSame([], WeekPlan::rebalance([], [], [1]));
    }

    public function testPlanStreakFollowsAWeekWithItsOwnDays(): void
    {
        $mwf = WeekPlan::DEFAULT_MASK;
        // Week of 7 Dec moved to Tue, Thu, Sat and all three done; Mon 14 not done yet.
        $weeks = ['2026-12-07' => 0b0101010];
        $done = ['2026-12-08', '2026-12-10', '2026-12-12'];
        $this->assertSame(3, PlanStreak::current($done, $mwf, '2026-12-14', 400, '2026-12-01', $weeks));
        $this->assertSame(0, PlanStreak::current($done, $mwf, '2026-12-14', 400, '2026-12-01'), 'without the change Fri 11 was missed');
        // A week off neither adds nor breaks.
        $this->assertSame(1, PlanStreak::current(['2026-12-04'], $mwf, '2026-12-14', 400, '2026-11-30', ['2026-12-07' => 0]));
    }

    public function testPlanStreakSkipsRestDays(): void
    {
        $mwf = WeekPlan::DEFAULT_MASK;
        // Saturday 12 Dec: Mon 7, Wed 9, Fri 11 done; rest days in between do not break it.
        $this->assertSame(3, PlanStreak::current(['2026-12-07', '2026-12-09', '2026-12-11'], $mwf, '2026-12-12'));
        // Wednesday missed: the streak is Friday alone.
        $this->assertSame(1, PlanStreak::current(['2026-12-07', '2026-12-11'], $mwf, '2026-12-12'));
        // Today (Friday) not done yet does not break it.
        $this->assertSame(2, PlanStreak::current(['2026-12-07', '2026-12-09'], $mwf, '2026-12-11'));
        // Practice on a rest day neither adds nor breaks.
        $this->assertSame(2, PlanStreak::current(['2026-12-07', '2026-12-08', '2026-12-09'], $mwf, '2026-12-10'));
        $this->assertSame(0, PlanStreak::current([], $mwf, '2026-12-12'));
        // Planned days before the plan was made do not break it.
        $this->assertSame(1, PlanStreak::current(['2026-12-11'], $mwf, '2026-12-12', 400, '2026-12-10'));
        $this->assertSame(1, PlanStreak::current(['2026-12-11'], $mwf, '2026-12-14', 400, '2026-12-10'), 'Monday not done yet');
    }

    public function testPracticeLiftsToPractisingOnlyWithThreeItemsOnTwoDays(): void
    {
        $this->assertSame(0, MasteryRules::afterPractice(0, 2, 2));
        $this->assertSame(1, MasteryRules::afterPractice(1, 5, 1));
        $this->assertSame(2, MasteryRules::afterPractice(0, 3, 2));
        $this->assertSame(2, MasteryRules::afterPractice(1, 3, 2));
        $this->assertSame(3, MasteryRules::afterPractice(3, 9, 9), 'never above 2 and never down');
        $this->assertSame(4, MasteryRules::afterPractice(4, 1, 1));
        $this->assertSame('2 more practice items on one more day', MasteryRules::toPractising(1, 1, 1));
        $this->assertSame('one more day', MasteryRules::toPractising(1, 4, 1));
        $this->assertNull(MasteryRules::toPractising(2, 0, 0));
    }
}
