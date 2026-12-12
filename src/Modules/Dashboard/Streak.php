<?php

declare(strict_types=1);

namespace App\Modules\Dashboard;

use DateTimeImmutable;
use DateTimeZone;

final class Streak
{
    /**
     * Consecutive days with a done practice session, ending today.
     * With none today but one yesterday the streak is still alive and counts back from yesterday.
     * Otherwise 0.
     *
     * @param string[] $dates Y-m-d dates in the user's time zone (duplicates allowed)
     * @param string $today Y-m-d, today in the user's time zone
     */
    public static function current(array $dates, string $today): int
    {
        $set = array_fill_keys($dates, true);
        $day = new DateTimeImmutable($today, new DateTimeZone('UTC'));
        if (!isset($set[$day->format('Y-m-d')])) {
            $day = $day->modify('-1 day');
            if (!isset($set[$day->format('Y-m-d')])) {
                return 0;
            }
        }
        $count = 0;
        while (isset($set[$day->format('Y-m-d')])) {
            $count++;
            $day = $day->modify('-1 day');
        }
        return $count;
    }
}
