<?php

declare(strict_types=1);

namespace App\Modules\Tutor;

use App\Modules\Lessons\Catalog;
use App\Theory\Formula;
use App\Theory\Harmony;
use App\Theory\Interval;
use App\Theory\Pitch;
use App\Theory\Roman;
use App\Theory\Speller;
use App\Theory\StepPattern;
use InvalidArgumentException;

/**
 * The theory engine as tutor tools. Every note name, interval, Roman numeral and chord-scale choice the
 * tutor states comes from here, computed from the seeded reference data with the same code the
 * fretboard and the lessons use. Methods throw InvalidArgumentException with a message for the model
 * when an input is not valid.
 */
final class TheoryTools
{
    private const MAJOR = [0, 2, 4, 5, 7, 9, 11];

    /**
     * @param array<string,array<int,array{scale:string,preference:int,context:string}>> $chordScales chord code => scale choices, best first
     * @param array<string,array{is_mode:bool,parent:?string,mode_degree:?int}> $scaleInfo scale code => mode info
     */
    public function __construct(
        private readonly Catalog $catalog,
        private readonly array $chordScales = [],
        private readonly array $scaleInfo = [],
    ) {
    }

    public function catalog(): Catalog
    {
        return $this->catalog;
    }

    /** @return array<string,mixed> */
    public function chordNotes(string $root, string $chord): array
    {
        $root = self::norm($root, 'root');
        $type = ChordSymbol::type($chord, $this->catalog);
        $tones = Speller::spell($root, $type['formula']);
        $byToken = array_column($tones, 'note', 'token');
        $essential = array_map(
            static fn (Interval $i): string => $byToken[$i->token()] ?? Speller::spell($root, '1 ' . $i->token())[1]['note'],
            Formula::parse($type['essential_tones'])
        );
        $guide = array_values(array_filter([$byToken['3'] ?? $byToken['b3'] ?? null, $byToken['7'] ?? $byToken['b7'] ?? $byToken['bb7'] ?? null]));
        $out = [
            'chord' => $root . $type['symbol'],
            'name' => $root . ' ' . strtolower($type['name']),
            'chord_type' => $type['code'],
            'formula' => $type['formula'],
            'tones' => array_map(static fn (array $t): array => [
                'note' => $t['note'], 'interval' => $t['token'], 'interval_name' => $t['name'], 'role' => $t['roleLabel'],
            ], $tones),
            'essential_tones' => $essential,
            'guide_tones' => $guide,
            'scale_choices' => $this->scaleChoices($root, $type['code']),
            'stored_shapes' => array_map(static fn (array $v): string => (string) $v['name'], $this->catalog->voicings[$type['code']] ?? []),
        ];
        $other = Speller::enharmonicSuggestion($root, $type['formula']);
        if ($other !== null) {
            $out['simpler_spelling'] = "{$other}{$type['symbol']} spells this chord with fewer double sharps or flats";
        }
        return $out;
    }

