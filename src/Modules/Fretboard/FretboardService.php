<?php

declare(strict_types=1);

namespace App\Modules\Fretboard;

use App\Theory\FretPositions;
use App\Theory\Pitch;
use App\Theory\Quality;
use App\Theory\Speller;
use App\Theory\Voicing;
use UnexpectedValueException;

/**
 * Builds the fretboard page model and the JSON the page script reads.
 * Every formula and tuning is checked here, so a bad row fails loudly instead of drawing wrong notes.
 */
final class FretboardService
{
    public const DEFAULT_ROOT = 'A';
    public const DEFAULT_SHAPE = 'scale:minor_pentatonic';
    public const DEFAULT_TUNING = 'standard';
    /** Fret counts offered on the page (users.fret_count allows 12 to 24). */
    public const FRET_CHOICES = [12, 15, 24];
    /** Page label mode => users.label_mode. "none" is kept in the browser only. */
    public const LABEL_MODES = ['notes' => 'note', 'intervals' => 'interval'];

    public function __construct(private readonly FretboardRepository $repo)
    {
    }

    /** Link to the fretboard with a chord ("chord") or scale ("scale") already chosen, and optionally a position. */
    public static function href(string $kind, string $code, ?string $root = null, ?string $position = null): string
    {
        $q = $root === null ? [] : ['root' => $root];
        $q['shape'] = $kind . ':' . $code;
        if ($position !== null) {
            $q['position'] = $position;
        }
        return '/fretboard?' . http_build_query($q, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * The stored voicings that pass the theory and fingering check, ready for the page JSON.
     * A row that fails is left out (bin/verify-voicings.php names it), so a bad row never draws a wrong chord.
     *
     * @param array<int,array<string,mixed>> $rows from FretboardRepository::voicings()
     * @param array<string,array{formula:string}> $chordsByCode
     * @param array<string,int[]> $tuningsByCode
     * @param string[] $rejected receives "chord code: reason" for each row left out
     * @return array<int,array<string,mixed>>
     */
    public static function checkedVoicings(array $rows, array $chordsByCode, array $tuningsByCode, array &$rejected = []): array
    {
        $out = [];
        foreach ($rows as $r) {
            $chord = $chordsByCode[(string) $r['chord_code']] ?? null;
            $tuning = $tuningsByCode[(string) $r['tuning_code']] ?? null;
            if ($chord === null || $tuning === null) {
                $rejected[] = "{$r['chord_code']} {$r['code']}: unknown chord or tuning";
                continue;
            }
            try {
                $errors = Voicing::fromRow($r)->check((string) $chord['formula'], (string) $chord['essential_tones'], $tuning);
            } catch (\InvalidArgumentException $e) {
                $errors = [$e->getMessage()];
            }
            if ($errors !== []) {
                $rejected[] = "{$r['chord_code']} {$r['code']}: " . implode('; ', $errors);
                continue;
            }
            $out[] = [
                'chord' => (string) $r['chord_code'], 'code' => (string) $r['code'], 'name' => (string) $r['name'],
                'tuning' => (string) $r['tuning_code'], 'system' => (string) $r['voicing_system'],
                'caged' => $r['caged_shape'] === null ? null : (string) $r['caged_shape'],
                'inversion' => (int) $r['inversion'], 'root_string' => (int) $r['root_string'], 'is_movable' => (int) $r['is_movable'],
                'fixed_root' => $r['fixed_root'] === null ? null : (string) $r['fixed_root'],
                'frets' => (string) $r['frets'], 'fingers' => (string) $r['fingers'], 'difficulty' => (int) $r['difficulty'],
            ];
        }
        return $out;
    }

    /**
     * @param array<string,mixed> $query the request's query string
     * @return array<string,mixed>
     */
    public function page(int $userId, array $query): array
    {
        $tunings = [];
        foreach ($this->repo->tunings($userId) as $t) {
            $tunings[] = ['code' => (string) $t['code'], 'name' => (string) $t['name'], 'strings' => FretPositions::parseTuning((string) $t['strings'])];
        }
        if ($tunings === []) {
            throw new UnexpectedValueException('No tunings in the database');
        }

        $shapes = [];
        foreach ($this->repo->chordTypes() as $c) {
            $shapes[] = [
                'id' => 'chord:' . $c['code'], 'kind' => 'chord', 'group' => 'Chords', 'code' => (string) $c['code'],
                'name' => (string) $c['name'], 'symbol' => (string) $c['symbol'], 'formula' => (string) $c['formula'],
                'essential_tones' => (string) ($c['essential_tones'] ?? $c['formula']),
                'label' => $c['name'] . ((string) $c['symbol'] === '' ? '' : ' (' . Pitch::display((string) $c['symbol']) . ')'),
            ];
        }
        foreach ($this->repo->scaleTypes() as $s) {
            // Same split as the skills: parent scales, Ionian, Aeolian and non-modal scales are scales; the rest are modes.
            $isScale = in_array($s['code'], ['major', 'aeolian'], true) || (int) $s['is_mode'] === 0 || (int) $s['mode_degree'] === 1;
            $label = (string) $s['name'];
            // Say major or minor where the name does not ("Blues scale · minor", "Dorian · minor").
            $quality = Quality::of((string) $s['formula']);
            if ($quality !== Quality::Other && stripos($label, $quality->value) === false) {
                $label .= ' · ' . $quality->value;
            }
            if (!$isScale && $s['parent_name'] !== null) {
                $label .= ' (mode ' . (int) $s['mode_degree'] . ' of ' . $s['parent_name'] . ')';
            }
            $shapes[] = [
                'id' => 'scale:' . $s['code'], 'kind' => 'scale', 'group' => $isScale ? 'Scales' : 'Modes', 'code' => (string) $s['code'],
                'name' => (string) $s['name'], 'symbol' => '', 'formula' => (string) $s['formula'], 'label' => Pitch::display($label),
            ];
        }
        foreach ($shapes as $shape) {
            // Fails on a bad token or a spelling that would need a triple accidental.
            foreach (Pitch::ROOTS as $root) {
                Speller::spell($root, $shape['formula']);
            }
        }

        $qualities = [];
        foreach ($shapes as $i => $shape) {
            $q = Quality::explain($shape['formula']);
            $qualities[$shape['id']] = $q['quality']->value;
            $shapes[$i] += ['quality' => $q['quality']->value, 'badge' => $q['badge'], 'why' => $q['why']];
        }
        foreach ($shapes as $i => $shape) {
            $shapes[$i]['swap'] = QualitySwap::targets($shape['id'], $qualities);
        }

        $shapeIds = array_column($shapes, 'id');
        $tuningCodes = array_column($tunings, 'code');
        $root = self::pick($query, 'root', Pitch::ROOTS);
        $shape = self::pick($query, 'shape', array_merge([''], $shapeIds));
        $tuning = self::pick($query, 'tuning', $tuningCodes);
        $drill = ($query['drill'] ?? null) === '1';
        $position = $query['position'] ?? null;
        $position = is_string($position) && preg_match('/^[A-Za-z0-9-]{1,20}$/D', $position) === 1 ? $position : null;

        $chordsByCode = [];
        foreach ($shapes as $sh) {
            if ($sh['kind'] === 'chord') {
                $chordsByCode[$sh['code']] = $sh;
            }
        }
        $voicings = self::checkedVoicings($this->repo->voicings(), $chordsByCode, array_column($tunings, 'strings', 'code'));

        $defaultShape = in_array(self::DEFAULT_SHAPE, $shapeIds, true) ? self::DEFAULT_SHAPE : $shapeIds[0];
        $defaultTuning = in_array(self::DEFAULT_TUNING, $tuningCodes, true) ? self::DEFAULT_TUNING : $tuningCodes[0];
        $account = $this->account($userId, $tuningCodes, $defaultTuning);

        // What the page shows before the script runs (and without JavaScript).
        $shownRoot = $root ?? self::DEFAULT_ROOT;
        $shownShapeId = $shape ?? $defaultShape;
        $shown = null;
        foreach ($shapes as $s) {
            if ($s['id'] === $shownShapeId) {
                $shown = $s;
            }
        }
        $legend = [];
        $title = 'All notes';
        $suggest = null;
        if ($shown !== null) {
            foreach (Speller::spell($shownRoot, $shown['formula']) as $t) {
                $legend[] = ['text' => Pitch::display($t['note']) . ' · ' . Pitch::display($t['token']) . ' ' . $t['roleLabel'], 'role' => $t['role']];
            }
            $title = $shown['kind'] === 'chord'
                ? Pitch::display($shownRoot) . Pitch::display($shown['symbol']) . ' · ' . $shown['name']
                : Pitch::display($shownRoot) . ' ' . $shown['name'];
            $suggest = Speller::enharmonicSuggestion($shownRoot, $shown['formula']);
        }

        $groups = [];
        foreach ($shapes as $s) {
            $groups[$s['group']][] = ['id' => $s['id'], 'label' => $s['label']];
        }

        return [
            'roots' => array_map(static fn (string $r): array => ['value' => $r, 'label' => Pitch::display($r)], Pitch::ROOTS),
            'shapeGroups' => $groups,
            'tunings' => array_map(static fn (array $t): array => ['code' => $t['code'], 'name' => $t['name']], $tunings),
            'selected' => ['root' => $shownRoot, 'shape' => $shownShapeId, 'tuning' => $tuning ?? $account['tuning']],
            'title' => $title,
            'legend' => $legend,
            'quality' => $shown === null ? null : ['value' => $shown['quality'], 'badge' => $shown['badge'], 'why' => $shown['why']],
            'suggest' => $suggest === null ? null : Pitch::display($suggest),
            'json' => self::json([
                'roots' => Pitch::ROOTS,
                'tunings' => $tunings,
                'shapes' => array_map(static fn (array $s): array => array_intersect_key($s, array_flip(['id', 'kind', 'group', 'code', 'name', 'symbol', 'formula', 'label', 'quality', 'badge', 'why', 'swap'])), $shapes),
                'voicings' => $voicings,
                'initial' => ['root' => $root, 'shape' => $shape, 'tuning' => $tuning, 'drill' => $drill, 'position' => $position],
                'defaults' => ['root' => self::DEFAULT_ROOT, 'shape' => $defaultShape, 'tuning' => $defaultTuning],
                'account' => $account,
            ]),
        ];
    }

    /**
     * The user's stored preferences, mapped to page values; out-of-range values fall back to defaults.
     *
     * @param string[] $tuningCodes
     * @return array{tuning:string,frets:int,labels:string,lefty:bool}
     */
    private function account(int $userId, array $tuningCodes, string $defaultTuning): array
    {
        $row = $this->repo->settings($userId);
        $tuning = $row['tuning_code'] ?? null;
        $frets = (int) ($row['fret_count'] ?? 15);
        $labels = array_search($row['label_mode'] ?? 'note', self::LABEL_MODES, true);
        return [
            'tuning' => in_array($tuning, $tuningCodes, true) ? (string) $tuning : $defaultTuning,
            'frets' => in_array($frets, self::FRET_CHOICES, true) ? $frets : 15,
            'labels' => is_string($labels) ? $labels : 'notes',
            'lefty' => (int) ($row['left_handed'] ?? 0) === 1,
        ];
    }

    /**
     * Validates and stores the preferences posted by the page. Returns an error message, or null when saved.
     *
     * @param array<string,mixed> $post
     */
    public function saveSettings(int $userId, array $post): ?string
    {
        $codes = array_map(static fn (array $t): string => (string) $t['code'], $this->repo->tunings($userId));
        $tuning = $post['tuning'] ?? null;
        $frets = $post['frets'] ?? null;
        $labels = $post['labels'] ?? null;
        $lefty = $post['lefty'] ?? null;
        if (!is_string($tuning) || !in_array($tuning, $codes, true)) {
            return 'Unknown tuning';
        }
        if (!is_string($frets) || !in_array((int) $frets, self::FRET_CHOICES, true) || (string) (int) $frets !== $frets) {
            return 'Frets must be 12, 15 or 24';
        }
        if (!is_string($labels) || !isset(self::LABEL_MODES[$labels])) {
            return 'Labels must be notes or intervals';
        }
        if ($lefty !== '0' && $lefty !== '1') {
            return 'Left-handed must be 0 or 1';
        }
        $this->repo->saveSettings($userId, $tuning, (int) $frets, self::LABEL_MODES[$labels], $lefty === '1');
        return null;
    }

    /**
     * The query value if it is one of the allowed values, else null (so saved settings or defaults apply).
     *
     * @param array<string,mixed> $query
     * @param string[] $allowed
     */
    private static function pick(array $query, string $key, array $allowed): ?string
    {
        $v = $query[$key] ?? null;
        return is_string($v) && in_array($v, $allowed, true) ? $v : null;
    }

    /** JSON that is safe inside a <script type="application/json"> element. @param array<string,mixed> $data */
    public static function json(array $data): string
    {
        return json_encode($data, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
    }
}
