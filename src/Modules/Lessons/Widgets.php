<?php

declare(strict_types=1);

namespace App\Modules\Lessons;

use App\Theory\Formula;
use App\Theory\FretPositions;
use App\Theory\Harmony;
use App\Theory\Interval;
use App\Theory\Pitch;
use App\Theory\Positions;
use App\Theory\Speller;
use App\Theory\Voicing;
use InvalidArgumentException;

/**
 * Lesson widgets: [[fretboard]], [[chord]], [[phrase]] and [[backing]]. build() checks a tag against
 * the theory engine and the reference data and returns the model the lesson page draws; any mistake in
 * a tag throws InvalidArgumentException with a message for the lesson author. The importer runs the
 * same build, so a published lesson never shows a wrong note.
 *
 *   [[fretboard root=A scale=minor_pentatonic position=pent-1 tones="1 b3 4" labels=notes caption="..."]]
 *   [[fretboard root=A chord=7 frets=4-8]]
 *   [[chord root=A chord=m7 voicing=caged-e]]
 *   [[phrase root=A scale=minor_pentatonic chords="A7:4 D7:4" bpm=80 notes="3/7:1 h3/9:0.5 ..."]]
 *   [[backing progression=blues-12-bar key=A tempo=90]]
 *
 * Phrase notes: [h|p|s]string/fret[bTARGET][:beats][~][*] (the ~ and * may also come before :beats), or r:beats for a rest; "|" marks a bar
 * line and is only there for reading. h, p, s = hammer-on, pull-off, slide into the note; bTARGET =
 * bend up to the pitch of fret TARGET; ~ = vibrato; * = a chromatic note outside the scale and chord.
 * Every other note must belong to the scale or to the chord sounding at that moment.
 */
final class Widgets
{
    public const NAMES = ['fretboard', 'chord', 'phrase', 'backing'];
    private const ATTRS = [
        'fretboard' => ['root', 'chord', 'scale', 'position', 'frets', 'tones', 'labels', 'caption'],
        'chord' => ['root', 'chord', 'voicing', 'fret', 'caption'],
        'phrase' => ['root', 'scale', 'chords', 'bpm', 'notes', 'caption'],
        'backing' => ['progression', 'key', 'tempo', 'caption'],
    ];
    private const MAJOR = [0, 2, 4, 5, 7, 9, 11];
    private const ACC = [-2 => 'bb', -1 => 'b', 0 => '', 1 => '#', 2 => '##'];

    /**
     * @param array<string,string> $a
     * @return array<string,mixed>
     */
    public static function build(string $name, array $a, Catalog $c): array
    {
        if (!in_array($name, self::NAMES, true)) {
            throw new InvalidArgumentException("Unknown widget [[{$name}]]; use one of: " . implode(', ', self::NAMES));
        }
        $unknown = array_diff(array_keys($a), self::ATTRS[$name]);
        if ($unknown !== []) {
            throw new InvalidArgumentException("[[{$name}]] does not take " . implode(', ', $unknown));
        }
        $model = match ($name) {
            'fretboard' => self::fretboard($a, $c),
            'chord' => self::chord($a, $c),
            'phrase' => self::phrase($a, $c),
            'backing' => self::backing($a, $c),
        };
        $model['caption'] = $a['caption'] ?? null;
        return $model;
    }

    /** @param array<string,string> $a */
    private static function root(array $a, string $key = 'root'): string
    {
        $root = $a[$key] ?? '';
        if (!in_array($root, Pitch::ROOTS, true)) {
            throw new InvalidArgumentException("{$key}=\"{$root}\" is not one of " . implode(' ', Pitch::ROOTS));
        }
        return $root;
    }

