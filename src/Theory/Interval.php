<?php

declare(strict_types=1);

namespace App\Theory;

use InvalidArgumentException;

/**
 * One interval token from a formula: an optional accidental (bb, b, #, ##) and a degree 1 to 13.
 * Examples: "1", "b3", "#11", "bb7", "13".
 */
final class Interval
{
    private const TOKEN = '/^(bb|b|##|#)?(1[0-3]|[1-9])$/D';

    /** Semitones above the root for degrees 1 to 7 of the major scale. */
    private const MAJOR_SCALE = [1 => 0, 2 => 2, 3 => 4, 4 => 5, 5 => 7, 6 => 9, 7 => 11];

    private const ACCIDENTAL_OFFSET = ['bb' => -2, 'b' => -1, '' => 0, '#' => 1, '##' => 2];

    private const PERFECT_DEGREES = [1, 4, 5, 8, 11, 12];

    private const PERFECT_QUALITY = [
        'bb' => 'doubly diminished', 'b' => 'diminished', '' => 'perfect',
        '#' => 'augmented', '##' => 'doubly augmented',
    ];

    private const MAJOR_QUALITY = [
        'bb' => 'diminished', 'b' => 'minor', '' => 'major',
        '#' => 'augmented', '##' => 'doubly augmented',
    ];

    private function __construct(
        public readonly string $accidental,
        public readonly int $degree
    ) {
    }

    public static function parse(string $token): self
    {
        if (preg_match(self::TOKEN, $token, $m) !== 1) {
            throw new InvalidArgumentException("Invalid interval token: \"{$token}\"");
        }
        return new self($m[1] ?? '', (int) $m[2]);
    }

    public function token(): string
    {
        return $this->accidental . $this->degree;
    }

    /** Semitones above the root: the major-scale value of the degree plus the accidental. */
    public function semitones(): int
    {
        $base = $this->degree <= 7
            ? self::MAJOR_SCALE[$this->degree]
            : self::MAJOR_SCALE[$this->degree - 7] + 12;
        return $base + self::ACCIDENTAL_OFFSET[$this->accidental];
    }

    /** "Root", "minor 3rd", "perfect 11th", "augmented 9th". */
    public function name(): string
    {
        if ($this->degree === 1 && $this->accidental === '') {
            return 'Root';
        }
        $table = in_array($this->degree, self::PERFECT_DEGREES, true) ? self::PERFECT_QUALITY : self::MAJOR_QUALITY;
        return $table[$this->accidental] . ' ' . self::ordinal($this->degree);
    }

    public static function ordinal(int $n): string
    {
        if ($n % 100 >= 11 && $n % 100 <= 13) {
            return $n . 'th';
        }
        return $n . match ($n % 10) {
            1 => 'st',
            2 => 'nd',
            3 => 'rd',
            default => 'th',
        };
    }
}
