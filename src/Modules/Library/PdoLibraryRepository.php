<?php

declare(strict_types=1);

namespace App\Modules\Library;

use App\Core\Db;
use PDO;

final class PdoLibraryRepository implements LibraryRepository
{
    public function __construct(private readonly Db $db)
    {
    }

    /**
     * @param array<string,mixed> $params
     * @return array<int,array<string,mixed>>
     */
    private function rows(string $sql, array $params = []): array
    {
        $st = $this->db->pdo()->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @param array<string,mixed> $params
     * @return array<string,mixed>|null
     */
    private function row(string $sql, array $params = []): ?array
    {
        $rows = $this->rows($sql, $params);
        return $rows[0] ?? null;
    }

    public function pillarByCode(string $code): ?array
    {
        return $this->row('SELECT id, code, name, priority FROM pillars WHERE code = :code', ['code' => $code]);
    }

    public function pillarSkills(int $userId, int $pillarId): array
    {
        return $this->rows(
            'SELECT s.code, s.name, s.kind, s.sort_order, COALESCE(us.level, 0) AS level,
                    ct.formula AS chord_formula, st.formula AS scale_formula
             FROM skills s
             LEFT JOIN user_skills us ON us.skill_id = s.id AND us.user_id = :uid
             LEFT JOIN chord_types ct ON ct.id = s.chord_type_id
             LEFT JOIN scale_types st ON st.id = s.scale_type_id
             WHERE s.pillar_id = :pid
             ORDER BY s.kind, s.sort_order',
            ['uid' => $userId, 'pid' => $pillarId]
        );
    }

    public function skillByCode(int $userId, string $code): ?array
    {
        return $this->row(
            'SELECT s.id, s.code, s.name, s.kind, p.code AS pillar_code, p.name AS pillar_name,
                    COALESCE(us.level, 0) AS level, s.chord_type_id, s.scale_type_id, s.progression_id
             FROM skills s
             JOIN pillars p ON p.id = s.pillar_id
             LEFT JOIN user_skills us ON us.skill_id = s.id AND us.user_id = :uid
             WHERE s.code = :code',
            ['uid' => $userId, 'code' => $code]
        );
    }

    public function chordType(int $id): ?array
    {
        return $this->row(
            'SELECT id, code, name, symbol, family, formula, essential_tones, notes FROM chord_types WHERE id = :id',
            ['id' => $id]
        );
    }

    public function scaleType(int $id): ?array
    {
        return $this->row(
            'SELECT s.id, s.code, s.name, s.family, s.formula, s.parent_scale_id, s.mode_degree, s.notes,
                    p.code AS parent_code, p.name AS parent_name
             FROM scale_types s
             LEFT JOIN scale_types p ON p.id = s.parent_scale_id
             WHERE s.id = :id',
            ['id' => $id]
        );
    }

    public function scaleOptionsForChord(int $chordTypeId): array
    {
        return $this->rows(
            'SELECT st.code, st.name, cso.preference, cso.context
             FROM chord_scale_options cso
             JOIN scale_types st ON st.id = cso.scale_type_id
             WHERE cso.chord_type_id = :id
             ORDER BY cso.preference, st.sort_order',
            ['id' => $chordTypeId]
        );
    }

    public function chordOptionsForScale(int $scaleTypeId): array
    {
        return $this->rows(
            'SELECT ct.code, ct.name, ct.symbol, cso.preference, cso.context
             FROM chord_scale_options cso
             JOIN chord_types ct ON ct.id = cso.chord_type_id
             WHERE cso.scale_type_id = :id
             ORDER BY cso.preference, ct.sort_order',
            ['id' => $scaleTypeId]
        );
    }

    public function modesOf(int $parentScaleId): array
    {
        return $this->rows(
            'SELECT code, name, mode_degree FROM scale_types WHERE parent_scale_id = :id ORDER BY mode_degree',
            ['id' => $parentScaleId]
        );
    }

    public function progression(int $id): ?array
    {
        return $this->row(
            'SELECT id, code, name, tonality, style, steps, meter, notes FROM progressions WHERE id = :id',
            ['id' => $id]
        );
    }

    public function chordTypesByCode(array $codes): array
    {
        $codes = array_values(array_unique($codes));
        if ($codes === []) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($codes), '?'));
        $st = $this->db->pdo()->prepare("SELECT code, name, symbol, formula FROM chord_types WHERE code IN ({$marks})");
        $st->execute($codes);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(string) $r['code']] = $r;
        }
        return $out;
    }

    public function lessonsForSkill(int $skillId): array
    {
        return $this->rows(
            "SELECT l.slug, l.title, l.summary, ls.role
             FROM lesson_skills ls JOIN lessons l ON l.id = ls.lesson_id
             WHERE ls.skill_id = :sid AND l.status = 'published'
             ORDER BY l.level, l.sort_order, l.title",
            ['sid' => $skillId]
        );
    }

    public function testsForSkill(int $userId, int $skillId): array
    {
        return array_map(static fn (array $r): array => [
            'code' => (string) $r['code'], 'kind' => (string) $r['kind'], 'attempts' => (int) $r['attempts'],
            'passes' => (int) $r['passes'], 'best' => $r['best'] === null ? null : (int) $r['best'],
        ], $this->rows(
            "SELECT a.code, a.kind, COUNT(aa.id) AS attempts, COALESCE(SUM(aa.passed), 0) AS passes, MAX(aa.score) AS best
             FROM assessments a
             LEFT JOIN assessment_attempts aa ON aa.assessment_id = a.id AND aa.user_id = :uid AND aa.finished_at IS NOT NULL
             WHERE a.skill_id = :sid
             GROUP BY a.id, a.code, a.kind
             ORDER BY FIELD(a.kind, 'quiz', 'ear', 'performance')",
            ['uid' => $userId, 'sid' => $skillId]
        ));
    }
}
