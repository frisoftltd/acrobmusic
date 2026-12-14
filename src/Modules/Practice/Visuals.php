<?php

declare(strict_types=1);

namespace App\Modules\Practice;

use App\Modules\Lessons\Catalog;
use App\Modules\Lessons\Markdown;
use App\Modules\Lessons\Widgets;
use App\Theory\Harmony;
use App\Theory\Pitch;
use App\Theory\Positions;
use App\Theory\Voicing;
use InvalidArgumentException;
use Throwable;

/**
 * What to look at and listen to for a practice item: tab with sound, fretboard maps and chord shapes,
 * drawn with the lesson widgets. Pure: the tags are worked out from the item, the key of the session
 * and the reference data, and every tag goes through Widgets::build, which checks each note against
 * the theory engine; a tag that fails is left out rather than shown wrong.
 */
final class Visuals
{
    /** Most visuals for one block. */
    public const MAX = 3;

    /**
     * Tab for the seeded technique drills, one tag per step it shows. Fixed positions in A, as the steps say.
     * Notes: string/fret:beats; h, p, s = hammer-on, pull-off, slide into the note; bN = bend to the pitch of
     * fret N; r = release; ~ = vibrato; * = chromatic; + = notes struck together. String 1 is high E.
     */
    private const TECHNIQUE = [
        'tech-slides' => [
            ['root' => 'A', 'scale' => 'minor_pentatonic', 'bpm' => '70', 'notes' => '3/7:1 s3/9:1 s3/7:1 s3/9:1 | s3/7:2 r:2',
                'caption' => 'Step 1. Pick fret 7 once, then slide to 9 and back without picking again. The "s" means slide.'],
            ['root' => 'A', 'scale' => 'minor_pentatonic', 'bpm' => '70', 'notes' => '3/8*:0.5 s3/9:1.5 r:2 | 3/7:0.5 s3/9:1.5 r:2',
                'caption' => 'Step 2. Slide into fret 9 from one fret below, then from two below. Fret 9 lands on the click.'],
            ['root' => 'A', 'scale' => 'minor_pentatonic', 'bpm' => '70', 'notes' => '6/5:0.5 6/8:0.5 5/5:0.5 5/7:0.5 4/5:0.5 4/7:0.5 3/5:0.5 3/7:0.5 | s3/9:0.5 2/8:0.5 2/10:0.5 1/8:0.5 1/10:2',
                'caption' => 'Step 3. Up position 1, slide 7 to 9 on the G string, and carry on in position 2.'],
        ],
        'tech-legato' => [
            ['root' => 'A', 'scale' => 'minor_pentatonic', 'bpm' => '80', 'notes' => '6/5:0.5 h6/8:0.5 5/5:0.5 h5/7:0.5 4/5:0.5 h4/7:0.5 3/5:0.5 h3/7:0.5 | 2/5:0.5 h2/8:0.5 1/5:0.5 h1/8:0.5 r:2',
                'caption' => 'Step 1. Pick the first note on each string, then hammer on ("h") to the second.'],
            ['root' => 'A', 'scale' => 'minor_pentatonic', 'bpm' => '80', 'notes' => '1/8:0.5 p1/5:0.5 2/8:0.5 p2/5:0.5 3/7:0.5 p3/5:0.5 4/7:0.5 p4/5:0.5 | 5/7:0.5 p5/5:0.5 6/8:0.5 p6/5:0.5 r:2',
                'caption' => 'Step 2. Pick the higher note, then pull off ("p") to the lower one. Keep the lower finger down before you pull.'],
            ['root' => 'A', 'scale' => 'minor_pentatonic', 'bpm' => '60', 'notes' => '3/5:0.25 h3/7:0.25 p3/5:0.25 h3/7:0.25 p3/5:0.25 h3/7:0.25 p3/5:0.25 h3/7:0.25 p3/5:0.25 h3/7:0.25 p3/5:0.25 h3/7:0.25 p3/5:0.25 h3/7:0.25 p3/5:0.25 h3/7:0.25 | p3/5:4',
                'caption' => 'Step 3. A trill: pick once, then hammer on and pull off between frets 5 and 7, four notes per click.'],
        ],
        'tech-bends' => [
            ['root' => 'A', 'scale' => 'dorian', 'bpm' => '60', 'notes' => '3/11:2 3/9b11:2 | 3/11:2 3/9b11r:2',
                'caption' => 'Step 1. Play fret 11 to hear the target, then bend fret 9 up until it sounds the same ("b11"). The last one releases back down ("r").'],
            ['root' => 'A', 'scale' => 'dorian', 'bpm' => '60', 'notes' => '2/12:2 2/10b12:2 | 2/12:2 2/10b12r:2',
                'caption' => 'Step 3. The same whole-step bend on the B string: fret 10 bent up to the pitch of fret 12.'],
            ['root' => 'A', 'scale' => 'aeolian', 'bpm' => '60', 'notes' => '3/10:2 3/9b10:2 | 3/10:2 3/9b10r:2',
                'caption' => 'Step 3. A half-step bend: fret 9 bent up only as far as the pitch of fret 10.'],
        ],
        'tech-vibrato' => [
            ['root' => 'A', 'scale' => 'minor_pentatonic', 'bpm' => '70', 'notes' => '2/8~:4 | 3/7~:4',
                'caption' => 'Hold the note and add vibrato ("~"): fret 8 on the B string, then fret 7 on the G string.'],
        ],
        'tech-double-stops' => [
            ['root' => 'A', 'scale' => 'minor_pentatonic', 'bpm' => '80', 'notes' => '3/5+2/5:0.5 3/7+2/8:0.5 3/9+2/10:0.5 3/7+2/8:0.5 3/5+2/5:0.5 3/7+2/8:0.5 3/9+2/10:1 | 3/9+2/10:0.5 3/7+2/8:0.5 3/5+2/5:0.5 3/7+2/8:0.5 3/5+2/5:2',
                'caption' => 'Two notes at once on the G and B strings, up and down the three pairs in eighth notes.'],
        ],
    ];

