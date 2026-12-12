<?php

declare(strict_types=1);

namespace App\Modules\Progressions;

use App\Modules\Fretboard\FretboardService;
use App\Theory\FretPositions;
use App\Theory\Harmony;
use App\Theory\Pitch;
use InvalidArgumentException;
use UnexpectedValueException;

/**
 * The progressions page: a curated progression spelled in any key with Roman numerals, and the
 * chords of a key (triads and sevenths of six scales). The page script adds chord diagrams chosen
 * for smooth hand movement and playback. Everything is spelled by the tested Theory classes.
 */
final class ProgressionsService
{
    public const DEFAULT_PROGRESSION = 'major-ii-v-i';

    /** Scales offered for "chords in this key", in order: code => label. */
    public const SCALES = [
        'major' => 'Major (Ionian)', 'dorian' => 'Dorian', 'mixolydian' => 'Mixolydian',
        'aeolian' => 'Natural minor (Aeolian)', 'harmonic_minor' => 'Harmonic minor', 'melodic_minor' => 'Melodic minor',
    ];

    /** The scale each progression's harmony comes from, shown first. */
    private const TONALITY_SCALE = ['major' => 'major', 'minor' => 'aeolian', 'blues' => 'mixolydian', 'modal' => 'dorian'];
    private const MODAL_SCALE = ['dorian-vamp' => 'dorian', 'mixolydian-vamp' => 'mixolydian'];
    private const KEY_WORD = ['major' => 'major', 'aeolian' => 'minor', 'dorian' => 'Dorian', 'mixolydian' => 'Mixolydian', 'harmonic_minor' => 'minor', 'melodic_minor' => 'minor'];

    /** "Play around" choices: fret the voice leading starts near => label. */
    public const NEAR = [2 => 'Open position and frets 1 to 4', 5 => 'Around fret 5', 8 => 'Around fret 8'];

    public const STYLES = [
        'general' => 'General', 'jazz' => 'Jazz', 'latin' => 'Latin', 'blues_rock' => 'Blues and rock',
        'rnb_soul' => 'R&B and soul', 'pop_fusion' => 'Pop and fusion',
    ];

    public function __construct(private readonly ProgressionsRepository $repo)
    {
    }

