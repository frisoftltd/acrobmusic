<?php

declare(strict_types=1);

namespace App\Theory;

/** What a tone does in a chord or scale. Used to colour interval chips. */
enum ToneRole: string
{
    case Root = 'root';
    case Third = 'third';
    case Fifth = 'fifth';
    case Seventh = 'seventh';
    case Sixth = 'sixth';
    case Extension = 'extension';
    case Suspension = 'suspension';
    case ColourTone = 'colour';

    /**
     * Degree 1 root; 3 third; 5 fifth; 7 seventh; 6 sixth; 9, 11 and 13 extension.
     * Degrees 2 and 4 are a suspension when the formula has no third (3 or b3), otherwise a colour tone.
     * Any other degree (8, 10, 12) is a colour tone.
     *
     * @param Interval[] $formula the whole formula the interval belongs to
     */
    public static function for(Interval $interval, array $formula): self
    {
        return match ($interval->degree) {
            1 => self::Root,
            3 => self::Third,
            5 => self::Fifth,
            7 => self::Seventh,
            6 => self::Sixth,
            9, 11, 13 => self::Extension,
            2, 4 => self::hasThird($formula) ? self::ColourTone : self::Suspension,
            default => self::ColourTone,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Root => 'root',
            self::Third => 'third',
            self::Fifth => 'fifth',
            self::Seventh => 'seventh',
            self::Sixth => 'sixth',
            self::Extension => 'extension',
            self::Suspension => 'suspension',
            self::ColourTone => 'colour tone',
        };
    }

    /** @param Interval[] $formula */
    private static function hasThird(array $formula): bool
    {
        foreach ($formula as $i) {
            if ($i->degree === 3) {
                return true;
            }
        }
        return false;
    }
}
