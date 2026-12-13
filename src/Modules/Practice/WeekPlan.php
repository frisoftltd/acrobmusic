<?php

declare(strict_types=1);

namespace App\Modules\Practice;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * The weekly shape of the plan. Pure functions, no database.
 *
 * A week has (days x sessions per day) sessions. Each session has one focus pillar for its main block.
 * Sessions are shared out between the six pillars by weight (soloing first, then harmony, as in the
 * design), every pillar getting at least one a week, and laid out so no pillar repeats on a day.
 */
final class WeekPlan
{
    public const DAY_NAMES = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
    public const DAY_SHORT = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    public const MIN_DAYS = 3;
    public const MAX_DAYS = 5;
    public const SESSIONS_PER_DAY = 3;
    public const SESSION_MINUTES = 30;
    /** Monday, Wednesday, Friday. */
    public const DEFAULT_MASK = 0b0010101;

    /** Share of the week's sessions by pillar code, in priority order. */
    public const WEIGHTS = [
        'soloing' => 0.30,
        'harmony' => 0.22,
        'scales_modes' => 0.16,
        'fretboard' => 0.12,
        'ear' => 0.10,
        'styles' => 0.10,
    ];

    /** @return int[] day indexes 0 (Monday) to 6 (Sunday) in the mask */
    public static function days(int $mask): array
    {
        $out = [];
        for ($d = 0; $d < 7; $d++) {
            if ($mask & (1 << $d)) {
                $out[] = $d;
            }
        }
        return $out;
    }

    /** @param int[] $days day indexes 0-6 */
    public static function mask(array $days): int
    {
        $m = 0;
        foreach ($days as $d) {
            $d = (int) $d;
            if ($d < 0 || $d > 6) {
                throw new InvalidArgumentException('A day is 0 (Monday) to 6 (Sunday)');
            }
            $m |= 1 << $d;
        }
        return $m;
    }

    public static function validMask(int $mask): bool
    {
        $n = count(self::days($mask));
        return $mask > 0 && $mask < 128 && $n >= self::MIN_DAYS && $n <= self::MAX_DAYS;
    }

    /**
     * Sessions per pillar for a week of $sessions sessions: at least one each, then the rest by the
     * largest remainder of weight x sessions. Ties go to the higher-priority pillar.
     *
     * @param string[] $pillars pillar codes, highest priority first
     * @return array<string,int>
     */
    public static function allocate(int $sessions, array $pillars): array
    {
        $pillars = array_values(array_filter($pillars, static fn (string $p): bool => isset(self::WEIGHTS[$p])));
        if ($pillars === []) {
            return [];
        }
        $total = array_sum(array_map(static fn (string $p): float => self::WEIGHTS[$p], $pillars));
        $counts = [];
        $rest = [];
        foreach ($pillars as $i => $p) {
            $quota = self::WEIGHTS[$p] / $total * $sessions;
            $counts[$p] = max(1, (int) floor($quota));
            $rest[$p] = [$quota - $counts[$p], -$i];
        }
        // With few sessions the minimum of one each can overshoot: take back from the lowest priority.
        for ($i = count($pillars) - 1; array_sum($counts) > $sessions && $i >= 0; $i--) {
            if ($counts[$pillars[$i]] > 1) {
                $counts[$pillars[$i]]--;
                $i++;
            }
        }
        uasort($rest, static fn (array $a, array $b): int => $b <=> $a);
        $order = array_keys($rest);
        for ($k = 0; array_sum($counts) < $sessions; $k++) {
            $counts[$order[$k % count($order)]]++;
        }
        return $counts;
    }