    /** @param array<string,string> $a */
    private static function int(array $a, string $key, int $default, int $min, int $max): int
    {
        if (!isset($a[$key])) {
            return $default;
        }
        if (preg_match('/^\d{1,3}$/D', $a[$key]) !== 1 || (int) $a[$key] < $min || (int) $a[$key] > $max) {
            throw new InvalidArgumentException("{$key}=\"{$a[$key]}\" must be a whole number from {$min} to {$max}");
        }
        return (int) $a[$key];
    }

    /**
     * Chord or scale named by chord= or scale=.
     *
     * @param array<string,string> $a
     * @return array{kind:string,code:string,name:string,formula:string,symbol:string}
     */
    private static function shape(array $a, Catalog $c, bool $both = false): array
    {
        if (isset($a['chord']) === isset($a['scale']) && !$both) {
            throw new InvalidArgumentException('Give exactly one of chord= or scale=');
        }
        if (isset($a['chord'])) {
            $t = $c->chords[$a['chord']] ?? throw new InvalidArgumentException("Unknown chord type \"{$a['chord']}\"");
            return ['kind' => 'chord', 'code' => $t['code'], 'name' => $t['name'], 'formula' => $t['formula'], 'symbol' => $t['symbol']];
        }
        $s = $c->scales[$a['scale'] ?? ''] ?? throw new InvalidArgumentException('Unknown scale "' . ($a['scale'] ?? '') . '"');
        return ['kind' => 'scale', 'code' => $s['code'], 'name' => $s['name'], 'formula' => $s['formula'], 'symbol' => ''];
    }

    /**
     * @param array<string,string> $a
     * @return array<string,mixed>
     */
    private static function fretboard(array $a, Catalog $c): array
    {
        $root = self::root($a);
        $shape = self::shape($a, $c);
        $tones = Speller::spell($root, $shape['formula']);   // throws on a triple accidental
        $byPc = [];
        foreach ($tones as $t) {
            $byPc[$t['pc']] ??= $t;
        }
        $positionLabel = null;
        if (isset($a['position'])) {
            if (isset($a['frets'])) {
                throw new InvalidArgumentException('Use position= or frets=, not both');
            }
            $found = null;
            $ids = [];
            foreach (Positions::forShape($c->tuning, $root, $shape['formula'], $shape['kind']) as $p) {
                $ids[] = $p['id'];
                if ($p['id'] === $a['position']) {
                    $found = $p;
                }
            }
            if ($found === null) {
                throw new InvalidArgumentException("position=\"{$a['position']}\" does not exist here; choose one of " . implode(' ', $ids));
            }
            $cells = [];
            foreach ($found['cells'] as $cell) {
                $t = $byPc[Pitch::mod12($cell['midi'])];
                $cells[] = ['string' => $cell['string'], 'fret' => $cell['fret'], 'note' => $t['note'], 'token' => $t['token'], 'role' => $t['role']];
            }
            $from = $found['from'];
            $to = $found['to'];
            $positionLabel = $found['label'] . ', frets ' . $from . ' to ' . $to;
        } else {
            [$from, $to] = [0, 12];
            if (isset($a['frets'])) {
                if (preg_match('/^(\d{1,2})-(\d{1,2})$/D', $a['frets'], $m) !== 1 || (int) $m[1] > (int) $m[2] || (int) $m[2] > 24) {
                    throw new InvalidArgumentException("frets=\"{$a['frets']}\" must look like 5-8 (from 0 to 24)");
                }
                [$from, $to] = [(int) $m[1], (int) $m[2]];
                $positionLabel = "frets {$from} to {$to}";
            }
            $cells = [];
            foreach (FretPositions::positions($c->tuning, $to, $root, $shape['formula']) as $p) {
                if ($p['fret'] >= $from) {
                    $cells[] = ['string' => $p['string'], 'fret' => $p['fret'], 'note' => $p['note'], 'token' => $p['token'], 'role' => $p['role']];
                }
            }
        }
        $only = null;
        if (isset($a['tones'])) {
            $only = preg_split('/\s+/', trim($a['tones'])) ?: [];
            $have = array_column($tones, 'token');
            $missing = array_diff($only, $have);
            if ($only === [] || $missing !== []) {
                throw new InvalidArgumentException('tones="' . $a['tones'] . '": ' . implode(' ', $missing) . ' not in the formula ' . $shape['formula']);
            }
            $cells = array_values(array_filter($cells, static fn (array $x): bool => in_array($x['token'], $only, true)));
        }
        if ($cells === []) {
            throw new InvalidArgumentException('This fretboard would show no notes');
        }
        $labels = $a['labels'] ?? 'intervals';
        if (!in_array($labels, ['intervals', 'notes'], true)) {
            throw new InvalidArgumentException('labels= must be intervals or notes');
        }
        $high = max(array_column($cells, 'fret'));
        $title = $shape['kind'] === 'chord'
            ? self::symbol($root, $shape['symbol']) . ' (' . $shape['name'] . ')'
            : Pitch::display($root) . ' ' . strtolower($shape['name'][0]) . substr($shape['name'], 1);
        $q = ['root' => $root, 'shape' => $shape['kind'] . ':' . $shape['code']];
        if (isset($a['position'])) {
            $q['position'] = $a['position'];
        }
        $noteNames = [];
        foreach ($tones as $t) {
            if ($only === null || in_array($t['token'], $only, true)) {
                $noteNames[] = Pitch::display($t['note']) . ' (' . Pitch::display($t['token']) . ')';
            }
        }
        return [
            'type' => 'fretboard',
            'title' => $title,
            'detail' => $positionLabel,
            'maxFret' => $high <= 12 ? 12 : ($high <= 15 ? 15 : 24),
            'labels' => $labels,
            'cells' => $cells,
            'summary' => implode(', ', array_unique($noteNames)),
            'href' => '/fretboard?' . http_build_query($q, '', '&', PHP_QUERY_RFC3986),
        ];
    }

