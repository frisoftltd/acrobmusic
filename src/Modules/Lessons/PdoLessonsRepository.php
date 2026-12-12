<?php

declare(strict_types=1);

namespace App\Modules\Lessons;

use App\Core\Db;
use PDO;
use Throwable;

final class PdoLessonsRepository implements LessonsRepository
{
    private ?Catalog $catalog = null;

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

    public function catalog(): Catalog
    {
        return $this->catalog ??= Catalog::fromDb($this->db);
    }

    private const LESSON_SQL = "SELECT l.id, l.slug, l.title, l.summary, l.level, l.estimated_minutes,
            t.code AS track_code, t.name AS track_name, t.description AS track_description,
            p.code AS pillar_code, p.name AS pillar_name,
            lp.status, COALESCE(lp.sections_done, 0) AS sections_done, lp.completed_at, lp.self_rating, lp.self_assessment
        FROM lessons l
        JOIN tracks t ON t.id = l.track_id
        JOIN pillars p ON p.id = t.pillar_id
        LEFT JOIN lesson_progress lp ON lp.lesson_id = l.id AND lp.user_id = :uid
        WHERE l.status = 'published'";

    public function lessonList(int $userId): array
    {
        return $this->rows(self::LESSON_SQL . ' ORDER BY p.priority, t.sort_order, t.id, l.sort_order, l.level, l.title', ['uid' => $userId]);
    }

    public function lesson(int $userId, string $slug): ?array
    {
        return $this->rows(self::LESSON_SQL . ' AND l.slug = :slug', ['uid' => $userId, 'slug' => $slug])[0] ?? null;
    }

    public function sections(int $lessonId): array
    {
        $out = [];
        foreach ($this->rows('SELECT kind, body_md FROM lesson_sections WHERE lesson_id = :id ORDER BY position', ['id' => $lessonId]) as $r) {
            $out[(string) $r['kind']] = (string) $r['body_md'];
        }
        return $out;
    }

    public function skills(int $userId, int $lessonId): array
    {
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'], 'code' => (string) $r['code'], 'name' => (string) $r['name'],
            'role' => (string) $r['role'], 'level' => (int) $r['level'],
        ], $this->rows(
            "SELECT s.id, s.code, s.name, ls.role, COALESCE(us.level, 0) AS level
             FROM lesson_skills ls JOIN skills s ON s.id = ls.skill_id
             LEFT JOIN user_skills us ON us.skill_id = s.id AND us.user_id = :uid
             WHERE ls.lesson_id = :id
             ORDER BY ls.role = 'practises', s.pillar_id, s.sort_order",
            ['uid' => $userId, 'id' => $lessonId]
        ));
    }

    public function prerequisites(int $userId, int $lessonId): array
    {
        return array_map(static fn (array $r): array => [
            'slug' => (string) $r['slug'], 'title' => (string) $r['title'], 'status' => $r['status'] === null ? null : (string) $r['status'],
        ], $this->rows(
            "SELECT l.slug, l.title, lp.status
             FROM lesson_prerequisites pr JOIN lessons l ON l.id = pr.requires_lesson_id AND l.status = 'published'
             LEFT JOIN lesson_progress lp ON lp.lesson_id = l.id AND lp.user_id = :uid
             WHERE pr.lesson_id = :id ORDER BY l.sort_order",
            ['uid' => $userId, 'id' => $lessonId]
        ));
    }

    public function saveSections(int $userId, int $lessonId, int $sectionsDone): void
    {
        $this->db->pdo()->prepare(
            "INSERT INTO lesson_progress (user_id, lesson_id, status, sections_done, first_opened_at)
             VALUES (:uid, :lid, 'in_progress', :done, UTC_TIMESTAMP())
             ON DUPLICATE KEY UPDATE sections_done = IF(status = 'completed', 255, VALUES(sections_done))"
        )->execute(['uid' => $userId, 'lid' => $lessonId, 'done' => $sectionsDone]);
    }

    public function saveSelfAssessment(int $userId, int $lessonId, int $rating, array $answers): void
    {
        $this->db->pdo()->prepare(
            "INSERT INTO lesson_progress (user_id, lesson_id, status, sections_done, self_rating, self_assessment, first_opened_at)
             VALUES (:uid, :lid, 'in_progress', 0, :rating, :answers, UTC_TIMESTAMP())
             ON DUPLICATE KEY UPDATE self_rating = VALUES(self_rating), self_assessment = VALUES(self_assessment)"
        )->execute(['uid' => $userId, 'lid' => $lessonId, 'rating' => $rating, 'answers' => json_encode($answers, JSON_THROW_ON_ERROR)]);
    }

    public function complete(int $userId, int $lessonId, int $rating, array $answers, array $skillIds): void
    {
        $pdo = $this->db->pdo();
        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                "INSERT INTO lesson_progress (user_id, lesson_id, status, sections_done, self_rating, self_assessment, first_opened_at, completed_at)
                 VALUES (:uid, :lid, 'completed', 255, :rating, :answers, UTC_TIMESTAMP(), UTC_TIMESTAMP())
                 ON DUPLICATE KEY UPDATE status = 'completed', sections_done = 255, self_rating = VALUES(self_rating),
                     self_assessment = VALUES(self_assessment), completed_at = COALESCE(completed_at, VALUES(completed_at))"
            )->execute(['uid' => $userId, 'lid' => $lessonId, 'rating' => $rating, 'answers' => json_encode($answers, JSON_THROW_ON_ERROR)]);
            $skill = $pdo->prepare(
                'INSERT INTO user_skills (user_id, skill_id, level, self_rating) VALUES (:uid, :sid, 1, :rating)
                 ON DUPLICATE KEY UPDATE level = GREATEST(level, 1), self_rating = VALUES(self_rating)'
            );
            foreach ($skillIds as $sid) {
                $skill->execute(['uid' => $userId, 'sid' => $sid, 'rating' => $rating]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}
