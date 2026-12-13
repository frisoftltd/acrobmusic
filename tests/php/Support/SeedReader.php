<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

/** Reads reference rows straight out of database/seed_reference.sql (no database needed). */
final class SeedReader
{
    private static ?string $sql = null;

    private static function sql(): string
    {
        return self::$sql ??= (string) file_get_contents(dirname(__DIR__, 3) . '/database/seed_reference.sql');
    }

    private static function block(string $from, string $to): string
    {
        $sql = self::sql();
        $a = strpos($sql, $from);
        $b = strpos($sql, $to, (int) $a);
        if ($a === false || $b === false) {
            throw new RuntimeException("Seed block {$from} not found");
        }
        return substr($sql, $a, $b - $a);
    }

    /** @return array<string,array{id:int,code:string,name:string,symbol:string,family:string,formula:string,essential:string}> keyed by code */
    public static function chordTypes(): array
    {
        $block = self::block('INSERT INTO chord_types', 'INSERT INTO scale_types');
        preg_match_all(
            "/^\s*\(\s*(\d+),\s*'([^']*)',\s*'((?:[^']|'')*)',\s*'((?:[^']|'')*)',\s*'([a-z]+)',\s*'([^']*)',\s*'([^']*)',/m",
            $block,
            $m,
            PREG_SET_ORDER
        );
        $out = [];
        foreach ($m as $r) {
            $out[$r[2]] = [
                'id' => (int) $r[1], 'code' => $r[2], 'name' => str_replace("''", "'", $r[3]),
                'symbol' => $r[4], 'family' => $r[5], 'formula' => $r[6], 'essential' => $r[7],
            ];
        }
        return $out;
    }

    /** @return array<string,array{id:int,code:string,name:string,family:string,formula:string,parent:?int,modeDegree:?int,isMode:bool}> keyed by code */
    public static function scaleTypes(): array
    {
        $block = self::block('INSERT INTO scale_types', 'INSERT INTO chord_scale_options');
        preg_match_all(
            "/^\s*\(\s*(\d+),\s*'([^']*)',\s*'((?:[^']|'')*)',\s*'([a-z_]+)',\s*'([^']*)',\s*(NULL|\d+),\s*(NULL|\d+),\s*(\d)/m",
            $block,
            $m,
            PREG_SET_ORDER
        );
        $out = [];
        foreach ($m as $r) {
            $out[$r[2]] = [
                'id' => (int) $r[1], 'code' => $r[2], 'name' => str_replace("''", "'", $r[3]),
                'family' => $r[4], 'formula' => $r[5],
                'parent' => $r[6] === 'NULL' ? null : (int) $r[6],
                'modeDegree' => $r[7] === 'NULL' ? null : (int) $r[7], 'isMode' => $r[8] === '1',
            ];
        }
        return $out;
    }

    /** @return array<string,array<int,array{scale:string,preference:int,context:string}>> chord code => choices, best first */
    public static function chordScaleOptions(): array
    {
        $block = self::block('INSERT INTO chord_scale_options', 'INSERT INTO progressions');
        preg_match_all("/'([^']+)'(?: AS chord)?,\\s*'([^']+)'(?: AS scale)?,\\s*(\\d+)(?: AS rank_no)?,\\s*'((?:[^']|'')*)'/", $block, $m, PREG_SET_ORDER);
        $out = [];
        foreach ($m as $r) {
            $out[$r[1]][] = ['scale' => $r[2], 'preference' => (int) $r[3], 'context' => str_replace("''", "'", $r[4])];
        }
        foreach ($out as &$list) {
            usort($list, static fn (array $a, array $b): int => $a['preference'] <=> $b['preference']);
        }
        return $out;
    }

    /** @return array<string,array{code:string,name:string,steps:array<int,array{deg:string,q:string,beats:int}>}> keyed by code */
    public static function progressions(): array
    {
        $block = self::block('INSERT INTO progressions', 'INSERT INTO pillars');
        preg_match_all(
            "/\(\s*'([a-z0-9-]+)',\s*'((?:[^']|'')*)',\s*'([a-z]+)',\s*'([a-z_]+)',\s*'(\[.*?\])',\s*'((?:[^']|'')*)'\)/s",
            $block,
            $m,
            PREG_SET_ORDER
        );
        $out = [];
        foreach ($m as $r) {
            $out[$r[1]] = [
                'code' => $r[1],
                'name' => str_replace("''", "'", $r[2]),
                'tonality' => $r[3],
                'style' => $r[4],
                'stepsJson' => $r[5],
                'steps' => json_decode($r[5], true, 512, JSON_THROW_ON_ERROR),
                'notes' => str_replace("''", "'", $r[6]),
            ];
        }
        return $out;
    }