    /**
     * @param array<string,string> $a
     * @return array<string,mixed>
     */
    private static function chord(array $a, Catalog $c): array
    {
        $root = self::root($a);
        $type = $c->chords[$a['chord'] ?? ''] ?? throw new InvalidArgumentException('Unknown chord type "' . ($a['chord'] ?? '') . '"');
        $code = $a['voicing'] ?? '';
        $row = $c->voicings[$type['code']][$code] ?? null;
        if ($row === null) {
            $have = array_keys($c->voicings[$type['code']] ?? []);
            throw new InvalidArgumentException("No voicing \"{$code}\" for {$type['code']}; stored: " . implode(' ', $have));
        }
        $v = Voicing::fromRow($row);
        $problems = $v->check($type['formula'], $type['essential_tones'], $c->tuning);
        if ($problems !== []) {
            throw new InvalidArgumentException("Voicing {$type['code']} {$code} fails its check: " . implode('; ', $problems));
        }
        $frets = $v->rootFrets($root, $c->tuning, 15);
        if ($frets === []) {
            throw new InvalidArgumentException("Voicing {$code} cannot be played with root {$root}");
        }
        $rootFret = $frets[0];
        if (isset($a['fret'])) {
            $rootFret = (int) $a['fret'];
            if (!in_array($rootFret, $frets, true)) {
                throw new InvalidArgumentException("fret={$a['fret']}: the root fret for {$root} in this shape is one of " . implode(' ', $frets));
            }
        }
        $placed = $v->place($root, $type['formula'], $c->tuning, $rootFret);
        $list = implode(' ', array_map(static fn (?array $s): string => $s === null ? 'x' : (string) $s['fret'], $placed));
        $symbol = self::symbol($root, $type['symbol']);
        return [
            'type' => 'chord',
            'title' => $symbol,
            'detail' => (string) $row['name'],
            'root' => $root,
            'formula' => $type['formula'],
            'rootFret' => $rootFret,
            'voicing' => array_intersect_key($row, array_flip(['frets', 'fingers', 'root_string', 'is_movable', 'fixed_root', 'voicing_system', 'inversion'])),
            'summary' => "{$symbol}, {$row['name']}: frets {$list} (low string first)",
            'href' => '/fretboard?' . http_build_query(['root' => $root, 'shape' => 'chord:' . $type['code']], '', '&', PHP_QUERY_RFC3986),
        ];
    }