    /** Fretboard drills: tags with {key}. */
    private const FRETBOARD = [
        'fb-note-names' => [
            ['fretboard', ['root' => 'C', 'scale' => 'major', 'labels' => 'notes', 'caption' => 'The natural notes, the ones with no sharp or flat. Every other note is one fret away from one of these.']],
        ],
        'fb-octaves' => [
            ['fretboard', ['root' => '{key}', 'scale' => 'major', 'tones' => '1', 'labels' => 'notes', 'caption' => 'Every {key} from fret 0 to 12. Look for the octave shapes between them.']],
            ['fretboard', ['root' => '{key}', 'scale' => 'major', 'tones' => '1 5', 'caption' => 'The roots (1) and the 5ths of {key} together.']],
        ],
        'fb-intervals' => [
            ['fretboard', ['root' => '{key}', 'scale' => 'major', 'position' => 'caged-E', 'caption' => 'The intervals from the {key} root in one position. 3 is the major 3rd, 4 the perfect 4th, 5 the perfect 5th.']],
        ],
        'fb-caged' => [
            ['fretboard', ['root' => '{key}', 'chord' => 'maj', 'caption' => 'All the {key} major chord tones on the neck. The five CAGED chord shapes are hiding in here, one after another.']],
            ['fretboard', ['root' => '{key}', 'scale' => 'major', 'position' => 'caged-E', 'caption' => 'The major scale inside one of the windows (the E shape).']],
        ],
        'fb-pentatonic-positions' => [
            ['fretboard', ['root' => '{key}', 'scale' => 'minor_pentatonic', 'caption' => '{key} minor pentatonic on the whole neck. The five positions join end to end.']],
        ],
        'fb-scale-positions' => [
            ['fretboard', ['root' => '{key}', 'scale' => 'major', 'position' => '3nps-1', 'caption' => 'The first three-notes-per-string pattern.']],
        ],
        'fb-triad-inversions' => [
            ['fretboard', ['root' => '{key}', 'chord' => 'maj', 'frets' => '0-15', 'caption' => '{key} major triad tones on the neck. On strings 3, 2 and 1, every group of three neighbouring notes is a triad shape.']],
        ],
        'fb-arpeggio-positions' => [
            ['fretboard', ['root' => '{key}', 'chord' => 'm7', 'position' => 'caged-E', 'caption' => 'The {key}m7 arpeggio in the E-shape window.']],
        ],
        'fb-connecting' => [
            ['fretboard', ['root' => '{key}', 'scale' => 'major', 'caption' => '{key} major on the whole neck. Plan a path from the lowest note to the highest.']],
        ],
    ];

