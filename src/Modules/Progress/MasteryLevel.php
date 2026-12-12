<?php

declare(strict_types=1);

namespace App\Modules\Progress;

/** Skill levels from docs/ARCHITECTURE.md. Lessons lift skills to Introduced and practice logs to Practising (MasteryRules); assessments do the rest. */
enum MasteryLevel: int
{
    case NotStarted = 0;
    case Introduced = 1;
    case Practising = 2;
    case Proficient = 3;
    case Mastered = 4;

    public const LADDER_NOTE = 'Self-ratings never lift a skill above level 2. Mastered skills come up for review after 30 days.';

    public function label(): string
    {
        return match ($this) {
            self::NotStarted => 'Not started',
            self::Introduced => 'Introduced',
            self::Practising => 'Practising',
            self::Proficient => 'Proficient',
            self::Mastered => 'Mastered',
        };
    }

    /** What earns this level. */
    public function rule(): string
    {
        return match ($this) {
            self::NotStarted => 'The default.',
            self::Introduced => 'Complete a lesson for the skill, with its self-assessment.',
            self::Practising => '3 or more practice items on 2 or more different days.',
            self::Proficient => 'Pass one mastery assessment.',
            self::Mastered => 'Pass a second time 7 or more days later, one of the two being applied (performance or challenge).',
        };
    }

    public function next(): ?self
    {
        return self::tryFrom($this->value + 1);
    }

    /**
     * The five steps of the ladder, with the user's current step marked.
     *
     * @return array<int,array{level:int,label:string,rule:string,state:string}>
     */
    public static function ladder(self $current): array
    {
        $steps = [];
        foreach (self::cases() as $level) {
            $steps[] = [
                'level' => $level->value,
                'label' => $level->label(),
                'rule' => $level->rule(),
                'state' => $level->value < $current->value ? 'done' : ($level === $current ? 'current' : 'todo'),
            ];
        }
        return $steps;
    }
}