    /**
     * Chords of a phrase: "A7:4 D7:4". @return array<int,array{root:string,type:array<string,string>,beats:float,start:float}>
     */
    private static function phraseChords(string $src, Catalog $c): array
    {
        $out = [];
        $at = 0.0;
        foreach (preg_split('/\s+/', trim($src)) ?: [] as $tok) {
            if (preg_match('/^([A-G](?:#|b)?)(.*):(\d+(?:\.\d+)?)$/D', $tok, $m) !== 1) {
                throw new InvalidArgumentException("chords: \"{$tok}\" should look like Am7:4");
            }
            if (!in_array($m[1], Pitch::ROOTS, true)) {
                throw new InvalidArgumentException("chords: bad root in \"{$tok}\"");
            }
            $type = $c->chordBySymbol($m[2]) ?? throw new InvalidArgumentException("chords: no chord type is written \"{$m[2]}\" (in \"{$tok}\")");
            $beats = (float) $m[3];
            $out[] = ['root' => $m[1], 'type' => $type, 'beats' => $beats, 'start' => $at];
            $at += $beats;
        }
        return $out;
    }

    /**
     * @param array<string,string> $a
     * @return array<string,mixed>
     */
    private static function phrase(array $a, Catalog $c): array
    {
        $root = self::root($a);
        $scale = $c->scales[$a['scale'] ?? ''] ?? throw new InvalidArgumentException('Unknown scale "' . ($a['scale'] ?? '') . '"');
        $bpm = self::int($a, 'bpm', 80, 40, 240);
        $chords = isset($a['chords']) ? self::phraseChords($a['chords'], $c) : [];
        $scaleTones = [];
        foreach (Speller::spell($root, $scale['formula']) as $t) {
            $scaleTones[$t['pc']] = $t;
        }
        $scaleLabel = Pitch::display($root) . ' ' . strtolower($scale['name'][0]) . substr($scale['name'], 1);

        // 1. Parse the notes.
        $events = [];
        $at = 0.0;
        foreach (preg_split('/\s+/', trim($a['notes'] ?? '')) ?: [] as $tok) {
            if ($tok === '' || $tok === '|') {
                continue;
            }
            if (preg_match('/^(?:(r)|([hps])?([1-6])\/(\d{1,2})(?:b(\d{1,2}))?([~*]{0,2}))(?::(\d+(?:\.\d+)?))?([~*]{0,2})$/D', $tok, $m) !== 1) {
                throw new InvalidArgumentException("notes: cannot read \"{$tok}\" (write string/fret:beats, e.g. 3/7:0.5, or r:1 for a rest)");
            }
            $beats = isset($m[7]) && $m[7] !== '' ? (float) $m[7] : 1.0;
            $flags = ($m[6] ?? '') . ($m[8] ?? '');
            if ($beats <= 0 || abs($beats * 4 - round($beats * 4)) > 1e-9 || $beats > 16) {
                throw new InvalidArgumentException("notes: \"{$tok}\": beats must be a multiple of 0.25");
            }
            if ($m[1] === 'r') {
                $events[] = ['kind' => 'rest', 'beats' => $beats, 'start' => $at];
            } else {
                $string = (int) $m[3];
                $fret = (int) $m[4];
                $bend = isset($m[5]) && $m[5] !== '' ? (int) $m[5] : null;
                if ($fret > 22) {
                    throw new InvalidArgumentException("notes: \"{$tok}\": fret {$fret} is past fret 22");
                }
                if ($bend !== null && ($bend <= $fret || $bend > $fret + 3)) {
                    throw new InvalidArgumentException("notes: \"{$tok}\": a bend goes up 1 to 3 frets");
                }
                if (($m[2] ?? '') !== '' && $events === []) {
                    throw new InvalidArgumentException("notes: \"{$tok}\": a hammer-on, pull-off or slide needs a note before it");
                }
                $events[] = [
                    'kind' => 'note', 'beats' => $beats, 'start' => $at, 'string' => $string, 'fret' => $fret, 'bend' => $bend,
                    'tech' => ($m[2] ?? '') !== '' ? $m[2] : null, 'vibrato' => str_contains($flags, '~'), 'chromatic' => str_contains($flags, '*'),
                    'midi' => FretPositions::midi($c->tuning, $string, $bend ?? $fret),
                    'fromMidi' => FretPositions::midi($c->tuning, $string, $fret),
                ];
            }
            $at += $beats;
        }
        if (array_filter($events, static fn (array $e): bool => $e['kind'] === 'note') === []) {
            throw new InvalidArgumentException('notes= has no notes');
        }
        $total = $at;
        if ($chords !== []) {
            $chordTotal = array_sum(array_column($chords, 'beats'));
            if (abs($chordTotal - $total) > 1e-9) {
                throw new InvalidArgumentException("The notes last {$total} beats but the chords last {$chordTotal}");
            }
        }
        // Legato needs the same string; check against the previous sounding note.
        $prev = null;
        foreach ($events as $e) {
            if ($e['kind'] === 'note' && $e['tech'] !== null) {
                if ($prev === null || $prev['string'] !== $e['string']) {
                    throw new InvalidArgumentException("notes: a {$e['tech']} must stay on the string of the note before it ({$e['string']}/{$e['fret']})");
                }
                if ($e['tech'] === 'h' && $e['fret'] <= $prev['fret'] || $e['tech'] === 'p' && $e['fret'] >= $prev['fret']) {
                    throw new InvalidArgumentException("notes: hammer-ons go up the string and pull-offs come down ({$e['string']}/{$e['fret']})");
                }
            }
            if ($e['kind'] === 'note') {
                $prev = $e;
            }
        }

        // 2. Spell and label every note against its chord and the scale.
        $notes = array_keys(array_filter($events, static fn (array $e): bool => $e['kind'] === 'note'));
        foreach ($notes as $k => $i) {
            $e = &$events[$i];
            $chord = null;
            foreach ($chords as $ci => $ch) {
                if ($e['start'] >= $ch['start'] - 1e-9) {
                    $chord = $ch + ['index' => $ci];
                }
            }
            $pc = Pitch::mod12($e['midi']);
            $chordTone = null;
            if ($chord !== null) {
                foreach (Speller::spell($chord['root'], $chord['type']['formula']) as $t) {
                    if ($t['pc'] === $pc) {
                        $chordTone = $t;
                        break;
                    }
                }
            }
            $scaleTone = $scaleTones[$pc] ?? null;
            $where = "{$e['string']}/{$e['fret']}" . ($e['bend'] !== null ? "b{$e['bend']}" : '');
            $chordName = $chord !== null ? self::symbol($chord['root'], $chord['type']['symbol']) : null;
            if ($e['chromatic'] && ($chordTone !== null || $scaleTone !== null)) {
                throw new InvalidArgumentException("notes: {$where} is marked * (chromatic) but it is in {$scaleLabel}" . ($chordName !== null ? " or {$chordName}" : ''));
            }
            if (!$e['chromatic'] && $chordTone === null && $scaleTone === null) {
                throw new InvalidArgumentException("notes: {$where} (" . Pitch::pcName($pc, false) . ") is not in {$scaleLabel}"
                    . ($chordName !== null ? " or {$chordName}" : '') . '; mark it with * if it is a chromatic note');
            }
            if ($chordTone !== null) {
                $note = $chordTone['note'];
            } elseif ($scaleTone !== null) {
                $note = $scaleTone['note'];
            } else {
                $next = null;
                foreach (array_slice($notes, $k + 1) as $j) {
                    $next = $events[$j];
                    break;
                }
                $note = self::approachSpelling($pc, $next, $k > 0 ? $events[$notes[$k - 1]] : null);
            }
            $e['note'] = $note;
            $ref = $chord !== null ? $chord['root'] : $root;
            if ($chordTone !== null) {
                $token = $chordTone['token'];
                $role = $chordTone['role'];
                $kind = 'chord';
            } else {
                $token = self::intervalToken($ref, $note);
                if ($chord !== null) {
                    $token = self::asTension($token);
                    $role = $scaleTone !== null ? 'colour' : 'chromatic';
                    $kind = $scaleTone !== null ? 'scale' : 'chromatic';
                } else {
                    $kind = $scaleTone !== null ? 'scale' : 'chromatic';
                    $role = $scaleTone !== null ? $scaleTone['role'] : 'chromatic';
                    $token = $scaleTone !== null ? $scaleTone['token'] : $token;
                }
            }
            $e['token'] = $token;
            $e['role'] = $role;
            $e['fn'] = $kind;
            $e['chord'] = $chord['index'] ?? null;
            unset($e);
        }

        $chordModels = array_map(static fn (array $ch): array => [
            'symbol' => self::symbol($ch['root'], $ch['type']['symbol']),
            'beats' => $ch['beats'],
            'start' => $ch['start'],
            'tones' => self::comp($ch['root'], $ch['type']['formula']),
        ], $chords);
        $noteCount = count($notes);
        return [
            'type' => 'phrase',
            'title' => $chords !== [] ? implode(' · ', array_unique(array_column($chordModels, 'symbol'))) : $scaleLabel,
            'detail' => $scaleLabel . ', ' . $noteCount . ' notes, ' . self::beatsText($total),
            'bpm' => $bpm,
            'totalBeats' => $total,
            'events' => array_values($events),
            'chords' => $chordModels,
        ];
    }