    /** The scale to show for soloing over each curated progression (the key is its root). */
    private const PROG_SCALE = [
        'major-ii-v-i' => 'major', 'i-vi-ii-v' => 'major', 'iii-vi-ii-v' => 'major', 'ii-subv-i' => 'major',
        'latin-montuno-i-iv-v-iv' => 'major', 'rnb-iv-iii-vi' => 'major', 'rnb-ii9-v13-imaj9' => 'major',
        'i-iv-v' => 'major_pentatonic', 'pop-i-v-vi-iv' => 'major_pentatonic',
        'blues-12-bar' => 'minor_blues', 'blues-minor' => 'minor_blues',
        'minor-ii-v-i' => 'harmonic_minor', 'andalusian' => 'harmonic_minor',
        'dorian-vamp' => 'dorian', 'mixolydian-vamp' => 'mixolydian',
    ];

    /** A scale that holds each arpeggio's chord, for the tab's scale label. */
    private const ARP_SCALE = [
        'maj' => 'major', 'maj7' => 'major', 'min' => 'aeolian', 'm7' => 'dorian', '7' => 'mixolydian',
        'm7b5' => 'locrian', 'dim' => 'locrian', 'dim7' => 'dim_whole_half', 'aug' => 'whole_tone', 'mMaj7' => 'melodic_minor',
    ];

    /** Movable voicings, tried first when a chord shape is chosen. */
    private const VOICING_ORDER = ['caged-e', 'caged-a', 'root6', 'root5', 'drop2-root5', 'drop2-root4', 'drop3-root6', 'shell-root6', 'shell-root5', 'caged-c', 'caged-g', 'caged-d'];

    /**
     * The widget models for one item.
     *
     * @param array{block:string,skill_code:string,kind:string,chord_code:?string,scale_code:?string,exercise_code:string,lesson_slug:?string,backing:?array} $it
     * @param string|null $lessonMd the lesson section to take widgets from (Practical exercise, or Backing track for "apply")
     * @return array<int,array<string,mixed>> widget models (Widgets::build output)
     */
    public static function forItem(array $it, string $key, Catalog $c, ?string $lessonMd = null): array
    {
        $tags = self::tags($it, $key, $c, $lessonMd);
        $out = [];
        foreach ($tags as [$name, $attrs]) {
            if (count($out) >= self::MAX) {
                break;
            }
            foreach ($attrs as $k => $v) {
                $attrs[$k] = str_replace('{key}', $k === 'caption' ? Pitch::display($key) : $key, (string) $v);
            }
            try {
                $out[] = Widgets::build($name, $attrs, $c);
            } catch (InvalidArgumentException) {
                continue; // a tag that does not fit this key is left out, never shown wrong
            }
        }
        return $out;
    }

