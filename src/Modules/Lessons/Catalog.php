<?php

declare(strict_types=1);

namespace App\Modules\Lessons;

use App\Core\Db;
use App\Theory\FretPositions;

/**
 * The reference data lesson widgets are checked and drawn against: chord types, scales, progressions,
 * chord voicings for the standard tuning, and skill codes. Loaded from the database (fromDb) or from
 * arrays in tests.
 */
final class Catalog
{
    /**
     * @param array<string,array{code:string,name:string,symbol:string,formula:string,essential_tones:string}> $chords by code
     * @param array<string,array{code:string,name:string,formula:string}> $scales by code
     * @param array<string,array{code:string,name:string,tonality:string,steps:array<int,array<string,mixed>>}> $progressions by code
     * @param array<string,array<string,array<string,mixed>>> $voicings chord code => voicing code => chord_voicings row
     * @param array<string,array{code:string,name:string,pillar:string}> $skills by code
     * @param int[] $tuning standard tuning, MIDI low to high
     */
    public function __construct(
        public readonly array $chords,
        public readonly array $scales,
        public readonly array $progressions,
        public readonly array $voicings,
        public readonly array $skills,
        public readonly array $tuning = [40, 45, 50, 55, 59, 64],
    ) {
    }

    public static function fromDb(Db $db): self
    {
        $pdo = $db->pdo();
        $chords = [];
        foreach ($pdo->query('SELECT code, name, symbol, formula, essential_tones FROM chord_types ORDER BY sort_order') ?: [] as $r) {
            $chords[(string) $r['code']] = array_map('strval', $r);
        }
        $scales = [];
        foreach ($pdo->query('SELECT code, name, formula FROM scale_types ORDER BY sort_order') ?: [] as $r) {
            $scales[(string) $r['code']] = array_map('strval', $r);
        }
        $progressions = [];
        foreach ($pdo->query("SELECT code, name, tonality, steps FROM progressions WHERE source = 'curated'") ?: [] as $r) {
            $progressions[(string) $r['code']] = [
                'code' => (string) $r['code'], 'name' => (string) $r['name'], 'tonality' => (string) $r['tonality'],
                'steps' => json_decode((string) $r['steps'], true, 8, JSON_THROW_ON_ERROR),
            ];
        }
        $tuningRow = $pdo->query("SELECT strings FROM tunings WHERE code = 'standard'")?->fetchColumn();
        $voicings = [];
        foreach ($pdo->query(
            "SELECT c.code AS chord_code, v.code, v.name, v.voicing_system, v.caged_shape, v.inversion, v.root_string,
                    v.is_movable, v.fixed_root, v.frets, v.fingers, v.difficulty
             FROM chord_voicings v JOIN chord_types c ON c.id = v.chord_type_id JOIN tunings t ON t.id = v.tuning_id
             WHERE t.code = 'standard'"
        ) ?: [] as $r) {
            $voicings[(string) $r['chord_code']][(string) $r['code']] = $r;
        }
        $skills = [];
        foreach ($pdo->query('SELECT s.code, s.name, p.code AS pillar FROM skills s JOIN pillars p ON p.id = s.pillar_id') ?: [] as $r) {
            $skills[(string) $r['code']] = array_map('strval', $r);
        }
        return new self(
            $chords,
            $scales,
            $progressions,
            $voicings,
            $skills,
            is_string($tuningRow) ? FretPositions::parseTuning($tuningRow) : [40, 45, 50, 55, 59, 64]
        );
    }

    /** The chord type written with this symbol ("m7", "7(b9)", "" for a major triad), or null. */
    public function chordBySymbol(string $symbol): ?array
    {
        foreach ($this->chords as $c) {
            if ($c['symbol'] === $symbol) {
                return $c;
            }
        }
        return null;
    }
}
