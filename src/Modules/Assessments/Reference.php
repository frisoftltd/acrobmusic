<?php

declare(strict_types=1);

namespace App\Modules\Assessments;

use App\Core\Db;
use App\Theory\FretPositions;

/**
 * The theory reference data the test questions are generated from: chord types, scales and modes
 * (with their parent scale), curated progressions and the standard tuning. Loaded from the database,
 * or built from arrays in tests.
 */
final class Reference
{
    /**
     * @param array<string,array{code:string,name:string,symbol:string,family:string,formula:string}> $chords by code
     * @param array<string,array{code:string,name:string,family:string,formula:string,parent:?string,modeDegree:?int,isMode:bool}> $scales by code
     * @param array<string,array{code:string,name:string,tonality:string,steps:array<int,array{deg:string,q:string,beats:int}>}> $progressions by code
     * @param int[] $tuning standard tuning, MIDI low to high
     */
    public function __construct(
        public readonly array $chords,
        public readonly array $scales,
        public readonly array $progressions,
        public readonly array $tuning = [40, 45, 50, 55, 59, 64],
    ) {
    }

    public static function fromDb(Db $db): self
    {
        $pdo = $db->pdo();
        $chords = [];
        foreach ($pdo->query('SELECT code, name, symbol, family, formula FROM chord_types ORDER BY sort_order') ?: [] as $r) {
            $chords[(string) $r['code']] = [
                'code' => (string) $r['code'], 'name' => (string) $r['name'], 'symbol' => (string) $r['symbol'],
                'family' => (string) $r['family'], 'formula' => (string) $r['formula'],
            ];
        }
        $scales = [];
        foreach ($pdo->query(
            'SELECT s.code, s.name, s.family, s.formula, p.code AS parent, s.mode_degree, s.is_mode
             FROM scale_types s LEFT JOIN scale_types p ON p.id = s.parent_scale_id ORDER BY s.sort_order'
        ) ?: [] as $r) {
            $scales[(string) $r['code']] = [
                'code' => (string) $r['code'], 'name' => (string) $r['name'], 'family' => (string) $r['family'],
                'formula' => (string) $r['formula'], 'parent' => $r['parent'] === null ? null : (string) $r['parent'],
                'modeDegree' => $r['mode_degree'] === null ? null : (int) $r['mode_degree'], 'isMode' => (int) $r['is_mode'] === 1,
            ];
        }
        $progressions = [];
        foreach ($pdo->query("SELECT code, name, tonality, steps FROM progressions WHERE source = 'curated' ORDER BY id") ?: [] as $r) {
            $progressions[(string) $r['code']] = [
                'code' => (string) $r['code'], 'name' => (string) $r['name'], 'tonality' => (string) $r['tonality'],
                'steps' => json_decode((string) $r['steps'], true, 8, JSON_THROW_ON_ERROR),
            ];
        }
        $tuningRow = $pdo->query("SELECT strings FROM tunings WHERE code = 'standard'")?->fetchColumn();
        return new self($chords, $scales, $progressions, is_string($tuningRow) ? FretPositions::parseTuning($tuningRow) : [40, 45, 50, 55, 59, 64]);
    }

    /** Chord types keyed by code in the shape Harmony::realize wants. @return array<string,array{formula:string,symbol:string}> */
    public function chordFormulas(): array
    {
        $out = [];
        foreach ($this->chords as $code => $c) {
            $out[$code] = ['formula' => $c['formula'], 'symbol' => $c['symbol']];
        }
        return $out;
    }
}