    /** @return array<int,array{0:string,1:array<string,string>}> */
    public static function tags(array $it, string $key, Catalog $c, ?string $lessonMd = null): array
    {
        $block = $it['block'];
        $code = $it['skill_code'];
        $kind = $it['kind'];
        if (str_starts_with($it['exercise_code'], 'lesson:')) {
            $tags = [];
            foreach (Markdown::widgets((string) $lessonMd) as $w) {
                if ($w['name'] !== 'backing') {
                    $tags[] = [$w['name'], $w['attrs']];
                }
            }
            if ($block === 'apply' && $tags === []) {
                return self::forBacking($it['backing'], $c);
            }
            return $tags;
        }
        if ($block === 'apply' || $kind === 'improvisation') {
            $tags = self::forBacking($it['backing'], $c);
            if ($code === 'impro-level-1' && $tags !== []) {
                return [['fretboard', ['root' => '{key}', 'scale' => 'minor_pentatonic', 'position' => 'pent-1', 'tones' => '1 b3 4',
                    'caption' => 'Your three notes: the root (1), the minor 3rd (b3) and the 4th (4), in one position.']]];
            }
            return $tags;
        }
        if (isset(self::TECHNIQUE[$code])) {
            return array_map(static fn (array $a): array => ['phrase', $a], self::TECHNIQUE[$code]);
        }
        if ($code === 'tech-octaves') {
            return [['phrase', self::octaves($key)]];
        }
        if (isset(self::FRETBOARD[$code])) {
            $tags = self::FRETBOARD[$code];
            $line = match ($code) {
                'fb-pentatonic-positions' => self::scaleLine($key, 'minor_pentatonic', 'pent-1', $c),
                'fb-scale-positions' => self::scaleLine($key, 'major', '3nps-1', $c),
                'fb-arpeggio-positions' => self::arpeggioLine($key, 'm7', $c),
                default => null,
            };
            if ($line !== null) {
                $tags[] = ['phrase', $line];
            }
            return $tags;
        }
        if ($code === 'fb-chord-inversions') {
            return self::chordShapes($key, 'maj7', $c, ['drop2-root4', 'drop2-root5', 'drop3-root6'], 'One of the {key}maj7 shapes. Name each note: root, 3, 5 or 7.');
        }
        return match ($kind) {
            'scale', 'mode' => self::scaleTags($key, (string) $it['scale_code'], $c),
            'arpeggio' => self::arpeggioTags($key, (string) $it['chord_code'], $c),
            'chord' => self::chordShapes($key, (string) $it['chord_code'], $c, null, 'One shape of {key}%s. Play it slowly and name each note.'),
            'progression', 'style' => self::progressionShapes($it['backing'], $key, $c),
            'ear' => match ($code) {
                'ear-singing-scales' => [['phrase', ['root' => '{key}', 'scale' => 'major', 'bpm' => '60',
                    'notes' => self::quarterLine($key, 'major', $c),
                    'caption' => 'Play a note, then sing it. The major scale up and back down, one note per click.']]],
                'ear-sing-then-play', 'ear-melody-notes' => self::forBacking($it['backing'], $c),
                default => [],
            },
            default => [],
        };
    }

    // ---------- soloing ----------

    /** @return array<int,array{0:string,1:array<string,string>}> the notes to use over a backing */
    private static function forBacking(?array $backing, Catalog $c): array
    {
        if ($backing === null) {
            return [];
        }
        if (isset($backing['progression'])) {
            $scale = self::PROG_SCALE[(string) $backing['progression']] ?? null;
            if ($scale === null) {
                return [];
            }
            return [['fretboard', ['root' => '{key}', 'scale' => $scale, 'position' => self::position($scale, $c),
                'caption' => 'Notes to use over this backing. Squares are the root: end your phrases there or on a round dot (3, 5, 7).']]];
        }
        if (isset($backing['scale_name'])) {
            foreach ($c->scales as $s) {
                if (strcasecmp($s['name'], (string) $backing['scale_name']) === 0) {
                    return [['fretboard', ['root' => '{key}', 'scale' => $s['code'], 'position' => self::position($s['code'], $c),
                        'caption' => 'Notes to use over this backing. Squares are the root.']]];
                }
            }
        }
        if (isset($backing['vamp']) && isset($c->chords[(string) $backing['vamp']])) {
            return [['fretboard', ['root' => '{key}', 'chord' => (string) $backing['vamp'], 'position' => 'caged-E',
                'caption' => 'The chord tones of the backing chord: safe notes to land on.']]];
        }
        return [];
    }

