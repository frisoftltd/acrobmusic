<?php

declare(strict_types=1);

namespace App\Modules\Assessments;

use App\Theory\Formula;
use App\Theory\Interval;
use App\Theory\Pitch;

/** Display helpers for question text: ♭ and ♯ in note names, chord symbols and formulas. */
final class Fmt
{
    public static function note(string $note): string
    {
        return Pitch::display($note);
    }

    /** @param string[] $notes */
    public static function notes(array $notes): string
    {
        return implode(' ', array_map([Pitch::class, 'display'], $notes));
    }

    public static function chord(string $root, string $symbol): string
    {
        return Pitch::display($root) . Pitch::display($symbol);
    }

    public static function formula(string $formula): string
    {
        return implode(' ', array_map(static fn (Interval $i): string => Pitch::display($i->token()), Formula::parse($formula)));
    }

    /** "♭3 (minor 3rd)". */
    public static function token(string $token): string
    {
        return Pitch::display($token) . ' (' . Interval::parse($token)->name() . ')';
    }

    /** A pitch class with no key context: "E", or "F♯ / G♭" for a black key. */
    public static function pitchClass(int $pc): string
    {
        $sharp = Pitch::pcName($pc, false);
        $flat = Pitch::pcName($pc, true);
        return $sharp === $flat ? $sharp : Pitch::display($sharp) . ' / ' . Pitch::display($flat);
    }

    public static function string(int $string): string
    {
        return 'string ' . $string . ' (' . [1 => 'high E', 2 => 'B', 3 => 'G', 4 => 'D', 5 => 'A', 6 => 'low E'][$string] . ')';
    }

    public static function spot(int $string, int $fret): string
    {
        return 'string ' . $string . ', fret ' . $fret;
    }
}
