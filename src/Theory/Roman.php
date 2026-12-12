<?php

declare(strict_types=1);

namespace App\Theory;

use InvalidArgumentException;

/** Roman numerals for progression steps, derived from the step's degree and the chord's formula. */
final class Roman
{
    private const NUMERALS = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI', 7 => 'VII'];
    private const ACCIDENTALS = ['bb' => '♭♭', 'b' => '♭', '' => '', '#' => '♯', '##' => '♯♯'];

    /**
     * @param string $degree the step's root as an interval token above the tonic ("2", "b7", "#4")
     * @param string $chordFormula the chord's formula, e.g. "1 b3 5 b7"
     */
    public static function numeral(string $degree, string $chordFormula): string
    {
        $root = Interval::parse($degree);
        if ($root->degree > 7) {
            throw new InvalidArgumentException("A progression root must be degree 1 to 7, got \"{$degree}\"");
        }
        $numeral = self::NUMERALS[$root->degree];
        return self::ACCIDENTALS[$root->accidental] . (self::isMinorQuality($chordFormula) ? strtolower($numeral) : $numeral);
    }

    /** Lowercase when the formula has a b3 and no 3 (m7b5 and dim7 included). Sus chords stay uppercase. */
    public static function isMinorQuality(string $chordFormula): bool
    {
        $tokens = array_map(static fn (Interval $i): string => $i->token(), Formula::parse($chordFormula));
        return in_array('b3', $tokens, true) && !in_array('3', $tokens, true);
    }
}
