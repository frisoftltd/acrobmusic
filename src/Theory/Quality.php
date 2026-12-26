<?php

declare(strict_types=1);

namespace App\Theory;

/**
 * Whether a chord or scale sounds major, minor or neither, read from its formula.
 * Major = natural 3 with a perfect 5; minor = b3 with a perfect 5. Everything else (diminished,
 * augmented, altered, suspended, symmetric) is "other", because calling it major or minor would mislead.
 */
enum Quality: string
{
    case Major = 'major';
    case Minor = 'minor';
    case Other = 'other';

    public static function of(string $formula): self
    {
        return self::explain($formula)['quality'];
    }

    /** @return array{quality:self,badge:string,why:string} */
    public static function explain(string $formula): array
    {
        $t = array_map(static fn (Interval $i): string => $i->token(), Formula::parse($formula));
        $has = static fn (string $token): bool => in_array($token, $t, true);

        if ($has('b2') && $has('#2') && $has('3') && $has('5')) {
            return ['quality' => self::Other, 'badge' => 'Neither major nor minor', 'why' => 'A symmetric scale that holds both the minor and the major 3rd, so it has no single major or minor sound.'];
        }
        if ($has('3') && $has('5')) {
            // The natural 3 wins over a b3 beside it: in the major blues the b3 is a passing note.
            $why = $has('b3')
                ? 'It rests on the natural 3rd, four frets above the root. The ♭3 is a passing note.'
                : 'Its 3rd is a natural 3, four frets above the root.';
            return ['quality' => self::Major, 'badge' => 'Major', 'why' => $why];
        }
        if ($has('b3') && $has('5')) {
            return ['quality' => self::Minor, 'badge' => 'Minor', 'why' => 'Its 3rd is a ♭3, three frets above the root.'];
        }
        if ($has('b3')) {
            return ['quality' => self::Other, 'badge' => 'Diminished', 'why' => 'It has a ♭3 like minor, but its 5th is flat too, so it is not a plain minor sound.'];
        }
        if ($has('3')) {
            return $has('#5')
                ? ['quality' => self::Other, 'badge' => 'Augmented', 'why' => 'It has a natural 3 like major, but its 5th is raised, so it is not a plain major sound.']
                : ['quality' => self::Other, 'badge' => 'Altered', 'why' => 'It has a natural 3 like major, but no natural 5th, so it is not a plain major sound.'];
        }
        return ['quality' => self::Other, 'badge' => 'Neither major nor minor', 'why' => 'It has no 3rd, the note that decides major or minor.'];
    }
}
