<?php

declare(strict_types=1);

namespace App\Modules\Progress;

/** Skill levels from docs/ARCHITECTURE.md. The dashboard only reads them. */
enum MasteryLevel: int
{
    case NotStarted = 0;
    case Introduced = 1;
    case Practising = 2;
    case Proficient = 3;
    case Mastered = 4;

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
}
