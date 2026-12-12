<?php

declare(strict_types=1);

namespace App\Theory;

use InvalidArgumentException;

/**
 * Chords in a key: progression steps spelled in a key and the diatonic chords of a scale.
 * Twin of public/assets/js/theory/harmony.js.
 */
final class Harmony
{
    /** The note a degree token names in a key: ("Bb", "2") => "C", ("C", "b7") => "Bb". */
    public static function degreeNote(string $key, string $degree): string
    {
        return Speller::spell($key, '1 ' . $degree)[1]['note'];
    }

    /**
     * A progression spelled in a key.
     *
     * @param array<int,array{deg:string,q:string,beats:int|string}> $steps
     * @param array<string,array{formula:string,symbol:string}> $chordTypes by code
     * @return array<int,array{deg:string,q:string,beats:int,root:string,symbol:string,notes:string[],roman:string}>
     */
    public static function realize(string $key, array $steps, array $chordTypes): array
    {
        $out = [];
        foreach ($steps as $s) {
            $type = $chordTypes[(string) $s['q']] ?? null;
            if ($type === null) {
                throw new InvalidArgumentException("Unknown chord type {$s['q']}");
            }
            $root = self::degreeNote($key, (string) $s['deg']);
            $out[] = [
                'deg' => (string) $s['deg'], 'q' => (string) $s['q'], 'beats' => (int) $s['beats'], 'root' => $root,
                'symbol' => $root . $type['symbol'], 'notes' => Speller::notes($root, (string) $type['formula']),
                'roman' => Roman::numeral((string) $s['deg'], (string) $type['formula']),
            ];
        }
        return $out;
    }

    /**
     * Double sharps and flats in a progression spelled in a key; PHP_INT_MAX when it cannot be spelled.
     *
     * @param array<int,array{deg:string,q:string,beats:int|string}> $steps
     * @param array<string,array{formula:string,symbol:string}> $chordTypes
     */
    public static function doubleCount(string $key, array $steps, array $chordTypes): int
    {
        try {
            $n = 0;
            foreach (self::realize($key, $steps, $chordTypes) as $c) {
                foreach (array_merge([$c['root']], $c['notes']) as $note) {
                    $n += abs(Pitch::parse($note)['accidental']) === 2 ? 1 : 0;
                }
            }
            return $n;
        } catch (InvalidArgumentException) {
            return PHP_INT_MAX;
        }
    }

    /**
     * The chord type whose formula has exactly these semitones (mod 12, in stacking order).
     *
     * @param int[] $semis
     * @param array<int,array{code:string,formula:string}> $types
     * @return array{code:string,formula:string}|null
     */
    public static function matchChord(array $semis, array $types): ?array
    {
        $want = implode(' ', array_map([Pitch::class, 'mod12'], $semis));
        foreach ($types as $t) {
            $have = implode(' ', array_map(static fn (Interval $i): int => Pitch::mod12($i->semitones()), Formula::parse((string) $t['formula'])));
            if ($have === $want) {
                return $t;
            }
        }
        return null;
    }

    /**
     * Triads (size 3) or seventh chords (size 4) in thirds on each degree of a seven-note scale.
     *
     * @param array<int,array{code:string,formula:string,symbol:string}> $types
     * @return array<int,array{deg:string,root:string,code:?string,symbol:string,notes:string[],roman:string}>
     */
    public static function diatonicChords(string $key, string $scaleFormula, int $size, array $types): array
    {
        $scale = Formula::parse($scaleFormula);
        if (count($scale) !== 7) {
            throw new InvalidArgumentException('Diatonic chords need a seven-note scale');
        }
        $notes = Speller::notes($key, $scaleFormula);
        $out = [];
        foreach ($scale as $i => $deg) {
            $idx = [];
            for ($k = 0; $k < $size; $k++) {
                $idx[] = ($i + 2 * $k) % 7;
            }
            $semis = array_map(static fn (int $j): int => Pitch::mod12($scale[$j]->semitones() - $deg->semitones()), $idx);
            $type = self::matchChord($semis, $types);
            $out[] = [
                'deg' => $deg->token(), 'root' => $notes[$i], 'code' => $type['code'] ?? null,
                'symbol' => $type === null ? '' : $notes[$i] . $type['symbol'],
                'notes' => array_map(static fn (int $j): string => $notes[$j], $idx),
                'roman' => $type === null ? '' : Roman::numeral($deg->token(), (string) $type['formula']),
            ];
        }
        return $out;
    }
}
