<?php

declare(strict_types=1);

namespace App\Theory;

use InvalidArgumentException;

/**
 * Fingering positions: CAGED windows, pentatonic boxes and three-notes-per-string patterns.
 * Twin of public/assets/js/theory/positions.js; the definitions are written out there.
 * Strings are numbered guitar-style (1 = highest); tunings are MIDI numbers low to high.
 */
final class Positions
{
    public const STANDARD_STEPS = [5, 5, 5, 4, 5];

    /** shape => [root string, lowest chord-shape fret, window from, window to], relative to the root fret. */
    public const CAGED = [
        'C' => [5, -3, -3, 0],
        'A' => [5, 0, -1, 2],
        'G' => [6, -3, -3, 0],
        'E' => [6, 0, -1, 2],
        'D' => [4, 0, 0, 3],
    ];

    private const MAJOR_PENT = [0, 2, 4, 7, 9];
    private const MINOR_PENT = [0, 3, 5, 7, 10];

    /** @param int[] $tuning */
    public static function hasStandardSpacing(array $tuning): bool
    {
        if (count($tuning) !== 6) {
            return false;
        }
        foreach (self::STANDARD_STEPS as $i => $step) {
            if ($tuning[$i + 1] - $tuning[$i] !== $step) {
                return false;
            }
        }
        return true;
    }

    /** Distinct semitones (0-11) of a formula, in formula order. @return int[] */
    public static function semitoneSet(string $formula): array
    {
        $out = [];
        foreach (Formula::parse($formula) as $iv) {
            $s = Pitch::mod12($iv->semitones());
            if (!in_array($s, $out, true)) {
                $out[] = $s;
            }
        }
        return $out;
    }

    /**
     * @param int[] $tuning
     * @return array<int,array{shape:string,rootString:int,rootFret:int,from:int,to:int}> sorted by fret
     */
    public static function cagedWindows(array $tuning, string $root): array
    {
        if (!self::hasStandardSpacing($tuning)) {
            return [];
        }
        $pc = Pitch::parse($root)['pc'];
        $out = [];
        foreach (self::CAGED as $shape => [$rs, $chordMin, $lo, $hi]) {
            $r = Pitch::mod12($pc - $tuning[6 - $rs]);
            while ($r + $chordMin < 0) {
                $r += 12;
            }
            $out[] = ['shape' => $shape, 'rootString' => $rs, 'rootFret' => $r, 'from' => max(0, $r + $lo), 'to' => $r + $hi];
        }
        usort($out, static fn (array $a, array $b): int => [$a['from'], $a['to']] <=> [$b['from'], $b['to']]);
        return $out;
    }

    /**
     * @param int[] $tuning
     * @param int[] $pcs
     * @return array<int,array{string:int,fret:int,midi:int}>
     */
    public static function windowCells(array $tuning, array $pcs, int $from, int $to): array
    {
        $n = count($tuning);
        $cells = [];
        for ($s = 1; $s <= $n; $s++) {
            for ($f = $from; $f <= $to; $f++) {
                $midi = $tuning[$n - $s] + $f;
                if (in_array(Pitch::mod12($midi), $pcs, true)) {
                    $cells[] = ['string' => $s, 'fret' => $f, 'midi' => $midi];
                }
            }
        }
        return $cells;
    }

    /**
     * Notes-per-string pattern starting on $semis[$start] on the lowest string.
     *
     * @param int[] $tuning
     * @param int[] $semis
     * @return array<int,array{string:int,fret:int,midi:int}>
     */
    public static function npsPattern(array $tuning, string $root, array $semis, int $start, int $perString): array
    {
        $sorted = array_values(array_unique(array_map([Pitch::class, 'mod12'], $semis)));
        sort($sorted);
        if ($sorted === []) {
            throw new InvalidArgumentException('Empty scale');
        }
        $rootPc = Pitch::parse($root)['pc'];
        $first = Pitch::mod12($rootPc + Pitch::mod12($semis[$start]));
        $n = count($tuning);
        $startFret = Pitch::mod12($first - $tuning[0]);
        while (true) {
            $cells = [];
            $midi = $tuning[0] + $startFret;
            $ok = true;
            for ($i = 0; $i < $n; $i++) {
                for ($k = 0; $k < $perString; $k++) {
                    if ($i > 0 || $k > 0) {
                        $midi = self::nextScaleMidi($midi, $rootPc, $sorted);
                    }
                    $fret = $midi - $tuning[$i];
                    $ok = $ok && $fret >= 0;
                    $cells[] = ['string' => $n - $i, 'fret' => $fret, 'midi' => $midi];
                }
            }
            if ($ok) {
                return $cells;
            }
            $startFret += 12;
        }
    }

    /** @param int[] $sorted */
    private static function nextScaleMidi(int $midi, int $rootPc, array $sorted): int
    {
        for ($m = $midi + 1; $m <= $midi + 12; $m++) {
            if (in_array(Pitch::mod12($m - $rootPc), $sorted, true)) {
                return $m;
            }
        }
        throw new InvalidArgumentException('Empty scale');
    }