    /** A chord symbol for display: "Bbmaj7" => "B♭maj7", "F#m7b5" => "F♯m7♭5". */
    public static function symbol(string $root, string $symbol): string
    {
        return Pitch::display($root) . Pitch::display($symbol);
    }

    private static function beatsText(float $b): string
    {
        $s = rtrim(rtrim(number_format($b, 2, '.', ''), '0'), '.');
        $bars = $b / 4;
        return $s . ' beats' . (abs($bars - round($bars)) < 1e-9 ? ' (' . (int) round($bars) . ' bar' . ((int) round($bars) === 1 ? '' : 's') . ' of 4/4)' : '');
    }

    /**
     * How to spell a chromatic note: a white key by its natural name; otherwise as the lower neighbour of
     * the next note (the letter below it, raised),
     * as its upper neighbour (the letter above, lowered), the same against the previous note, else with a
     * sharp when the line rises and a flat when it falls.
     *
     * @param array<string,mixed>|null $next
     * @param array<string,mixed>|null $prev
     */
    public static function approachSpelling(int $pc, ?array $next, ?array $prev): string
    {
        // A white key keeps its natural name: the b3 that leads to the 3 in a blues is C, not B#.
        if (in_array($pc, [0, 2, 4, 5, 7, 9, 11], true)) {
            return Pitch::pcName($pc, false);
        }
        foreach ([$next, $prev] as $n) {
            if ($n === null || !isset($n['note'])) {
                continue;
            }
            $t = Pitch::parse($n['note']);
            foreach ([[-1, 6], [1, 1]] as [$dir, $letterStep]) {
                if (Pitch::mod12($t['pc'] + $dir) !== $pc) {
                    continue;
                }
                $letter = ($t['letter'] + $letterStep) % 7;
                $acc = Pitch::mod12($pc - Pitch::naturalPc($letter));
                $acc = $acc > 6 ? $acc - 12 : $acc;
                if (abs($acc) <= 2) {
                    return Pitch::name($letter, $acc);
                }
            }
        }
        $rising = $next !== null && isset($next['midi'], $prev['midi']) ? $next['midi'] > $prev['midi'] : $next !== null;
        return Pitch::pcName($pc, !$rising);
    }