    /**
     * The focus pillar of each session: [day index => [slot 1..n => pillar code]].
     * Pillars go in priority order down the columns (session 1 of every day first), so a pillar with
     * no more sessions than there are days never repeats on a day, and soloing gets the first session.
     *
     * @param string[] $pillars pillar codes, highest priority first
     * @return array<int,array<int,string>>
     */
    public static function layout(int $mask, array $pillars, int $perDay = self::SESSIONS_PER_DAY): array
    {
        $days = self::days($mask);
        if ($days === []) {
            return [];
        }
        $counts = self::allocate(count($days) * $perDay, $pillars);
        $sequence = [];
        foreach ($counts as $p => $n) {
            for ($i = 0; $i < $n; $i++) {
                $sequence[] = $p;
            }
        }
        $out = [];
        foreach ($days as $d) {
            $out[$d] = [];
        }
        foreach ($sequence as $i => $p) {
            $out[$days[$i % count($days)]][intdiv($i, count($days)) + 1] = $p;
        }
        return $out;
    }

    /**
     * The focus of the sessions still to come this week, after what is already done or made.
     *
     * $target is the week's share (from allocate). $have counts the sessions per pillar that are done
     * this week or already made for today or later; a session missed on an earlier day is not in it,
     * so its pillar is still owed. The days left share out what is owed: every owed pillar gets a turn
     * before any pillar gets a second one, a pillar is never planned more often than there are days
     * left (so it never repeats on a day), and spare sessions go to the pillar furthest behind its share.
     * At the start of a week this gives exactly layout().
     *
     * @param array<string,int> $target pillar code => sessions this week, in priority order
     * @param array<string,int> $have pillar code => sessions done or made
     * @param int[] $days day indexes still to plan, in order
     * @return array<int,array<int,string>> day index => [slot 1..n => pillar code]
     */
    public static function rebalance(array $target, array $have, array $days, int $perDay = self::SESSIONS_PER_DAY): array
    {
        $days = array_values($days);
        $n = count($days);
        if ($n === 0 || $target === []) {
            return [];
        }
        $order = array_keys($target);
        $chosen = array_fill_keys($order, 0);
        for ($k = 0; $k < $n * $perDay; $k++) {
            $best = null;
            $bestScore = null;
            foreach ($order as $p) {
                if ($chosen[$p] >= $n) {
                    continue;
                }
                $t = max(1, $target[$p]);
                $owed = $target[$p] - ($have[$p] ?? 0) - $chosen[$p];
                // Owed pillars first, the most owed (as a share of its target) first; then the one furthest behind.
                $score = $owed > 0 ? [1, $owed / $t] : [0, -((($have[$p] ?? 0) + $chosen[$p]) / $t)];
                if ($bestScore === null || $score > $bestScore) {
                    $best = $p;
                    $bestScore = $score;
                }
            }
            if ($best === null) {
                break;
            }
            $chosen[$best]++;
        }
        $sequence = [];
        foreach ($order as $p) {
            for ($i = 0; $i < $chosen[$p]; $i++) {
                $sequence[] = $p;
            }
        }
        $out = array_fill_keys($days, []);
        foreach ($sequence as $i => $p) {
            $out[$days[$i % $n]][intdiv($i, $n) + 1] = $p;
        }
        return $out;
    }

    /** Day index 0 (Monday) to 6 (Sunday) of a Y-m-d date. */
    public static function dayIndex(string $ymd): int
    {
        return (int) self::date($ymd)->format('N') - 1;
    }

    /** Monday of the week holding a Y-m-d date. */
    public static function weekStart(string $ymd): string
    {
        return self::date($ymd)->modify('-' . self::dayIndex($ymd) . ' days')->format('Y-m-d');
    }

    public static function addDays(string $ymd, int $n): string
    {
        return self::date($ymd)->modify(($n >= 0 ? '+' : '') . $n . ' days')->format('Y-m-d');
    }

    public static function isPlanDay(int $mask, string $ymd): bool
    {
        return ($mask & (1 << self::dayIndex($ymd))) !== 0;
    }

    private static function date(string $ymd): DateTimeImmutable
    {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $ymd, new DateTimeZone('UTC'));
        if ($d === false || $d->format('Y-m-d') !== $ymd) {
            throw new InvalidArgumentException("Not a date: {$ymd}");
        }
        return $d;
    }
}
