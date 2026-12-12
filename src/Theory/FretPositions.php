<?php

declare(strict_types=1);

namespace App\Theory;

use InvalidArgumentException;

/**
 * Where notes fall on the neck. Twin of public/assets/js/fretboard/model.js.
 * Strings are numbered guitar-style (1 = highest-pitched); tunings are MIDI numbers low to high.
 */
final class FretPositions
{
    /** @param int[] $tuning */
    public static function midi(array $tuning, int $string, int $fret): int
    {
        $i = count($tuning) - $string;
        if ($string < 1 || !isset($tuning[$i])) {
            throw new InvalidArgumentException("No string {$string}");
        }
        return $tuning[$i] + $fret;
    }

    /**
     * Every position of a chord or scale from fret 0 to $maxFret, ordered by string then fret.
     *
     * @param int[] $tuning
     * @return array<int,array{string:int,fret:int,midi:int,note:string,octaveName:string,token:string,role:string}>
     */
    public static function positions(array $tuning, int $maxFret, string $root, string $formula): array
    {
        $byPc = [];
        foreach (Speller::spell($root, $formula) as $t) {
            $byPc[$t['pc']] = $t;
        }
        $cells = [];
        for ($s = 1; $s <= count($tuning); $s++) {
            for ($f = 0; $f <= $maxFret; $f++) {
                $midi = self::midi($tuning, $s, $f);
                $t = $byPc[Pitch::mod12($midi)] ?? null;
                if ($t !== null) {
                    $cells[] = [
                        'string' => $s, 'fret' => $f, 'midi' => $midi, 'note' => $t['note'],
                        'octaveName' => Pitch::octaveName($midi, $t['note']), 'token' => $t['token'], 'role' => $t['role'],
                    ];
                }
            }
        }
        return $cells;
    }

    /** Parses the tunings.strings column ("40 45 50 55 59 64"). @return int[] */
    public static function parseTuning(string $strings): array
    {
        $parts = preg_split('/\s+/', trim($strings), -1, PREG_SPLIT_NO_EMPTY);
        if ($parts === false || count($parts) < 4 || count($parts) > 8) {
            throw new InvalidArgumentException("A tuning needs 4 to 8 strings: \"{$strings}\"");
        }
        $out = [];
        foreach ($parts as $p) {
            if (preg_match('/^\d{1,3}$/D', $p) !== 1 || (int) $p > 127) {
                throw new InvalidArgumentException("Bad MIDI number in tuning: \"{$p}\"");
            }
            $out[] = (int) $p;
        }
        return $out;
    }
}
