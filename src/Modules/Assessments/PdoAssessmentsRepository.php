<?php

declare(strict_types=1);

namespace App\Modules\Assessments;

use App\Core\Db;
use App\Modules\Progress\MasteryRules;
use PDO;
use Throwable;

final class PdoAssessmentsRepository implements AssessmentsRepository
{
    private ?Reference $reference = null;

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

    public function reference(): Reference
    {
        return $this->reference ??= Reference::fromDb($this->db);
    }

    public function pillars(): array
    {
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'], 'code' => (string) $r['code'], 'name' => (string) $r['name'], 'priority' => (int) $r['priority'],
        ], $this->rows('SELECT id, code, name, priority FROM pillars ORDER BY priority, sort_order'));
    }

    public function skills(int $userId): array
    {
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'], 'code' => (string) $r['code'], 'name' => (string) $r['name'], 'kind' => (string) $r['kind'],
            'pillar_id' => (int) $r['pillar_id'], 'sort_order' => (int) $r['sort_order'], 'level' => (int) $r['level'],
            'chord_code' => $r['chord_code'] === null ? null : (string) $r['chord_code'],
            'scale_code' => $r['scale_code'] === null ? null : (string) $r['scale_code'],
            'progression_code' => $r['progression_code'] === null ? null : (string) $r['progression_code'],
            'next_review_at' => $r['next_review_at'] === null ? null : (string) $r['next_review_at'],
        ], $this->rows(
            'SELECT s.id, s.code, s.name, s.kind, s.pillar_id, s.sort_order, COALESCE(us.level, 0) AS level, us.next_review_at,
                    c.code AS chord_code, st.code AS scale_code, p.code AS progression_code
             FROM skills s
             LEFT JOIN user_skills us ON us.skill_id = s.id AND us.user_id = :uid
             LEFT JOIN chord_types c ON c.id = s.chord_type_id
             LEFT JOIN scale_types st ON st.id = s.scale_type_id
             LEFT JOIN progressions p ON p.id = s.progression_id
             ORDER BY s.pillar_id, s.sort_order, s.id',
            ['uid' => $userId]
        ));
    }

    public function assessments(): array
    {
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'], 'code' => (string) $r['code'], 'skill_id' => (int) $r['skill_id'], 'title' => (string) $r['title'],
            'kind' => (string) $r['kind'], 'is_applied' => (int) $r['is_applied'] === 1, 'pass_score' => (int) $r['pass_score'],
        ], $this->rows('SELECT id, code, skill_id, title, kind, is_applied, pass_score FROM assessments ORDER BY id'));
    }

    public function stats(int $userId): array
    {
        $out = [];
        foreach ($this->rows(
            'SELECT aa.assessment_id, COUNT(*) AS attempts, SUM(aa.passed) AS passes, MAX(aa.score) AS best,
                    MAX(aa.finished_at) AS last_at
             FROM assessment_attempts aa
             WHERE aa.user_id = :uid AND aa.finished_at IS NOT NULL
             GROUP BY aa.assessment_id',
            ['uid' => $userId]
        ) as $r) {
            $out[(int) $r['assessment_id']] = [
                'attempts' => (int) $r['attempts'], 'passes' => (int) $r['passes'], 'best' => $r['best'] === null ? null : (int) $r['best'],
                'last_score' => null, 'last_passed' => null, 'last_at' => $r['last_at'] === null ? null : (string) $r['last_at'],
            ];
        }
        // The latest attempt of each assessment.
        foreach ($this->rows(
            'SELECT aa.assessment_id, aa.score, aa.passed
             FROM assessment_attempts aa
             JOIN (SELECT assessment_id, MAX(id) AS id FROM assessment_attempts
                   WHERE user_id = :uid AND finished_at IS NOT NULL GROUP BY assessment_id) last ON last.id = aa.id',
            ['uid' => $userId]
        ) as $r) {
            $id = (int) $r['assessment_id'];
            if (isset($out[$id])) {
                $out[$id]['last_score'] = (int) $r['score'];
                $out[$id]['last_passed'] = (int) $r['passed'] === 1;
            }
        }
        return $out;
    }

    public function skillAttempts(int $userId, int $skillId): array
    {
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'], 'assessment_id' => (int) $r['assessment_id'], 'at' => (string) $r['finished_at'],
            'score' => (int) $r['score'], 'passed' => (int) $r['passed'] === 1, 'applied' => (int) $r['is_applied'] === 1,
        ], $this->rows(
            'SELECT aa.id, aa.assessment_id, aa.finished_at, aa.score, aa.passed, a.is_applied
             FROM assessment_attempts aa JOIN assessments a ON a.id = aa.assessment_id
             WHERE aa.user_id = :uid AND a.skill_id = :sid AND aa.finished_at IS NOT NULL
             ORDER BY aa.finished_at, aa.id',
            ['uid' => $userId, 'sid' => $skillId]
        ));
    }

    public function openAttempt(int $userId, int $assessmentId): ?int
    {
        $id = $this->rows(
            'SELECT id FROM assessment_attempts WHERE user_id = :uid AND assessment_id = :aid AND finished_at IS NULL ORDER BY id DESC LIMIT 1',
            ['uid' => $userId, 'aid' => $assessmentId]
        )[0]['id'] ?? null;
        return $id === null ? null : (int) $id;
    }

    public function createAttempt(int $userId, int $assessmentId, array $details): int
    {
        $this->db->pdo()->prepare(
            'INSERT INTO assessment_attempts (user_id, assessment_id, details) VALUES (:uid, :aid, :d)'
        )->execute(['uid' => $userId, 'aid' => $assessmentId, 'd' => json_encode($details, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
        return (int) $this->db->pdo()->lastInsertId();
    }

    public function attempt(int $userId, int $attemptId): ?array
    {
        $r = $this->rows(
            'SELECT id, assessment_id, started_at, finished_at, score, passed, details FROM assessment_attempts WHERE id = :id AND user_id = :uid',
            ['id' => $attemptId, 'uid' => $userId]
        )[0] ?? null;
        if ($r === null) {
            return null;
        }
        $details = json_decode((string) ($r['details'] ?? '{}'), true);
        return [
            'id' => (int) $r['id'], 'assessment_id' => (int) $r['assessment_id'], 'started_at' => (string) $r['started_at'],
            'finished_at' => $r['finished_at'] === null ? null : (string) $r['finished_at'],
            'score' => $r['score'] === null ? null : (int) $r['score'], 'passed' => $r['passed'] === null ? null : (int) $r['passed'] === 1,
            'details' => is_array($details) ? $details : [],
        ];
    }

    public function finishAttempt(int $userId, int $attemptId, int $skillId, int $score, bool $passed, array $details, array $earAnswers): ?array
    {
        $pdo = $this->db->pdo();
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare(
                'UPDATE assessment_attempts SET finished_at = UTC_TIMESTAMP(), score = :score, passed = :passed, details = :d
                 WHERE id = :id AND user_id = :uid AND finished_at IS NULL'
            );
            $st->execute([
                'score' => $score, 'passed' => $passed ? 1 : 0, 'd' => json_encode($details, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'id' => $attemptId, 'uid' => $userId,
            ]);
            if ($st->rowCount() !== 1) {
                $pdo->rollBack();
                return null;
            }
            $ear = $pdo->prepare(
                'INSERT INTO ear_answers (user_id, assessment_attempt_id, exercise_type, item_key, prompt, answer, correct)
                 VALUES (:uid, :aid, :type, :item, :prompt, :answer, :correct)'
            );
            foreach ($earAnswers as $a) {
                $ear->execute([
                    'uid' => $userId, 'aid' => $attemptId, 'type' => $a['type'], 'item' => substr($a['item'], 0, 60),
                    'prompt' => json_encode($a['prompt'], JSON_THROW_ON_ERROR), 'answer' => substr($a['answer'], 0, 60), 'correct' => $a['correct'] ? 1 : 0,
                ]);
            }
            $before = (int) ($this->rows(
                'SELECT level FROM user_skills WHERE user_id = :uid AND skill_id = :sid FOR UPDATE',
                ['uid' => $userId, 'sid' => $skillId]
            )[0]['level'] ?? 0);
            $history = array_map(static fn (array $a): array => ['at' => $a['at'], 'passed' => $a['passed'], 'applied' => $a['applied']], $this->skillAttempts($userId, $skillId));
            $m = MasteryRules::afterAssessments($before, $history);
            $pdo->prepare(
                'INSERT INTO user_skills (user_id, skill_id, level, first_passed_at, last_passed_at, mastered_at, next_review_at)
                 VALUES (:uid, :sid, :level, :fp, :lp, :ma, :nr)
                 ON DUPLICATE KEY UPDATE level = VALUES(level), first_passed_at = VALUES(first_passed_at),
                   last_passed_at = VALUES(last_passed_at), mastered_at = VALUES(mastered_at), next_review_at = VALUES(next_review_at)'
            )->execute([
                'uid' => $userId, 'sid' => $skillId, 'level' => $m['level'], 'fp' => $m['first_passed_at'], 'lp' => $m['last_passed_at'],
                'ma' => $m['mastered_at'], 'nr' => $m['next_review_at'],
            ]);
            $pdo->commit();
            return ['before' => $before, 'after' => $m['level'], 'next_review_at' => $m['next_review_at']];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public function recentAttempts(int $userId, int $limit): array
    {
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'], 'code' => (string) $r['code'], 'title' => (string) $r['title'], 'score' => (int) $r['score'],
            'passed' => (int) $r['passed'] === 1, 'finished_at' => (string) $r['finished_at'], 'skill_code' => (string) $r['skill_code'],
        ], $this->rows(
            'SELECT aa.id, a.code, a.title, aa.score, aa.passed, aa.finished_at, s.code AS skill_code
             FROM assessment_attempts aa JOIN assessments a ON a.id = aa.assessment_id JOIN skills s ON s.id = a.skill_id
             WHERE aa.user_id = :uid AND aa.finished_at IS NOT NULL
             ORDER BY aa.finished_at DESC, aa.id DESC LIMIT ' . max(1, min(50, $limit)),
            ['uid' => $userId]
        ));
    }

    /**
     * Inserts or renames the assessment rows (bin/sync-assessments.php). Existing rows keep their ids, so
     * attempts are kept. Returns [inserted, updated].
     *
     * @param array<int,array{code:string,skill_id:int,title:string,kind:string,is_applied:bool,config:array<string,mixed>,pass_score:int}> $rows
     * @return array{0:int,1:int}
     */
    public function syncAssessments(array $rows): array
    {
        $pdo = $this->db->pdo();
        $existing = [];
        foreach ($this->rows('SELECT code, skill_id, title, kind, is_applied, pass_score, config FROM assessments') as $r) {
            $existing[(string) $r['code']] = $r;
        }
        $ins = $pdo->prepare(
            'INSERT INTO assessments (code, skill_id, title, kind, is_applied, config, pass_score) VALUES (:code, :sid, :title, :kind, :applied, :config, :pass)'
        );
        $upd = $pdo->prepare(
            'UPDATE assessments SET skill_id = :sid, title = :title, kind = :kind, is_applied = :applied, config = :config, pass_score = :pass WHERE code = :code'
        );
        $inserted = $updated = 0;
        $pdo->beginTransaction();
        try {
            foreach ($rows as $r) {
                $params = [
                    'code' => $r['code'], 'sid' => $r['skill_id'], 'title' => $r['title'], 'kind' => $r['kind'],
                    'applied' => $r['is_applied'] ? 1 : 0, 'config' => json_encode($r['config'], JSON_THROW_ON_ERROR), 'pass' => $r['pass_score'],
                ];
                $old = $existing[$r['code']] ?? null;
                if ($old === null) {
                    $ins->execute($params);
                    $inserted++;
                } elseif ((int) $old['skill_id'] !== $r['skill_id'] || (string) $old['title'] !== $r['title'] || (string) $old['kind'] !== $r['kind']
                    || (int) $old['is_applied'] !== ($r['is_applied'] ? 1 : 0) || (int) $old['pass_score'] !== $r['pass_score']
                    || json_decode((string) $old['config'], true) != $r['config']) {
                    $upd->execute($params);
                    $updated++;
                }
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        return [$inserted, $updated];
    }
}