    /**
     * @param int[] $semis
     * @return array{pent:int[],extra:int[]}|null
     */
    public static function pentatonicCore(array $semis): ?array
    {
        $set = array_values(array_unique(array_map([Pitch::class, 'mod12'], $semis)));
        if (count($set) !== 6) {
            return null;
        }
        foreach ([self::MINOR_PENT, self::MAJOR_PENT] as $pent) {
            if (array_diff($pent, $set) === []) {
                return ['pent' => $pent, 'extra' => array_values(array_diff($set, $pent))];
            }
        }
        return null;
    }

    /**
     * @param int[] $tuning
     * @param array{pent:int[],extra:int[]} $core
     * @return array<int,array{string:int,fret:int,midi:int}>
     */
    public static function bluesBox(array $tuning, string $root, array $core, int $start): array
    {
        $box = self::npsPattern($tuning, $root, $core['pent'], $start, 2);
        $rootPc = Pitch::parse($root)['pc'];
        $extraPcs = array_map(static fn (int $s): int => Pitch::mod12($rootPc + $s), $core['extra']);
        $cells = $box;
        $n = count($tuning);
        for ($i = 0; $i < $n; $i++) {
            $string = $n - $i;
            $mine = array_values(array_filter($box, static fn (array $c): bool => $c['string'] === $string));
            $next = array_values(array_filter($box, static fn (array $c): bool => $c['string'] === $string - 1));
            $lo = $mine[0]['midi'];
            $hi = $next !== [] ? $next[0]['midi'] - 1 : max(array_column($mine, 'midi'));
            for ($m = $lo; $m <= $hi; $m++) {
                if (in_array(Pitch::mod12($m), $extraPcs, true)) {
                    $cells[] = ['string' => $string, 'fret' => $m - $tuning[$i], 'midi' => $m];
                }
            }
        }
        usort($cells, static fn (array $a, array $b): int => [$b['string'], $a['fret']] <=> [$a['string'], $b['fret']]);
        return $cells;
    }

    /**
     * Every position for a chord or scale in this tuning (empty when the spacing is not standard).
     *
     * @param int[] $tuning
     * @return array<int,array{id:string,system:string,label:string,detail:string,from:int,to:int,cells:array<int,array{string:int,fret:int,midi:int}>}>
     */
    public static function forShape(array $tuning, string $root, string $formula, string $kind): array
    {
        if (!self::hasStandardSpacing($tuning)) {
            return [];
        }
        $tokens = Formula::parse($formula);
        $semis = self::semitoneSet($formula);
        $rootPc = Pitch::parse($root)['pc'];
        $pcs = array_map(static fn (int $s): int => Pitch::mod12($rootPc + $s), $semis);
        $out = [];
        foreach (self::cagedWindows($tuning, $root) as $w) {
            $out[] = [
                'id' => 'caged-' . $w['shape'], 'system' => 'caged', 'label' => $w['shape'] . ' shape',
                'detail' => "frets {$w['from']} to {$w['to']}", 'from' => $w['from'], 'to' => $w['to'],
                'cells' => self::windowCells($tuning, $pcs, $w['from'], $w['to']),
            ];
        }
        if ($kind !== 'scale') {
            return $out;
        }
        $token = static function (int $s) use ($tokens): string {
            foreach ($tokens as $t) {
                if (Pitch::mod12($t->semitones()) === $s) {
                    return $t->token();
                }
            }
            return '?';
        };
        $core = self::pentatonicCore($semis);
        if (count($semis) === 5 || $core !== null) {
            $pent = $core['pent'] ?? $semis;
            sort($pent);
            foreach ($pent as $i => $s) {
                $cells = $core !== null ? self::bluesBox($tuning, $root, $core, $i) : self::npsPattern($tuning, $root, $pent, $i, 2);
                $out[] = self::npsEntry('pent', $i, $token($s), $cells);
            }
        } elseif (count($semis) === 7) {
            $sorted = $semis;
            sort($sorted);
            foreach ($sorted as $i => $s) {
                $out[] = self::npsEntry('3nps', $i, $token($s), self::npsPattern($tuning, $root, $sorted, $i, 3));
            }
        }
        return $out;
    }

    /**
     * @param array<int,array{string:int,fret:int,midi:int}> $cells
     * @return array{id:string,system:string,label:string,detail:string,from:int,to:int,cells:array<int,array{string:int,fret:int,midi:int}>}
     */
    private static function npsEntry(string $system, int $i, string $token, array $cells): array
    {
        $frets = array_column($cells, 'fret');
        $from = min($frets);
        $to = max($frets);
        $name = $system === 'pent' ? 'Position' : '3 notes per string';
        return [
            'id' => $system . '-' . ($i + 1), 'system' => $system, 'label' => $name . ' ' . ($i + 1),
            'detail' => "starts on the {$token} on string 6, frets {$from} to {$to}", 'from' => $from, 'to' => $to, 'cells' => $cells,
        ];
    }
}