    public static function href(string $code, ?string $key = null): string
    {
        $q = ['p' => $code];
        if ($key !== null) {
            $q['key'] = $key;
        }
        return '/progressions?' . http_build_query($q, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * @param array<string,mixed> $query
     * @return array<string,mixed>
     */
    public function page(array $query): array
    {
        $progs = [];
        foreach ($this->repo->progressions() as $p) {
            $steps = json_decode((string) $p['steps'], true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($steps) || $steps === []) {
                throw new UnexpectedValueException("Progression {$p['code']} has no steps");
            }
            $progs[(string) $p['code']] = ['steps' => $steps] + $p;
        }
        if ($progs === []) {
            throw new UnexpectedValueException('No curated progressions in the database');
        }
        $types = [];
        foreach ($this->repo->chordTypes() as $c) {
            $types[(string) $c['code']] = $c;
        }
        $scales = $this->repo->scales(array_keys(self::SCALES));
        $strings = $this->repo->standardTuning();
        if ($strings === null) {
            throw new UnexpectedValueException('The standard tuning is missing');
        }
        $tuning = FretPositions::parseTuning($strings);

        $code = self::pick($query, 'p', array_keys($progs)) ?? (isset($progs[self::DEFAULT_PROGRESSION]) ? self::DEFAULT_PROGRESSION : array_key_first($progs));
        $prog = $progs[$code];
        $tonality = (string) $prog['tonality'];
        $key = self::pick($query, 'key', Pitch::ROOTS) ?? ($tonality === 'major' ? 'C' : 'A');
        $scaleDefault = self::MODAL_SCALE[$code] ?? self::TONALITY_SCALE[$tonality] ?? 'major';
        $scaleCode = self::pick($query, 'scale', array_keys(self::SCALES)) ?? $scaleDefault;
        $nearRaw = $query['near'] ?? null;
        $near = is_string($nearRaw) && isset(self::NEAR[(int) $nearRaw]) && (string) (int) $nearRaw === $nearRaw ? (int) $nearRaw : 2;

        $chords = [];
        $error = null;
        try {
            $chords = Harmony::realize($key, $prog['steps'], $types);
        } catch (InvalidArgumentException $e) {
            $error = "This progression cannot be spelled from {$key} without triple sharps or flats. Choose another key.";
        }
        $suggest = null;
        $other = Pitch::ENHARMONIC[$key] ?? null;
        if ($other !== null) {
            $mine = Harmony::doubleCount($key, $prog['steps'], $types);
            if ($mine > 0 && Harmony::doubleCount($other, $prog['steps'], $types) < $mine) {
                $suggest = $other;
            }
        }

        $beats = 0;
        $timeline = [];
        foreach ($chords as $c) {
            $beats += $c['beats'];
            $timeline[] = $c + [
                'formula' => (string) $types[$c['q']]['formula'],
                'display' => Pitch::display($c['root']) . Pitch::display((string) $types[$c['q']]['symbol']),
                'notesDisplay' => implode(' ', array_map([Pitch::class, 'display'], $c['notes'])),
                'fretboard' => FretboardService::href('chord', $c['q'], self::rootForLink($c['root'])),
            ];
        }

        $scale = $scales[$scaleCode] ?? null;
        $diatonic = [];
        if ($scale !== null) {
            $list = array_values($types);
            $triads = Harmony::diatonicChords($key, (string) $scale['formula'], 3, $list);
            $sevenths = Harmony::diatonicChords($key, (string) $scale['formula'], 4, $list);
            foreach ($triads as $i => $t) {
                $s = $sevenths[$i];
                $diatonic[] = [
                    'deg' => Pitch::display($t['deg']), 'note' => Pitch::display($t['root']),
                    'triad' => self::chordCell($t), 'seventh' => self::chordCell($s),
                ];
            }
        }

        $groups = [];
        foreach ($progs as $p) {
            $groups[self::STYLES[(string) $p['style']] ?? ucfirst((string) $p['style'])][] = ['code' => (string) $p['code'], 'label' => self::title((string) $p['name'])];
        }

        $voicings = FretboardService::checkedVoicings(
            array_values(array_filter($this->repo->voicings(), static fn (array $v): bool => (string) $v['tuning_code'] === 'standard')),
            $types,
            ['standard' => $tuning]
        );
        $used = array_unique(array_column($chords, 'q'));
        $voicings = array_values(array_filter($voicings, static fn (array $v): bool => in_array($v['chord'], $used, true)));

        $keyName = Pitch::display($key) . ' ' . (match ($tonality) {
            'major' => 'major',
            'minor' => 'minor',
            'blues' => 'blues',
            default => self::KEY_WORD[$scaleDefault] ?? $tonality,
        });

        return [
            'progressions' => $groups,
            'roots' => array_map(static fn (string $r): array => ['value' => $r, 'label' => Pitch::display($r)], Pitch::ROOTS),
            'scales' => self::SCALES,
            'near' => self::NEAR,
            'selected' => ['p' => $code, 'key' => $key, 'scale' => $scaleCode, 'near' => $near],
            'name' => self::title((string) $prog['name']),
            'keyName' => $keyName,
            'style' => self::STYLES[(string) $prog['style']] ?? (string) $prog['style'],
            'meter' => (string) $prog['meter'],
            'length' => (string) $prog['meter'] === '4/4' && $beats % 4 === 0 ? ($beats / 4) . ($beats === 4 ? ' bar' : ' bars') : $beats . ' beats',
            'notes' => $prog['notes'] === null ? null : (string) $prog['notes'],
            'chords' => $timeline,
            'error' => $error,
            'suggest' => $suggest,
            'suggestLabel' => $suggest === null ? null : Pitch::display($suggest),
            'scaleName' => Pitch::display($key) . ' ' . self::SCALES[$scaleCode],
            'diatonic' => $diatonic,
            'json' => FretboardService::json([
                'tuning' => $tuning,
                'near' => $near,
                'chords' => array_map(static fn (array $c): array => [
                    'root' => $c['root'], 'q' => $c['q'], 'formula' => $c['formula'], 'symbol' => $c['symbol'],
                    'roman' => $c['roman'], 'beats' => $c['beats'],
                ], $timeline),
                'voicings' => $voicings,
            ]),
        ];
    }

    /**
     * @param array{code:?string,symbol:string,notes:string[],roman:string,root:string} $c
     * @return array{symbol:string,roman:string,notes:string,href:?string}
     */
    private static function chordCell(array $c): array
    {
        return [
            'symbol' => $c['symbol'] === '' ? '' : Pitch::display($c['root']) . Pitch::display(substr($c['symbol'], strlen($c['root']))),
            'roman' => $c['roman'],
            'notes' => implode(' ', array_map([Pitch::class, 'display'], $c['notes'])),
            'href' => $c['code'] === null ? null : FretboardService::href('chord', $c['code'], self::rootForLink($c['root'])),
        ];
    }

    /** A progression name for display: "i-bVII-bVI-V" => "i-♭VII-♭VI-V", "bII7" => "♭II7". */
    public static function title(string $name): string
    {
        return (string) preg_replace('/(?<![A-Za-z])b(?=[IV])/', '♭', Pitch::display($name));
    }

    /** The fretboard offers 17 root spellings; other spellings (E#, Cb, F##) link by the plain name of the same pitch. */
    private static function rootForLink(string $root): string
    {
        if (in_array($root, Pitch::ROOTS, true)) {
            return $root;
        }
        $p = Pitch::parse($root);
        return Pitch::pcName($p['pc'], $p['accidental'] < 0);
    }

    /**
     * @param array<string,mixed> $query
     * @param string[] $allowed
     */
    private static function pick(array $query, string $key, array $allowed): ?string
    {
        $v = $query[$key] ?? null;
        return is_string($v) && in_array($v, $allowed, true) ? $v : null;
    }
}