    private static function position(string $scale, Catalog $c): string
    {
        $formula = $c->scales[$scale]['formula'] ?? '';
        $n = count(preg_split('/\s+/', trim($formula)) ?: []);
        return match (true) {
            in_array($scale, ['minor_pentatonic', 'major_pentatonic', 'minor_blues', 'major_blues'], true) => 'pent-1',
            $n === 7 => '3nps-1',
            default => 'caged-E',
        };
    }

    // ---------- scales and arpeggios ----------

    /** @return array<int,array{0:string,1:array<string,string>}> */
    private static function scaleTags(string $key, string $scale, Catalog $c): array
    {
        if (!isset($c->scales[$scale])) {
            return [];
        }
        $pos = self::position($scale, $c);
        $tags = [['fretboard', ['root' => '{key}', 'scale' => $scale, 'position' => $pos,
            'caption' => 'Where the notes are. Squares are the root; the labels are the scale degrees.']]];
        $line = self::scaleLine($key, $scale, $pos, $c);
        if ($line !== null) {
            $tags[] = ['phrase', $line];
        }
        return $tags;
    }

    /** @return array<int,array{0:string,1:array<string,string>}> */
    private static function arpeggioTags(string $key, string $chord, Catalog $c): array
    {
        if (!isset($c->chords[$chord])) {
            return [];
        }
        $tags = [['fretboard', ['root' => '{key}', 'chord' => $chord, 'position' => 'caged-E',
            'caption' => 'The arpeggio in the E-shape window. Squares are the root.']]];
        $line = self::arpeggioLine($key, $chord, $c);
        if ($line !== null) {
            $tags[] = ['phrase', $line];
        }
        return $tags;
    }

    /** Up and down a scale position in eighth notes. @return array<string,string>|null */
    private static function scaleLine(string $key, string $scale, string $position, Catalog $c): ?array
    {
        $cells = self::cells($key, $c->scales[$scale]['formula'] ?? '', 'scale', $position, $c);
        if ($cells === []) {
            return null;
        }
        return ['root' => '{key}', 'scale' => $scale, 'bpm' => '70', 'notes' => self::upDown($cells, 0.5),
            'caption' => 'Up and down the position, two notes per click (eighth notes). Press Play to hear it, slow it down if you need to.'];
    }

    /** @return array<string,string>|null */
    private static function arpeggioLine(string $key, string $chord, Catalog $c): ?array
    {
        $type = $c->chords[$chord] ?? null;
        if ($type === null) {
            return null;
        }
        $cells = self::cells($key, $type['formula'], 'chord', 'caged-E', $c);
        if ($cells === []) {
            return null;
        }
        $notes = self::upDown($cells, 0.5);
        $beats = self::beats($notes);
        return ['root' => '{key}', 'scale' => self::ARP_SCALE[$chord] ?? 'major', 'bpm' => '70', 'chords' => $key . $type['symbol'] . ':' . $beats,
            'notes' => $notes, 'caption' => 'The arpeggio up and back down, one note at a time, two per click.'];
    }

    /** One note per beat, up and down the first CAGED window, ending on the root. */
    private static function quarterLine(string $key, string $scale, Catalog $c): string
    {
        $cells = self::cells($key, $c->scales[$scale]['formula'] ?? '', 'scale', 'caged-E', $c);
        $rootPc = Pitch::parse($key)['pc'];
        // Start and end on the lowest root of the window, one octave up and back.
        $lowRoot = null;
        foreach ($cells as $cell) {
            if (Pitch::mod12($cell['midi']) === $rootPc) {
                $lowRoot = $cell['midi'];
                break;
            }
        }
        if ($lowRoot === null) {
            return '';
        }
        $octave = array_values(array_filter($cells, static fn (array $x): bool => $x['midi'] >= $lowRoot && $x['midi'] <= $lowRoot + 12));
        return self::upDown($octave, 1.0);
    }