    /** @return array<string,mixed> */
    public function scaleNotes(string $root, string $scale): array
    {
        $root = self::norm($root, 'root');
        $s = $this->scale($scale);
        $tones = Speller::spell($root, $s['formula']);
        $out = [
            'scale' => $root . ' ' . $s['name'],
            'scale_code' => $s['code'],
            'formula' => $s['formula'],
            'notes' => array_column($tones, 'note'),
            'tones' => array_map(static fn (array $t): array => ['note' => $t['note'], 'interval' => $t['token'], 'interval_name' => $t['name']], $tones),
            'steps' => implode(' ', StepPattern::names($s['formula'])),
        ];
        $info = $this->scaleInfo[$s['code']] ?? null;
        if ($info !== null && $info['is_mode'] && $info['parent'] !== null && $info['mode_degree'] !== null && isset($this->catalog->scales[$info['parent']])) {
            $parent = $this->catalog->scales[$info['parent']];
            $parentFormula = Formula::parse((string) $parent['formula']);
            $degree = $parentFormula[$info['mode_degree'] - 1] ?? null;
            if ($degree !== null) {
                // The parent scale's root is the note this degree of the parent sits below the mode's root.
                $parentRoot = self::noteBelow($root, $degree);
                $out['mode_of'] = "Mode {$info['mode_degree']} of {$parentRoot} " . $parent['name'] . " (same notes, starting on {$root})";
            }
        }
        $fits = [];
        foreach ($this->chordScales as $chordCode => $choices) {
            foreach ($choices as $c) {
                if ($c['scale'] === $s['code'] && isset($this->catalog->chords[$chordCode])) {
                    $fits[] = ['chord' => $root . $this->catalog->chords[$chordCode]['symbol'], 'preference' => $c['preference'], 'context' => $c['context']];
                }
            }
        }
        if ($fits !== []) {
            usort($fits, static fn (array $a, array $b): int => $a['preference'] <=> $b['preference']);
            $out['fits_chords'] = $fits;
        }
        if (count($tones) === 7) {
            try {
                $types = array_values(array_map(static fn (array $c, string $code): array => ['code' => $code] + $c, $this->catalog->chords, array_map('strval', array_keys($this->catalog->chords))));
                $out['diatonic_triads'] = array_map(static fn (array $c): string => $c['symbol'] !== '' ? $c['roman'] . ' ' . $c['symbol'] : $c['deg'] . ' (no chord type in the reference data)', Harmony::diatonicChords($root, $s['formula'], 3, $types));
                $out['diatonic_sevenths'] = array_map(static fn (array $c): string => $c['symbol'] !== '' ? $c['roman'] . ' ' . $c['symbol'] : $c['deg'] . ' (no chord type in the reference data)', Harmony::diatonicChords($root, $s['formula'], 4, $types));
            } catch (InvalidArgumentException) {
                // A scale whose degrees cannot all be spelled in this key: leave the chords out.
            }
        }
        return $out;
    }

    /**
     * Names the chord or chords these notes make, as an exact match, and (for three or more notes) the
     * chords that contain them all with one or two tones left out, as in rootless or shell voicings.
     *
     * @param string[] $notes
     * @return array<string,mixed>
     */
    public function identifyChord(array $notes, ?string $bass = null): array
    {
        if (count($notes) < 2 || count($notes) > 8) {
            throw new InvalidArgumentException('Give 2 to 8 note names');
        }
        $pcs = [];
        $flats = 0;
        foreach ($notes as $n) {
            $n = self::norm((string) $n, 'note');
            $p = self::note($n, 'note');
            $pcs[$p['pc']] = $n;
            $flats += $p['accidental'] < 0 ? 1 : ($p['accidental'] > 0 ? -1 : 0);
        }
        $bass = $bass === null || trim($bass) === '' ? null : self::norm($bass, 'bass');
        if ($bass !== null) {
            $b = self::note($bass, 'bass');
            $pcs[$b['pc']] ??= $bass;
        }
        $given = array_keys($pcs);
        sort($given);
        $exact = [];
        $contained = [];
        foreach (range(0, 11) as $rootPc) {
            $rootName = $pcs[$rootPc] ?? Pitch::pcName($rootPc, $flats > 0);
            foreach ($this->catalog->chords as $code => $c) {
                $set = [];
                foreach (Formula::parse((string) $c['formula']) as $i) {
                    $set[Pitch::mod12($rootPc + $i->semitones())] = true;
                }
                $chordPcs = array_keys($set);
                sort($chordPcs);
                $missing = array_diff($chordPcs, $given);
                if (array_diff($given, $chordPcs) !== []) {
                    continue;
                }
                try {
                    $spelled = Speller::notes($rootName, (string) $c['formula']);
                } catch (InvalidArgumentException) {
                    continue;
                }
                $entry = ['chord' => $rootName . $c['symbol'], 'chord_type' => (string) $code, 'notes' => $spelled];
                $sameSpelling = array_diff(array_values($pcs), $spelled) === [];
                if (!$sameSpelling) {
                    if ($missing !== []) {
                        continue;
                    }
                    $entry['spelling'] = 'The same pitches, but this chord spells them ' . implode(' ', $spelled);
                }
                if ($missing === [] && isset($pcs[$rootPc])) {
                    if ($bass !== null && self::note($bass, 'bass')['pc'] !== $rootPc) {
                        $entry['with_bass'] = $rootName . $c['symbol'] . '/' . $bass;
                    }
                    $exact[] = $entry;
                } elseif (count($given) >= 3 && count($missing) <= 2) {
                    $entry['left_out'] = array_values(array_map(static fn (int $pc): string => $spelled[array_search($pc, array_map(static fn (string $nm): int => Pitch::parse($nm)['pc'], $spelled), true)], $missing));
                    $contained[] = $entry;
                }
            }
        }
        usort($contained, static fn (array $a, array $b): int => count($a['left_out']) <=> count($b['left_out']) ?: count($a['notes']) <=> count($b['notes']));
        return [
            'notes' => array_values($pcs),
            'exact_matches' => $exact,
            'contained_in' => array_slice($contained, 0, 10),
            'note' => $exact === [] ? 'No chord type in the reference data has exactly these notes.' : null,
        ];
    }

