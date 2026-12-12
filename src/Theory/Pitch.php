<?php

declare(strict_types=1);

namespace App\Theory;

use InvalidArgumentException;

/**
 * Note names, pitch classes, octaves and frequencies. Twin of public/assets/js/theory/pitch.js.
 * A note name is a letter A to G with an optional bb, b, # or ##.
 */
final class Pitch
{
    public const LETTERS = ['C', 'D', 'E', 'F', 'G', 'A', 'B'];
    private const NATURAL_PC = [0, 2, 4, 5, 7, 9, 11];
    private const ACC = ['bb' => -2, 'b' => -1, '' => 0, '#' => 1, '##' => 2];

    /** The 17 root spellings offered in the app. */
    public const ROOTS = ['C', 'C#', 'Db', 'D', 'D#', 'Eb', 'E', 'F', 'F#', 'Gb', 'G', 'G#', 'Ab', 'A', 'A#', 'Bb', 'B'];

    /** The other spelling of each black-key root. */
    public const ENHARMONIC = [
        'C#' => 'Db', 'Db' => 'C#', 'D#' => 'Eb', 'Eb' => 'D#', 'F#' => 'Gb',
        'Gb' => 'F#', 'G#' => 'Ab', 'Ab' => 'G#', 'A#' => 'Bb', 'Bb' => 'A#',
    ];

    private const SHARP_NAMES = ['C', 'C#', 'D', 'D#', 'E', 'F', 'F#', 'G', 'G#', 'A', 'A#', 'B'];
    private const FLAT_NAMES = ['C', 'Db', 'D', 'Eb', 'E', 'F', 'Gb', 'G', 'Ab', 'A', 'Bb', 'B'];

    public static function mod12(int $n): int
    {
        return (($n % 12) + 12) % 12;
    }

    /** @return array{letter:int,accidental:int,pc:int} */
    public static function parse(string $name): array
    {
        if (preg_match('/^([A-G])(bb|b|##|#)?$/D', $name, $m) !== 1) {
            throw new InvalidArgumentException("Invalid note name: \"{$name}\"");
        }
        $letter = (int) array_search($m[1], self::LETTERS, true);
        $accidental = self::ACC[$m[2] ?? ''];
        return ['letter' => $letter, 'accidental' => $accidental, 'pc' => self::mod12(self::NATURAL_PC[$letter] + $accidental)];
    }

    public static function name(int $letter, int $accidental): string
    {
        if ($accidental < -2 || $accidental > 2) {
            throw new InvalidArgumentException('Accidental out of range');
        }
        return self::LETTERS[$letter] . ($accidental > 0 ? str_repeat('#', $accidental) : str_repeat('b', -$accidental));
    }

    public static function naturalPc(int $letter): int
    {
        return self::NATURAL_PC[$letter];
    }

    /** Name for a pitch class with no musical context. */
    public static function pcName(int $pc, bool $preferFlats): string
    {
        return ($preferFlats ? self::FLAT_NAMES : self::SHARP_NAMES)[self::mod12($pc)];
    }

    /** Scientific pitch name; the octave follows the letter (MIDI 60 spelled B# is "B#3"). */
    public static function octaveName(int $midi, string $note): string
    {
        $n = self::parse($note);
        if (self::mod12($midi) !== $n['pc']) {
            throw new InvalidArgumentException("{$note} is not MIDI {$midi}");
        }
        return $note . ((int) floor(($midi - $n['accidental']) / 12) - 1);
    }

    public static function frequency(int $midi): float
    {
        return 440.0 * 2 ** (($midi - 69) / 12);
    }

    /**
     * For display: note names ("F##" -> "F♯♯", "Bb3" -> "B♭3"), interval tokens ("b3" -> "♭3") and
     * chord symbols or labels ("m7b5" -> "m7♭5", "Dorian b2" -> "Dorian ♭2"). Words keep their b ("Major blues").
     */
    public static function display(string $text): string
    {
        if (preg_match('/^([A-G])(bb|b|##|#)?(\d*)$/D', $text, $m) === 1) {
            return $m[1] . str_replace(['#', 'b'], ['♯', '♭'], $m[2] ?? '') . ($m[3] ?? '');
        }
        return (string) preg_replace('/b(?=b?\d)/', '♭', str_replace('#', '♯', $text));
    }
}