    /** The interval token from one spelled note up to another: ("A", "C#") => "3", ("D", "C") => "b7". */
    public static function intervalToken(string $from, string $to): string
    {
        $a = Pitch::parse($from);
        $b = Pitch::parse($to);
        $degree = (($b['letter'] - $a['letter'] + 7) % 7) + 1;
        $acc = Pitch::mod12($b['pc'] - $a['pc']) - self::MAJOR[$degree - 1];
        $acc = $acc > 6 ? $acc - 12 : ($acc < -6 ? $acc + 12 : $acc);
        if (!isset(self::ACC[$acc])) {
            throw new InvalidArgumentException("Cannot name the interval {$from} to {$to}");
        }
        return self::ACC[$acc] . $degree;
    }

    /** A non-chord tone named as a tension above the chord: 2 -> 9, 4 -> 11, 6 -> 13 (with accidentals). */
    public static function asTension(string $token): string
    {
        return (string) preg_replace_callback('/^(bb|b|##|#)?([246])$/D', static fn (array $m): string => $m[1] . ((int) $m[2] + 7), $token);
    }

    /**
     * A playable comping voicing for the built-in backing: the root low (E2 to D#3) and up to four other
     * chord tones in close position above it (from E3). The 5th is left out of chords with five or more notes.
     *
     * @return array{bass:int,upper:int[]}
     */
    public static function comp(string $root, string $formula): array
    {
        $pc = Pitch::parse($root)['pc'];
        $bass = 40 + Pitch::mod12($pc - 4);
        $tokens = array_values(array_filter(Formula::parse($formula), static fn (Interval $i): bool => $i->degree !== 1));
        if (count($tokens) >= 4) {
            $tokens = array_values(array_filter($tokens, static fn (Interval $i): bool => $i->degree !== 5));
        }
        $tokens = array_slice($tokens, 0, 4);
        $base = 52 + Pitch::mod12($pc - 4);
        $upper = array_map(static fn (Interval $i): int => $base + Pitch::mod12($i->semitones()), $tokens);
        sort($upper);
        return ['bass' => $bass, 'upper' => $upper];
    }

