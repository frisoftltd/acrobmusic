<?php

declare(strict_types=1);

namespace App\Modules\Progress;

/** Numbers derived from a pillar's skill levels. Pure functions, no database. */
final class MasteryStats
{
    /**
     * Counts of skills per level 0 to 4 (every level present).
     *
     * @param int[] $levels one level per skill
     * @return array<int,int>
     */
    public static function counts(array $levels): array
    {
        $counts = array_fill_keys(array_map(static fn (MasteryLevel $l): int => $l->value, MasteryLevel::cases()), 0);
        foreach ($levels as $level) {
            if (isset($counts[(int) $level])) {
                $counts[(int) $level]++;
            }
        }
        return $counts;
    }

    /** @param array<int,int> $counts level => number of skills */
    public static function total(array $counts): int
    {
        return array_sum($counts);
    }

    /** Skills at Proficient or above. @param array<int,int> $counts */
    public static function proficientPlus(array $counts): int
    {
        return ($counts[MasteryLevel::Proficient->value] ?? 0) + ($counts[MasteryLevel::Mastered->value] ?? 0);
    }

    /**
     * Mastery ring percentage: the sum of skill levels divided by (4 x skills). 0 when there are no skills.
     *
     * @param array<int,int> $counts level => number of skills
     */
    public static function ringPercent(array $counts): int
    {
        $total = self::total($counts);
        if ($total === 0) {
            return 0;
        }
        $sum = 0;
        foreach ($counts as $level => $n) {
            $sum += $level * $n;
        }
        return (int) round($sum / (4 * $total) * 100);
    }

    /**
     * Stacked-bar segments with x and width as percentages (strings with two decimals, for SVG attributes).
     *
     * @param array<int,int> $counts level => number of skills
     * @return array<int,array{level:int,label:string,count:int,x:string,width:string}>
     */
    public static function bar(array $counts): array
    {
        $total = self::total($counts);
        $x = 0.0;
        $out = [];
        foreach (MasteryLevel::cases() as $level) {
            $n = $counts[$level->value] ?? 0;
            $width = $total > 0 ? $n / $total * 100 : 0.0;
            $out[] = [
                'level' => $level->value,
                'label' => $level->label(),
                'count' => $n,
                'x' => sprintf('%.2F', $x),
                'width' => sprintf('%.2F', $width),
            ];
            $x += $width;
        }
        return $out;
    }
}
