<?php

declare(strict_types=1);

namespace App\Modules\Practice;

use App\Modules\Lessons\Widgets;
use App\Theory\Harmony;
use App\Theory\Pitch;
use InvalidArgumentException;

/**
 * Backing tracks for the practice blocks: a curated progression or a one-chord vamp, spelled in a key.
 * The model matches the lesson engine's backing widget (chords with Roman numerals and comping tones),
 * so the page plays it the same way.
 */
final class Backing
{
    /** Keys of the day, round the cycle of fourths, so twelve practice days visit every key. */
    public const KEYS = ['C', 'F', 'Bb', 'Eb', 'Ab', 'Db', 'Gb', 'B', 'E', 'A', 'D', 'G'];

    /** Minor-sounding keys are read more easily with sharps on these roots. */
    private const MINOR_SPELLING = ['Db' => 'C#', 'Gb' => 'F#', 'Ab' => 'G#'];

    public static function keyOfDay(int $index): string
    {
        return self::KEYS[(($index % 12) + 12) % 12];
    }

    /**
     * The spelling of $key to use for these steps: the given one unless the other spelling of the root
     * needs fewer double sharps or flats (or the progression is minor and the sharp key reads better).
     *
     * @param array<int,array<string,mixed>> $steps
     * @param array<string,array<string,mixed>> $chordTypes by code
     */
    public static function spellKey(string $key, string $tonality, array $steps, array $chordTypes): string
    {
        $options = [$key];
        if ($tonality !== 'major' && isset(self::MINOR_SPELLING[$key])) {
            array_unshift($options, self::MINOR_SPELLING[$key]);
        }
        if (isset(Pitch::ENHARMONIC[$key]) && !in_array(Pitch::ENHARMONIC[$key], $options, true)) {
            $options[] = Pitch::ENHARMONIC[$key];
        }
        $best = $key;
        $bestCount = PHP_INT_MAX;
        foreach ($options as $k) {
            $n = Harmony::doubleCount($k, $steps, $chordTypes);
            if ($n < $bestCount) {
                $best = $k;
                $bestCount = $n;
            }
        }
        return $best;
    }

    /**
     * @param array{progression?:string,vamp?:string,key:string,tempo?:int,scale_name?:string} $spec
     * @param array<string,array<string,mixed>> $chordTypes by code {code,symbol,formula}
     * @param array<string,array<string,mixed>> $progressions by code {code,name,tonality,steps}
     * @return array<string,mixed>|null null when the spec names nothing known
     */
    public static function build(array $spec, string $key, array $chordTypes, array $progressions): ?array
    {
        $key = $spec['key'] === '{key}' ? $key : (string) $spec['key'];
        $tempo = max(40, min(240, (int) ($spec['tempo'] ?? 80)));
        if (isset($spec['progression'])) {
            $p = $progressions[$spec['progression']] ?? null;
            if ($p === null) {
                return null;
            }
            $steps = $p['steps'];
            $tonality = (string) $p['tonality'];
            $name = (string) $p['name'];
            $href = '/progressions?' . http_build_query(['p' => $p['code']], '', '&', PHP_QUERY_RFC3986);
        } elseif (isset($spec['vamp'])) {
            $type = $chordTypes[$spec['vamp']] ?? null;
            if ($type === null) {
                return null;
            }
            $steps = [['deg' => '1', 'q' => (string) $spec['vamp'], 'beats' => 8]];
            $tonality = str_contains(' ' . $type['formula'] . ' ', ' b3 ') ? 'minor' : 'major';
            $name = 'Vamp';
            $href = null;
        } else {
            return null;
        }
        $key = self::spellKey($key, $tonality, $steps, $chordTypes);
        try {
            $chords = Harmony::realize($key, $steps, $chordTypes);
        } catch (InvalidArgumentException) {
            return null;
        }
        $out = [];
        foreach ($chords as $ch) {
            $type = $chordTypes[$ch['q']];
            $out[] = [
                'symbol' => Widgets::symbol($ch['root'], (string) $type['symbol']),
                'roman' => $ch['roman'],
                'beats' => $ch['beats'],
                'tones' => Widgets::comp($ch['root'], (string) $type['formula']),
            ];
        }
        $mode = match ($tonality) {
            'minor' => ' minor', 'major' => ' major', default => '',
        };
        $title = isset($spec['vamp'])
            ? $out[0]['symbol'] . ' vamp' . (isset($spec['scale_name']) ? ' for ' . Pitch::display($key) . ' ' . $spec['scale_name'] : '')
            : $name . ' in ' . Pitch::display($key) . $mode;
        return [
            'title' => $title,
            'key' => $key,
            'tempo' => $tempo,
            'chords' => $out,
            'href' => $href === null ? null : $href . '&key=' . rawurlencode($key),
        ];
    }

    /**
     * The first [[backing ...]] tag in a lesson's Backing track section, as a spec.
     *
     * @return array{progression:string,key:string,tempo:int}|null
     */
    public static function fromLessonSection(string $md): ?array
    {
        if (preg_match('/^\[\[backing\s+([^\]]*)\]\]\s*$/m', $md, $m) !== 1) {
            return null;
        }
        $attrs = [];
        preg_match_all('/(\w+)=("[^"]*"|\S+)/', $m[1], $pairs, PREG_SET_ORDER);
        foreach ($pairs as $p) {
            $attrs[$p[1]] = trim($p[2], '"');
        }
        if (!isset($attrs['progression'], $attrs['key'])) {
            return null;
        }
        return ['progression' => $attrs['progression'], 'key' => $attrs['key'], 'tempo' => (int) ($attrs['tempo'] ?? 80)];
    }
}