    /**
     * A progression in a key: either a curated progression by code or a list of chord symbols. Gives
     * each chord's Roman numeral, notes, guide tones, notes outside the key, and scale choices.
     *
     * @param string[] $chords
     * @return array<string,mixed>
     */
    public function analyzeProgression(string $key, string $tonality = 'major', array $chords = [], ?string $progression = null): array
    {
        $key = self::norm($key, 'key');
        if (!in_array($tonality, ['major', 'minor'], true)) {
            throw new InvalidArgumentException('tonality must be major or minor');
        }
        $keyScale = $tonality === 'major' ? 'major' : 'aeolian';
        $keyNotes = Speller::notes($key, (string) $this->scale($keyScale)['formula']);
        $keyPcs = array_map(static fn (string $n): int => Pitch::parse($n)['pc'], $keyNotes);
        $items = [];
        $name = null;
        if ($progression !== null && $progression !== '') {
            $p = $this->catalog->progressions[$progression] ?? null;
            if ($p === null) {
                throw new InvalidArgumentException("Unknown progression code \"{$progression}\"");
            }
            $name = $p['name'];
            foreach (Harmony::realize($key, $p['steps'], $this->catalog->chords) as $c) {
                $items[] = ['root' => $c['root'], 'code' => $c['q'], 'beats' => $c['beats'], 'degree' => $c['deg']];
            }
        } else {
            if ($chords === [] || count($chords) > 32) {
                throw new InvalidArgumentException('Give 1 to 32 chord symbols, or a progression code');
            }
            foreach ($chords as $sym) {
                $c = ChordSymbol::parse((string) $sym, $this->catalog);
                $items[] = ['root' => $c['root'], 'code' => $c['code'], 'beats' => null, 'degree' => self::degreeToken($key, $c['root'])];
            }
        }
        $out = [];
        foreach ($items as $it) {
            $info = $this->chordNotes($it['root'], $it['code']);
            $outside = [];
            foreach ($info['tones'] as $t) {
                if (!in_array(Pitch::parse($t['note'])['pc'], $keyPcs, true)) {
                    $outside[] = $t['note'] . ' (' . $t['interval'] . ')';
                }
            }
            $row = [
                'chord' => $info['chord'],
                'roman' => Roman::numeral($it['degree'], (string) $this->catalog->chords[$it['code']]['formula']),
                'degree' => $it['degree'],
                'notes' => array_column($info['tones'], 'note'),
                'guide_tones' => $info['guide_tones'],
                'notes_outside_key' => $outside,
                'scale_choices' => array_slice($info['scale_choices'], 0, 3),
            ];
            if ($it['beats'] !== null) {
                $row['beats'] = $it['beats'];
            }
            $out[] = $row;
        }
        return array_filter([
            'key' => $key . ' ' . $tonality,
            'key_scale' => $key . ' ' . $this->scale($keyScale)['name'] . ': ' . implode(' ', $keyNotes),
            'progression' => $name,
            'chords' => $out,
            'note' => 'Roman numerals are measured from the tonic of the major scale on ' . $key . ', so in a minor key the i chord is i, the III chord is bIII and so on.',
        ], static fn ($v): bool => $v !== null);
    }

