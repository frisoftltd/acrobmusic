<?php

declare(strict_types=1);

namespace App\Theory;

use InvalidArgumentException;

/**
 * A chord voicing (a chord_voicings row): parsing, the theory and fingering check, and placing a
 * movable shape at a root. Twin of public/assets/js/theory/voicing.js, where the rules are described.
 */
final class Voicing
{
    public const MAX_SPAN = 4;

    /**
     * @param array<int,?int> $frets low string to high, null = not played
     * @param array<int,?string> $fingers
     */
    private function __construct(
        public readonly array $frets,
        public readonly array $fingers,
        public readonly int $rootString,
        public readonly bool $movable,
        public readonly ?string $fixedRoot,
        public readonly string $system,
        public readonly int $inversion
    ) {
    }

    /** @param array<string,mixed> $row a chord_voicings row */
    public static function fromRow(array $row): self
    {
        $frets = [];
        foreach (preg_split('/\s+/', trim((string) $row['frets'])) ?: [] as $f) {
            if ($f === 'x') {
                $frets[] = null;
            } elseif (preg_match('/^-?\d{1,2}$/D', $f) === 1) {
                $frets[] = (int) $f;
            } else {
                throw new InvalidArgumentException("Bad fret value in \"{$row['frets']}\"");
            }
        }
        $fingers = array_map(static fn (string $f): ?string => $f === 'x' ? null : $f, preg_split('/\s+/', trim((string) $row['fingers'])) ?: []);
        return new self(
            $frets,
            $fingers,
            (int) $row['root_string'],
            (int) $row['is_movable'] === 1,
            $row['fixed_root'] === null ? null : (string) $row['fixed_root'],
            (string) $row['voicing_system'],
            (int) ($row['inversion'] ?? 0)
        );
    }

    /**
     * Every problem with this voicing for a chord formula in a tuning; empty means correct.
     *
     * @param int[] $tuning
     * @return string[]
     */
    public function check(string $formula, string $essential, array $tuning): array
    {
        $n = count($tuning);
        if (count($this->frets) !== $n || count($this->fingers) !== $n) {
            return ["needs {$n} fret and finger values"];
        }
        $errors = [];
        $tones = Formula::parse($formula);
        $bySemis = [];
        foreach ($tones as $t) {
            $bySemis[Pitch::mod12($t->semitones())] ??= $t;
        }
        $rootPitch = $this->movable ? $tuning[$n - $this->rootString] : null;
        $fixedPc = $this->movable ? 0 : Pitch::parse($this->fixedRoot ?? 'C')['pc'];
        if ($this->movable && $this->fixedRoot !== null) {
            $errors[] = 'a movable shape has no fixed root';
        }
        if (!$this->movable && $this->fixedRoot === null) {
            $errors[] = 'an open shape needs a fixed root';
        }

        $sounding = [];
        foreach ($this->frets as $i => $f) {
            $finger = $this->fingers[$i];
            $string = $n - $i;
            if (($f === null) !== ($finger === null)) {
                $errors[] = "string {$string}: fret and finger disagree on muting";
            }
            if ($f === null) {
                continue;
            }
            $pitch = $tuning[$i] + $f;
            $semis = $this->movable ? Pitch::mod12($pitch - (int) $rootPitch) : Pitch::mod12($pitch - $fixedPc);
            $tone = $bySemis[$semis] ?? null;
            if ($tone === null) {
                $errors[] = "string {$string}: {$semis} semitones above the root is not in {$formula}";
            }
            $sounding[] = ['string' => $string, 'fret' => $f, 'finger' => $finger, 'pitch' => $pitch, 'semis' => $semis, 'tone' => $tone];
        }
        if (count($sounding) < 3) {
            $errors[] = 'fewer than three strings sound';
        }

        foreach (preg_split('/\s+/', trim($essential)) ?: [] as $token) {
            $s = Pitch::mod12(Interval::parse($token)->semitones());
            if (!in_array($s, array_column($sounding, 'semis'), true)) {
                $errors[] = "essential tone {$token} is missing";
            }
        }

        $onRoot = null;
        foreach ($sounding as $x) {
            if ($x['string'] === $this->rootString) {
                $onRoot = $x;
            }
        }
        if ($this->system === 'rootless') {
            if (in_array(0, array_column($sounding, 'semis'), true)) {
                $errors[] = 'a rootless voicing plays the root';
            }
            if ($onRoot !== null) {
                $errors[] = 'a rootless voicing must not play its root string';
            }
        } elseif ($onRoot === null || $onRoot['semis'] !== 0) {
            $errors[] = "the root is not on string {$this->rootString}";
        } elseif ($this->movable && $onRoot['fret'] !== 0) {
            $errors[] = 'a movable shape stores the root string as offset 0';
        }

        if ($sounding !== []) {
            $bass = $sounding[0];
            foreach ($sounding as $x) {
                if ($x['pitch'] < $bass['pitch']) {
                    $bass = $x;
                }
            }
            $degree = $bass['tone']?->degree;
            if ($this->system !== 'rootless' && !in_array($degree, self::inversionDegrees($this->inversion, $tones), true)) {
                $token = $bass['tone']?->token() ?? '?';
                $errors[] = "bass note {$token} does not match inversion {$this->inversion}";
            }
        }

        return array_merge($errors, $this->fingeringErrors($sounding));
    }