    /**
     * Every skill code the seed creates, with its name and pillar code (chord-, arp-, scale-, prog- and the listed ones).
     *
     * @return array<string,array{code:string,name:string,pillar:string}>
     */
    public static function skills(): array
    {
        $out = [];
        foreach (self::chordTypes() as $c) {
            $out['chord-' . $c['code']] = ['code' => 'chord-' . $c['code'], 'name' => $c['name'] . ' chords', 'pillar' => 'harmony'];
        }
        preg_match("/FROM chord_types WHERE code IN \(([^)]*)\)/", self::sql(), $arp);
        preg_match_all("/'([^']+)'/", $arp[1], $codes);
        foreach ($codes[1] as $code) {
            $out['arp-' . $code] = ['code' => 'arp-' . $code, 'name' => self::chordTypes()[$code]['name'] . ' arpeggio', 'pillar' => 'scales_modes'];
        }
        foreach (self::scaleTypes() as $sc) {
            $out['scale-' . $sc['code']] = ['code' => 'scale-' . $sc['code'], 'name' => $sc['name'], 'pillar' => 'scales_modes'];
        }
        foreach (self::progressions() as $pr) {
            $out['prog-' . $pr['code']] = ['code' => 'prog-' . $pr['code'], 'name' => $pr['name'], 'pillar' => 'harmony'];
        }
        $pillars = [1 => 'harmony', 2 => 'soloing', 3 => 'scales_modes', 4 => 'fretboard', 5 => 'styles', 6 => 'ear'];
        $sql = self::sql();
        $block = substr($sql, (int) strrpos($sql, 'INSERT INTO skills (pillar_id, kind, code, name, sort_order) VALUES'));
        preg_match_all("/^\s*\((\d), '[a-z]+', '([a-z0-9-]+)',\s*'((?:[^']|'')*)', \d+\)/m", $block, $m, PREG_SET_ORDER);
        // Later skills come from migrations written in the same row format.
        foreach (glob(dirname(__DIR__, 3) . '/database/migrations/*_skills.sql') ?: [] as $file) {
            preg_match_all("/^\s*\((\d), '[a-z]+', '([a-z0-9-]+)',\s*'((?:[^']|'')*)', \d+\)/m", (string) file_get_contents($file), $more, PREG_SET_ORDER);
            $m = array_merge($m, $more);
        }
        foreach ($m as $r) {
            $out[$r[2]] = ['code' => $r[2], 'name' => str_replace("''", "'", $r[3]), 'pillar' => $pillars[(int) $r[1]]];
        }
        return $out;
    }

    /** @return array<string,array{id:int,code:string,name:string,strings:string,isStandard:bool}> keyed by code */
    public static function tunings(): array
    {
        $block = self::block('INSERT INTO tunings', 'INSERT INTO chord_types');
        preg_match_all("/^\s*\(\s*(\d+),\s*'([^']+)',\s*'([^']+)',\s*'([\d ]+)',\s*([01])\)/m", $block, $m, PREG_SET_ORDER);
        $out = [];
        foreach ($m as $r) {
            $out[$r[2]] = ['id' => (int) $r[1], 'code' => $r[2], 'name' => $r[3], 'strings' => $r[4], 'isStandard' => $r[5] === '1'];
        }
        return $out;
    }

    /**
     * Rows of database/migrations/003_chord_voicings.sql with their column names.
     *
     * @return array<int,array<string,int|string|null>>
     */
    public static function voicings(): array
    {
        $sql = (string) file_get_contents(dirname(__DIR__, 3) . '/database/migrations/003_chord_voicings.sql');
        $cols = ['chord', 'code', 'name', 'voicing_system', 'caged_shape', 'inversion', 'root_string', 'is_movable', 'fixed_root', 'frets', 'fingers', 'difficulty'];
        $rows = [];
        foreach (explode("\n", $sql) as $line) {
            if (preg_match('/^\s*(?:UNION ALL )?SELECT (?!c\.id)(.+)$/', $line, $m) !== 1) {
                continue;
            }
            preg_match_all("/NULL|'((?:[^']|'')*)'|(-?\\d+)/", $m[1], $t, PREG_SET_ORDER);
            $vals = array_map(static function (array $x): int|string|null {
                if ($x[0] === 'NULL') {
                    return null;
                }
                return isset($x[2]) && $x[2] !== '' ? (int) $x[2] : str_replace("''", "'", $x[1]);
            }, $t);
            $rows[] = array_combine($cols, array_slice($vals, 0, 12));
        }
        return $rows;
    }
}
