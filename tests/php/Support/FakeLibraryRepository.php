<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Library\LibraryRepository;

/** In-memory stand-in for the library queries. Fill the public arrays, or call fromSeed(). */
final class FakeLibraryRepository implements LibraryRepository
{
    /** @var array<int,array{id:int,code:string,name:string,priority:int}> */
    public array $pillars = [];
    /**
     * @var array<int,array{id:int,code:string,name:string,kind:string,pillar_id:int,sort_order:int,chord_type_id?:?int,scale_type_id?:?int,progression_id?:?int}>
     */
    public array $skills = [];
    /** @var array<string,int> skill code => level */
    public array $levels = [];
    /** @var array<int,array<string,mixed>> */
    public array $chordTypes = [];
    /** @var array<int,array<string,mixed>> */
    public array $scaleTypes = [];
    /** @var array<int,array<string,mixed>> */
    public array $progressions = [];
    /** @var array<int,array<int,array<string,mixed>>> chord type id => scale options */
    public array $scaleOptions = [];
    /** @var array<int,array<int,array<string,mixed>>> scale type id => chord options */
    public array $chordOptions = [];
    /** @var array<int,array<int,array<string,mixed>>> skill id => lessons */
    public array $lessons = [];

    /** A repository holding every chord, scale and progression of database/seed_reference.sql. */
    public static function fromSeed(): self
    {
        $repo = new self();
        $repo->pillars = [
            ['id' => 1, 'code' => 'harmony', 'name' => 'Advanced chords and harmony', 'priority' => 2],
            ['id' => 3, 'code' => 'scales_modes', 'name' => 'Scales, modes and arpeggios', 'priority' => 3],
        ];
        $id = 0;
        foreach (SeedReader::chordTypes() as $c) {
            $repo->chordTypes[$c['id']] = [
                'id' => $c['id'], 'code' => $c['code'], 'name' => $c['name'], 'symbol' => $c['symbol'],
                'family' => $c['family'], 'formula' => $c['formula'], 'essential_tones' => $c['essential'], 'notes' => null,
            ];
            $repo->skills[] = ['id' => ++$id, 'code' => 'chord-' . $c['code'], 'name' => $c['name'] . ' chords', 'kind' => 'chord',
                'pillar_id' => 1, 'sort_order' => $c['id'] * 10, 'chord_type_id' => $c['id']];
        }
        $byId = [];
        foreach (SeedReader::scaleTypes() as $s) {
            $byId[$s['id']] = $s;
        }
        foreach ($byId as $s) {
            $parent = $s['parent'] === null ? null : $byId[$s['parent']];
            $repo->scaleTypes[$s['id']] = [
                'id' => $s['id'], 'code' => $s['code'], 'name' => $s['name'], 'family' => $s['family'], 'formula' => $s['formula'],
                'parent_scale_id' => $s['parent'], 'mode_degree' => $s['modeDegree'], 'notes' => null,
                'parent_code' => $parent['code'] ?? null, 'parent_name' => $parent['name'] ?? null,
            ];
            $repo->skills[] = ['id' => ++$id, 'code' => 'scale-' . $s['code'], 'name' => $s['name'], 'kind' => $s['isMode'] && $s['modeDegree'] > 1 ? 'mode' : 'scale',
                'pillar_id' => 3, 'sort_order' => $s['id'] * 10, 'scale_type_id' => $s['id']];
        }
        $pid = 0;
        foreach (SeedReader::progressions() as $p) {
            $pid++;
            $repo->progressions[$pid] = [
                'id' => $pid, 'code' => $p['code'], 'name' => $p['name'], 'tonality' => 'major', 'style' => 'jazz',
                'steps' => json_encode($p['steps']), 'meter' => '4/4', 'notes' => null,
            ];
            $repo->skills[] = ['id' => ++$id, 'code' => 'prog-' . $p['code'], 'name' => $p['name'], 'kind' => 'progression',
                'pillar_id' => 1, 'sort_order' => 900 + $pid, 'progression_id' => $pid];
        }
        return $repo;
    }

    public function pillarByCode(string $code): ?array
    {
        foreach ($this->pillars as $p) {
            if ($p['code'] === $code) {
                return $p;
            }
        }
        return null;
    }

    public function pillarSkills(int $userId, int $pillarId): array
    {
        $out = [];
        foreach ($this->skills as $s) {
            if ($s['pillar_id'] !== $pillarId) {
                continue;
            }
            $chord = isset($s['chord_type_id']) ? ($this->chordTypes[$s['chord_type_id']]['formula'] ?? null) : null;
            $scale = isset($s['scale_type_id']) ? ($this->scaleTypes[$s['scale_type_id']]['formula'] ?? null) : null;
            $out[] = [
                'code' => $s['code'], 'name' => $s['name'], 'kind' => $s['kind'], 'sort_order' => $s['sort_order'],
                'level' => $this->levels[$s['code']] ?? 0, 'chord_formula' => $chord, 'scale_formula' => $scale,
            ];
        }
        return $out;
    }

    public function skillByCode(int $userId, string $code): ?array
    {
        foreach ($this->skills as $s) {
            if ($s['code'] !== $code) {
                continue;
            }
            $pillar = null;
            foreach ($this->pillars as $p) {
                if ($p['id'] === $s['pillar_id']) {
                    $pillar = $p;
                }
            }
            return [
                'id' => $s['id'], 'code' => $s['code'], 'name' => $s['name'], 'kind' => $s['kind'],
                'pillar_code' => $pillar['code'] ?? 'x', 'pillar_name' => $pillar['name'] ?? 'X',
                'level' => $this->levels[$s['code']] ?? 0,
                'chord_type_id' => $s['chord_type_id'] ?? null, 'scale_type_id' => $s['scale_type_id'] ?? null,
                'progression_id' => $s['progression_id'] ?? null,
            ];
        }
        return null;
    }

    public function chordType(int $id): ?array
    {
        return $this->chordTypes[$id] ?? null;
    }

    public function scaleType(int $id): ?array
    {
        return $this->scaleTypes[$id] ?? null;
    }

    public function scaleOptionsForChord(int $chordTypeId): array
    {
        return $this->scaleOptions[$chordTypeId] ?? [];
    }

    public function chordOptionsForScale(int $scaleTypeId): array
    {
        return $this->chordOptions[$scaleTypeId] ?? [];
    }

    public function modesOf(int $parentScaleId): array
    {
        $out = [];
        foreach ($this->scaleTypes as $s) {
            if ($s['parent_scale_id'] === $parentScaleId) {
                $out[] = ['code' => $s['code'], 'name' => $s['name'], 'mode_degree' => $s['mode_degree']];
            }
        }
        usort($out, static fn (array $a, array $b): int => $a['mode_degree'] <=> $b['mode_degree']);
        return $out;
    }

    public function progression(int $id): ?array
    {
        return $this->progressions[$id] ?? null;
    }

    public function chordTypesByCode(array $codes): array
    {
        $out = [];
        foreach ($this->chordTypes as $c) {
            if (in_array($c['code'], $codes, true)) {
                $out[$c['code']] = ['code' => $c['code'], 'name' => $c['name'], 'symbol' => $c['symbol'], 'formula' => $c['formula']];
            }
        }
        return $out;
    }

    public function lessonsForSkill(int $skillId): array
    {
        return $this->lessons[$skillId] ?? [];
    }

    /** @var array<int,array<int,array{code:string,kind:string,attempts:int,passes:int,best:?int}>> skill id => tests */
    public array $tests = [];

    public function testsForSkill(int $userId, int $skillId): array
    {
        return $this->tests[$skillId] ?? [];
    }
}