    /**
     * @param array<string,string> $a
     * @return array<string,mixed>
     */
    private static function backing(array $a, Catalog $c): array
    {
        $p = $c->progressions[$a['progression'] ?? ''] ?? throw new InvalidArgumentException('Unknown progression "' . ($a['progression'] ?? '') . '"');
        $key = self::root($a, 'key');
        $tempo = self::int($a, 'tempo', 80, 40, 240);
        $chords = Harmony::realize($key, $p['steps'], $c->chords);   // throws when the key cannot be spelled
        $out = [];
        foreach ($chords as $ch) {
            $type = $c->chords[$ch['q']];
            $out[] = [
                'symbol' => self::symbol($ch['root'], $type['symbol']),
                'roman' => $ch['roman'],
                'beats' => $ch['beats'],
                'notes' => implode(' ', array_map([Pitch::class, 'display'], $ch['notes'])),
                'tones' => self::comp($ch['root'], $type['formula']),
            ];
        }
        $beats = array_sum(array_column($out, 'beats'));
        $mode = match ($p['tonality']) {
            'minor' => ' minor', 'major' => ' major', default => '',
        };
        return [
            'type' => 'backing',
            'title' => $p['name'] . ' in ' . Pitch::display($key) . $mode,
            'detail' => self::beatsText((float) $beats) . ', looped',
            'tempo' => $tempo,
            'chords' => $out,
            'href' => '/progressions?' . http_build_query(['p' => $p['code'], 'key' => $key], '', '&', PHP_QUERY_RFC3986),
        ];
    }
}
