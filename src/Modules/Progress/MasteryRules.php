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
}