    /**
     * @param Interval[] $tones
     * @return int[]
     */
    public static function inversionDegrees(int $inversion, array $tones): array
    {
        $hasThird = false;
        foreach ($tones as $t) {
            $hasThird = $hasThird || $t->degree === 3;
        }
        return match ($inversion) {
            0 => [1],
            1 => $hasThird ? [3] : [2, 4],
            2 => [5],
            3 => [7, 6],
            default => [],
        };
    }

    /**
     * @param array<int,array{string:int,fret:int,finger:?string}> $sounding
     * @return string[]
     */
    private function fingeringErrors(array $sounding): array
    {
        $errors = [];
        $fretted = [];
        $all = [];
        foreach ($sounding as $s) {
            if (!$this->movable && $s['fret'] === 0) {
                if ($s['finger'] !== '0') {
                    $errors[] = "string {$s['string']}: an open string takes finger 0";
                }
                continue;
            }
            if ($s['finger'] === '0') {
                $errors[] = "string {$s['string']}: finger 0 on a fretted note";
                continue;
            }
            $all[] = $s['fret'];
            if ($s['finger'] === 'T') {
                continue;
            }
            if (!in_array($s['finger'], ['1', '2', '3', '4'], true)) {
                $errors[] = "string {$s['string']}: unknown finger {$s['finger']}";
                continue;
            }
            if (!$this->movable && $s['fret'] < 0) {
                $errors[] = "string {$s['string']}: negative fret in an open shape";
            }
            $fretted[] = $s;
        }
        foreach ($fretted as $a) {
            foreach ($fretted as $b) {
                if ($a['fret'] < $b['fret'] && (int) $a['finger'] >= (int) $b['finger']) {
                    $errors[] = "strings {$a['string']} and {$b['string']}: finger {$a['finger']} on fret offset {$a['fret']} but {$b['finger']} on {$b['fret']}";
                }
                if ($a['string'] > $b['string'] && $a['finger'] === $b['finger'] && $a['fret'] !== $b['fret']) {
                    $errors[] = "finger {$a['finger']} is on two frets";
                }
            }
        }
        if ($all !== [] && max($all) - min($all) > self::MAX_SPAN) {
            $errors[] = 'the stretch is wider than ' . self::MAX_SPAN . ' frets';
        }
        return $errors;
    }

    /**
     * Root frets where the voicing fits for a root (fretted notes from fret 1 to $maxFret), lowest first.
     *
     * @param int[] $tuning
     * @return int[]
     */
    public function rootFrets(string $root, array $tuning, int $maxFret): array
    {
        $pc = Pitch::parse($root)['pc'];
        if (!$this->movable) {
            return Pitch::parse((string) $this->fixedRoot)['pc'] === $pc ? [0] : [];
        }
        $offsets = array_values(array_filter($this->frets, static fn (?int $f): bool => $f !== null));
        $lo = min($offsets);
        $hi = max($offsets);
        $out = [];
        for ($r = Pitch::mod12($pc - $tuning[count($tuning) - $this->rootString]); $r + $hi <= $maxFret; $r += 12) {
            if ($r + $lo >= 1) {
                $out[] = $r;
            }
        }
        return $out;
    }

    /**
     * The voicing played for a root: per string low to high, null when muted.
     *
     * @param int[] $tuning
     * @return array<int,array{string:int,fret:int,finger:string,midi:int,note:string,token:string}|null>
     */
    public function place(string $root, string $formula, array $tuning, int $rootFret): array
    {
        $n = count($tuning);
        $byPc = [];
        foreach (Speller::spell($root, $formula) as $t) {
            $byPc[$t['pc']] ??= $t;
        }
        $out = [];
        foreach ($this->frets as $i => $f) {
            if ($f === null) {
                $out[] = null;
                continue;
            }
            $fret = $this->movable ? $rootFret + $f : $f;
            $midi = $tuning[$i] + $fret;
            $t = $byPc[Pitch::mod12($midi)] ?? null;
            if ($t === null) {
                throw new InvalidArgumentException("fret {$fret} on string " . ($n - $i) . " is not in {$root} {$formula}");
            }
            $out[] = ['string' => $n - $i, 'fret' => $fret, 'finger' => (string) $this->fingers[$i], 'midi' => $midi, 'note' => $t['note'], 'token' => $t['token']];
        }
        return $out;
    }
}
