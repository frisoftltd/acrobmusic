<?php

declare(strict_types=1);

namespace App\Modules\Progress;

/**
 * How practice evidence changes a skill's level (docs/ARCHITECTURE.md, "Practice, progress and mastery").
 * Practice alone lifts a skill to Practising at most: 3 or more completed practice items on 2 or more
 * different days. Higher levels need passed assessments, so practice never lowers or raises past 2.
 */
final class MasteryRules
{
    public const PRACTICE_ITEMS = 3;
    public const PRACTICE_DAYS = 2;
    public const MASTERY_GAP_DAYS = 7;
    public const REVIEW_DAYS = 30;

    public static function afterPractice(int $level, int $items, int $days): int
    {
        if ($level < MasteryLevel::Practising->value && $items >= self::PRACTICE_ITEMS && $days >= self::PRACTICE_DAYS) {
            return MasteryLevel::Practising->value;
        }
        return $level;
    }

    /** What is still needed for Practising, in words; null when the skill is there already. */
    public static function toPractising(int $level, int $items, int $days): ?string
    {
        if ($level >= MasteryLevel::Practising->value) {
            return null;
        }
        $needItems = max(0, self::PRACTICE_ITEMS - $items);
        $needDays = max(0, self::PRACTICE_DAYS - $days);
        $parts = [];
        if ($needItems > 0) {
            $parts[] = $needItems . ' more practice ' . ($needItems === 1 ? 'item' : 'items');
        }
        if ($needDays > 0) {
            $parts[] = $needDays === 1 ? 'one more day' : $needDays . ' more days';
        }
        return $parts === [] ? null : implode(' on ', $parts);
    }

    /**
     * A skill's level from its assessment history (docs/ARCHITECTURE.md): one pass makes it Proficient; a pass
     * 7 or more days after an earlier pass, one of the two applied (a playing check), makes it Mastered and
     * sets a review 30 days later. Every later pass moves the review 30 days on. A failed attempt while
     * Mastered is a failed review: the skill drops to Proficient and needs two new passes to be Mastered again.
     * The level never drops below what lessons and practice gave it ($baseLevel, at most Practising).
     *
     * @param array<int,array{at:string,passed:bool,applied:bool}> $attempts finished attempts, oldest first (UTC "Y-m-d H:i:s")
     * @return array{level:int,first_passed_at:?string,last_passed_at:?string,mastered_at:?string,next_review_at:?string}
     */
    public static function afterAssessments(int $baseLevel, array $attempts): array
    {
        $r = self::replay($attempts);
        unset($r['passes']);
        $r['level'] = max(min($baseLevel, MasteryLevel::Practising->value), $r['level']);
        return $r;
    }

    /**
     * What the assessments still need for the next level:
     *   kind "proficient" (any pass), "mastered" (any pass on or after `after`), "applied" (a playing check
     *   on or after `after`), "review" (a review is due: any pass), or "none" (Mastered, nothing due).
     *
     * @param array<int,array{at:string,passed:bool,applied:bool}> $attempts finished attempts, oldest first
     * @return array{kind:string,after:?string} after is a UTC date (Y-m-d) or null
     */
    public static function nextStep(int $level, array $attempts, string $todayUtc): array
    {
        $r = self::replay($attempts);
        if ($level >= MasteryLevel::Mastered->value && $r['level'] === MasteryLevel::Mastered->value) {
            return $r['next_review_at'] !== null && $r['next_review_at'] <= $todayUtc
                ? ['kind' => 'review', 'after' => null]
                : ['kind' => 'none', 'after' => null];
        }
        if ($r['passes'] === [] && $r['level'] < MasteryLevel::Proficient->value) {
            return ['kind' => 'proficient', 'after' => null];
        }
        if ($r['passes'] === []) {
            return ['kind' => 'mastered', 'after' => null];
        }
        $first = $r['passes'][0];
        $applied = false;
        foreach ($r['passes'] as $p) {
            $applied = $applied || $p['applied'];
        }
        return ['kind' => $applied ? 'mastered' : 'applied', 'after' => gmdate('Y-m-d', $first['t'] + self::MASTERY_GAP_DAYS * 86400)];
    }

    /**
     * @param array<int,array{at:string,passed:bool,applied:bool}> $attempts
     * @return array{level:int,first_passed_at:?string,last_passed_at:?string,mastered_at:?string,next_review_at:?string,passes:array<int,array{t:int,applied:bool}>}
     */
    private static function replay(array $attempts): array
    {
        $level = 0;
        $passes = [];
        $first = $last = $mastered = $review = null;
        foreach ($attempts as $a) {
            $at = (string) $a['at'];
            $t = (int) strtotime($at . ' UTC');
            if (!$a['passed']) {
                if ($level === MasteryLevel::Mastered->value) {
                    $level = MasteryLevel::Proficient->value;
                    $mastered = $review = null;
                    $passes = [];
                }
                continue;
            }
            $first ??= $at;
            $last = $at;
            if ($level === MasteryLevel::Mastered->value) {
                $review = gmdate('Y-m-d', $t + self::REVIEW_DAYS * 86400);
                continue;
            }
            $level = MasteryLevel::Proficient->value;
            foreach ($passes as $p) {
                if ($t - $p['t'] >= self::MASTERY_GAP_DAYS * 86400 && ($p['applied'] || $a['applied'])) {
                    $level = MasteryLevel::Mastered->value;
                    $mastered = $at;
                    $review = gmdate('Y-m-d', $t + self::REVIEW_DAYS * 86400);
                    break;
                }
            }
            $passes[] = ['t' => $t, 'applied' => (bool) $a['applied']];
        }
        return [
            'level' => $level, 'first_passed_at' => $first, 'last_passed_at' => $last, 'mastered_at' => $mastered,
            'next_review_at' => $review, 'passes' => $level === MasteryLevel::Mastered->value ? [] : $passes,
        ];
    }
}