    /**
     * Cells of a position, one per pitch, low to high.
     *
     * @return array<int,array{string:int,fret:int,midi:int}>
     */
    private static function cells(string $key, string $formula, string $kind, string $position, Catalog $c): array
    {
        if ($formula === '') {
            return [];
        }
        try {
            foreach (Positions::forShape($c->tuning, $key, $formula, $kind) as $p) {
                if ($p['id'] === $position) {
                    $cells = $p['cells'];
                    usort($cells, static fn (array $a, array $b): int => [$a['midi'], -$a['string']] <=> [$b['midi'], -$b['string']]);
                    $out = [];
                    $seen = [];
                    foreach ($cells as $cell) {
                        if (!isset($seen[$cell['midi']])) {
                            $seen[$cell['midi']] = true;
                            $out[] = $cell;
                        }
                    }
                    return $out;
                }
            }
        } catch (Throwable) {
            return [];
        }
        return [];
    }

    /** Up then down, the last note held to fill the bar. @param array<int,array{string:int,fret:int,midi:int}> $cells */
    private static function upDown(array $cells, float $each): string
    {
        $seq = array_merge($cells, array_reverse(array_slice($cells, 0, -1)));
        $tokens = [];
        $at = 0.0;
        $n = count($seq);
        foreach ($seq as $i => $cell) {
            $beats = $each;
            if ($i === $n - 1) {
                $end = ceil(($at + $each) / 4) * 4;
                $beats = max($each, $end - $at);
            }
            $tokens[] = $cell['string'] . '/' . $cell['fret'] . ':' . self::num($beats);
            $at += $beats;
            if (abs(fmod($at, 4.0)) < 1e-9 && $i < $n - 1) {
                $tokens[] = '|';
            }
        }
        return implode(' ', $tokens);
    }

    private static function beats(string $notes): string
    {
        $total = 0.0;
        foreach (preg_split('/\s+/', $notes) ?: [] as $t) {
            if (preg_match('/:(\d+(?:\.\d+)?)$/', $t, $m) === 1) {
                $total += (float) $m[1];
            }
        }
        return self::num($total);
    }

    private static function num(float $v): string
    {
        return rtrim(rtrim(sprintf('%.2F', $v), '0'), '.');
    }

    // ---------- technique ----------

    /** The major scale in octaves on strings 5 and 3 (or 6 and 4), one octave up and down. @return array<string,string> */
    private static function octaves(string $key): array
    {
        $pc = Pitch::parse($key)['pc'];
        $onA = Pitch::mod12($pc - 9);
        [$low, $high, $root] = $onA <= 6 ? [5, 3, $onA] : [6, 4, Pitch::mod12($pc - 4)];
        $up = [0, 2, 4, 5, 7, 9, 11, 12];
        $seq = array_merge($up, array_reverse(array_slice($up, 0, -1)));
        $tokens = [];
        foreach ($seq as $i => $s) {
            $f = $root + $s;
            $tokens[] = "{$low}/{$f}+{$high}/" . ($f + 2) . ':' . ($i === count($seq) - 1 ? '2' : '1');
            if (($i + 1) % 4 === 0 && $i < count($seq) - 1) {
                $tokens[] = '|';
            }
        }
        return ['root' => '{key}', 'scale' => 'major', 'bpm' => '70', 'notes' => implode(' ', $tokens),
            'caption' => 'The {key} major scale in octaves, strings ' . $low . ' and ' . $high . '. The string in between stays silent: touch it lightly with the first finger.'];
    }

    // ---------- chords and progressions ----------

