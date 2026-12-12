<?php

declare(strict_types=1);

namespace App\Modules\Practice;

/**
 * Streak by the plan: consecutive planned practice days with at least one finished session.
 * Rest days neither break nor add to it, and nor do planned days before the plan was made. Today counts when done; an unfinished today does not break it yet.
 */
final class PlanStreak
{
    /**
     * @param string[] $doneDates Y-m-d dates (user's time zone) with a finished session
     */
    public static function current(array $doneDates, int $mask, string $today, int $maxDays = 400, ?string $planStart = null): int
    {
        if (!WeekPlan::validMask($mask)) {
            return 0;
        }
        $done = array_fill_keys($doneDates, true);
        $count = 0;
        for ($i = 0; $i < $maxDays; $i++) {
            $day = WeekPlan::addDays($today, -$i);
            if (!WeekPlan::isPlanDay($mask, $day)) {
                continue;
            }
            if (isset($done[$day])) {
                $count++;
            } elseif ($planStart !== null && $day < $planStart) {
                continue; // before the plan existed, only practice that happened counts
            } elseif ($i > 0) {
                break;
            }
        }
        return $count;
    }
}