    /** The interval token from the key's tonic to a root, measured on the major scale: ("C", "Bb") => "b7". */
    public static function degreeToken(string $key, string $root): string
    {
        $k = Pitch::parse($key);
        $r = Pitch::parse($root);
        $steps = (($r['letter'] - $k['letter']) % 7 + 7) % 7;
        $acc = Pitch::mod12($r['pc'] - $k['pc']) - self::MAJOR[$steps];
        if ($acc > 6) {
            $acc -= 12;
        } elseif ($acc < -6) {
            $acc += 12;
        }
        if ($acc < -2 || $acc > 2) {
            throw new InvalidArgumentException("{$root} is too far from the {$key} scale to name as a degree");
        }
        return ($acc > 0 ? str_repeat('#', $acc) : str_repeat('b', -$acc)) . ($steps + 1);
    }

    /** @return array<int,array{scale:string,name:string,preference:int,context:string,notes:string}> */
    private function scaleChoices(string $root, string $chordCode): array
    {
        $out = [];
        foreach ($this->chordScales[$chordCode] ?? [] as $c) {
            $s = $this->catalog->scales[$c['scale']] ?? null;
            if ($s === null) {
                continue;
            }
            try {
                $notes = implode(' ', Speller::notes($root, (string) $s['formula']));
            } catch (InvalidArgumentException) {
                $notes = '(cannot be spelled on ' . $root . ' without triple accidentals)';
            }
            $out[] = ['scale' => $root . ' ' . $s['name'], 'scale_code' => $c['scale'], 'preference' => $c['preference'], 'context' => $c['context'], 'notes' => $notes];
        }
        return $out;
    }

    /** @return array{code:string,name:string,formula:string} */
    private function scale(string $scale): array
    {
        if (isset($this->catalog->scales[$scale])) {
            return ['code' => $scale] + $this->catalog->scales[$scale];
        }
        $want = strtolower(trim($scale));
        foreach ($this->catalog->scales as $code => $s) {
            if (strtolower((string) $s['name']) === $want || str_replace(' ', '_', $want) === (string) $code) {
                return ['code' => (string) $code] + $s;
            }
        }
        throw new InvalidArgumentException("Unknown scale \"{$scale}\"; use a scale code from the reference list");
    }

    /** The note a given interval below $root (the root of the parent scale of a mode). */
    private static function noteBelow(string $root, Interval $degree): string
    {
        if ($degree->degree === 1) {
            return $root;
        }
        // Spell upward from each candidate parent root and keep the one that lands on $root.
        $target = Pitch::parse($root);
        foreach (Pitch::ROOTS as $candidate) {
            $up = Speller::spell($candidate, '1 ' . $degree->token())[1]['note'];
            if ($up === $root) {
                return $candidate;
            }
        }
        foreach (['Cb', 'Fb', 'E#', 'B#'] as $candidate) {
            $up = Speller::spell($candidate, '1 ' . $degree->token())[1]['note'];
            if ($up === $root) {
                return $candidate;
            }
        }
        return Pitch::pcName($target['pc'] - $degree->semitones(), true);
    }

    /** A note name with ♭ and ♯ written as b and #, checked. */
    private static function norm(string $name, string $what): string
    {
        $name = str_replace(['♭', '♯'], ['b', '#'], trim($name));
        self::note($name, $what);
        return $name;
    }

    /** @return array{letter:int,accidental:int,pc:int} */
    private static function note(string $name, string $what): array
    {
        try {
            return Pitch::parse($name);
        } catch (InvalidArgumentException) {
            throw new InvalidArgumentException("{$what} \"{$name}\" is not a note name (A to G with an optional b, bb, # or ##)");
        }
    }
}