    /**
     * Up to two shapes of a chord in different parts of the neck.
     *
     * @param string[]|null $only voicing codes to choose from
     * @return array<int,array{0:string,1:array<string,string>}>
     */
    private static function chordShapes(string $key, string $chord, Catalog $c, ?array $only, string $caption): array
    {
        $type = $c->chords[$chord] ?? null;
        if ($type === null) {
            return [];
        }
        $text = sprintf($caption, $type['symbol']);
        $out = [];
        $usedFrets = [];
        foreach ([3, 8] as $near) {
            $pick = self::nearestVoicing($key, $chord, $near, $c, $only, array_column($out, 'voicing'));
            if ($pick !== null && !in_array($pick['fret'], $usedFrets, true)) {
                $out[] = ['voicing' => $pick['code'], 'fret' => $pick['fret']];
                $usedFrets[] = $pick['fret'];
            }
        }
        if ($out === []) {
            // No stored shape fits this root: show the chord tones in one position instead.
            return [['fretboard', ['root' => '{key}', 'chord' => $chord, 'position' => 'caged-E',
                'caption' => 'The notes of {key}' . $type['symbol'] . ' in one position. Pick three or four on neighbouring strings to make a shape.']]];
        }
        return array_map(static fn (array $p): array => ['chord', ['root' => '{key}', 'chord' => $chord, 'voicing' => $p['voicing'], 'fret' => (string) $p['fret'], 'caption' => $text]], $out);
    }

    /** @return array<int,array{0:string,1:array<string,string>}> each chord of a progression, played near fret 5 */
    private static function progressionShapes(?array $backing, string $key, Catalog $c): array
    {
        $prog = $c->progressions[(string) ($backing['progression'] ?? '')] ?? null;
        if ($prog === null) {
            return [];
        }
        try {
            $chords = Harmony::realize($key, $prog['steps'], $c->chords);
        } catch (Throwable) {
            return [];
        }
        $out = [];
        $seen = [];
        foreach ($chords as $ch) {
            $id = $ch['root'] . ':' . $ch['q'];
            if (isset($seen[$id]) || !in_array($ch['root'], Pitch::ROOTS, true)) {
                continue;
            }
            $seen[$id] = true;
            $pick = self::nearestVoicing($ch['root'], $ch['q'], 5, $c, null, []);
            if ($pick !== null) {
                $out[] = ['chord', ['root' => $ch['root'], 'chord' => $ch['q'], 'voicing' => $pick['code'], 'fret' => (string) $pick['fret'],
                    'caption' => $ch['roman'] . ' chord']];
            }
            if (count($out) >= self::MAX) {
                break;
            }
        }
        return $out;
    }

    /**
     * The stored voicing of a chord whose root fret is nearest a fret, movable shapes first.
     *
     * @param string[]|null $only
     * @param string[] $not
     * @return array{code:string,fret:int}|null
     */
    private static function nearestVoicing(string $root, string $chord, int $near, Catalog $c, ?array $only, array $not): ?array
    {
        $type = $c->chords[$chord] ?? null;
        $rows = $c->voicings[$chord] ?? [];
        if ($type === null || $rows === []) {
            return null;
        }
        $codes = array_keys($rows);
        usort($codes, static function (string $a, string $b): int {
            $ia = array_search($a, self::VOICING_ORDER, true);
            $ib = array_search($b, self::VOICING_ORDER, true);
            return [$ia === false ? 99 : $ia, $a] <=> [$ib === false ? 99 : $ib, $b];
        });
        $best = null;
        foreach ($codes as $code) {
            if (($only !== null && !in_array($code, $only, true)) || in_array($code, $not, true)) {
                continue;
            }
            try {
                $v = Voicing::fromRow($rows[$code]);
                if ($v->check($type['formula'], $type['essential_tones'], $c->tuning) !== []) {
                    continue;
                }
                foreach ($v->rootFrets($root, $c->tuning, 15) as $f) {
                    $d = abs($f - $near);
                    if ($best === null || $d < $best['d']) {
                        $best = ['code' => $code, 'fret' => $f, 'd' => $d];
                    }
                }
            } catch (Throwable) {
                continue;
            }
        }
        return $best === null ? null : ['code' => $best['code'], 'fret' => $best['fret']];
    }
}
