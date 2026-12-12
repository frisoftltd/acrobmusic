<?php

declare(strict_types=1);

namespace App\Theory;

use UnexpectedValueException;

/** Whole and half steps between the tones of a scale formula, including the step back up to the octave. */
final class StepPattern
{
    /**
     * Semitone gaps between consecutive tones plus the gap from the last tone to the octave (12).
     * The gaps must all be positive and add up to 12.
     *
     * @return int[]
     */
    public static function gaps(string $formula): array
    {
        $semitones = array_map(static fn (Interval $i): int => $i->semitones(), Formula::parse($formula));
        $semitones[] = 12;

        $gaps = [];
        for ($i = 1, $n = count($semitones); $i < $n; $i++) {
            $gaps[] = $semitones[$i] - $semitones[$i - 1];
        }
        if (array_sum($gaps) !== 12 || $semitones[0] !== 0 || min($gaps) < 1) {
            throw new UnexpectedValueException("Formula \"{$formula}\" does not make a rising pattern that adds up to 12 semitones");
        }
        return $gaps;
    }

    /**
     * Names: 1 = H, 2 = W, 3 = W+H, anything else "{n} st".
     *
     * @return string[]
     */
    public static function names(string $formula): array
    {
        return array_map(static fn (int $g): string => match ($g) {
            1 => 'H',
            2 => 'W',
            3 => 'W+H',
            default => $g . ' st',
        }, self::gaps($formula));
    }
}
