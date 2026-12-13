<?php

declare(strict_types=1);

namespace App\Modules\Dashboard;

use App\Core\Db;
use PDO;

final class PdoDashboardRepository implements DashboardRepository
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

    public function pillars(): array
    {
        return $this->rows('SELECT id, code, name, priority FROM pillars ORDER BY priority');
    }

    public function skillLevelCounts(int $userId): array
    {
        return $this->rows(
            'SELECT s.pillar_id, COALESCE(us.level, 0) AS level, COUNT(*) AS n
             FROM skills s
             LEFT JOIN user_skills us ON us.skill_id = s.id AND us.user_id = :uid
             GROUP BY s.pillar_id, COALESCE(us.level, 0)',
            ['uid' => $userId]
        );
    }

    public function publishedLessonsPerPillar(): array
    {
        return $this->rows(
            "SELECT t.pillar_id, COUNT(*) AS n
             FROM lessons l JOIN tracks t ON t.id = l.track_id
             WHERE l.status = 'published'
             GROUP BY t.pillar_id"
        );
    }

    public function completedLessonsPerPillar(int $userId): array
    {
        return $this->rows(
            "SELECT t.pillar_id, COUNT(*) AS n
             FROM lessons l
             JOIN tracks t ON t.id = l.track_id
             JOIN lesson_progress lp ON lp.lesson_id = l.id AND lp.user_id = :uid AND lp.status = 'completed'
             WHERE l.status = 'published'
             GROUP BY t.pillar_id",
            ['uid' => $userId]
        );
    }

    public function lessonsInProgress(int $userId): array
    {
        return $this->rows(
            "SELECT l.slug, l.title, lp.sections_done, lp.first_opened_at
             FROM lesson_progress lp JOIN lessons l ON l.id = lp.lesson_id
             WHERE lp.user_id = :uid AND lp.status = 'in_progress' AND l.status = 'published'
             ORDER BY lp.first_opened_at DESC LIMIT 3",
            ['uid' => $userId]
        );
    }

    public function practiceDays(int $userId, string $since): array
    {
        $rows = $this->rows(
            "SELECT DISTINCT session_date FROM practice_sessions
             WHERE user_id = :uid AND status = 'done' AND session_date >= :since
             ORDER BY session_date DESC",
            ['uid' => $userId, 'since' => $since]
        );
        return array_map(static fn (array $r): string => (string) $r['session_date'], $rows);
    }

    public function practicePlan(int $userId): ?array
    {
        $r = $this->rows('SELECT days_mask, created_at FROM practice_plans WHERE user_id = :uid', ['uid' => $userId])[0] ?? null;
        if ($r === null) {
            return null;
        }
        $weeks = [];
        foreach ($this->rows('SELECT week_start, days_mask FROM practice_weeks WHERE user_id = :uid', ['uid' => $userId]) as $w) {
            $weeks[(string) $w['week_start']] = (int) $w['days_mask'];
        }
        return ['days_mask' => (int) $r['days_mask'], 'created_at' => (string) $r['created_at'], 'weeks' => $weeks];
    }

    public function practiceTotals(int $userId, string $from, string $to): array
    {
        $rows = $this->rows(
            "SELECT COUNT(*) AS sessions, COALESCE(SUM(actual_minutes), 0) AS minutes
             FROM practice_sessions
             WHERE user_id = :uid AND status = 'done' AND session_date BETWEEN :from AND :to",
            ['uid' => $userId, 'from' => $from, 'to' => $to]
        );
        return ['sessions' => (int) $rows[0]['sessions'], 'minutes' => (int) $rows[0]['minutes']];
    }

    public function reviewsDue(int $userId, string $today): array
    {
        return $this->rows(
            'SELECT s.name, us.next_review_at
             FROM user_skills us JOIN skills s ON s.id = us.skill_id
             WHERE us.user_id = :uid AND us.level = 4 AND us.next_review_at <= :today
             ORDER BY us.next_review_at LIMIT 10',
            ['uid' => $userId, 'today' => $today]
        );
    }

    public function recentAssessments(int $userId): array
    {
        return $this->rows(
            'SELECT a.title, aa.score, aa.passed, aa.finished_at
             FROM assessment_attempts aa JOIN assessments a ON a.id = aa.assessment_id
             WHERE aa.user_id = :uid AND aa.finished_at IS NOT NULL
             ORDER BY aa.finished_at DESC LIMIT 5',
            ['uid' => $userId]
        );
    }

    public function earTraining(int $userId, string $sinceUtc): array
    {
        return $this->rows(
            'SELECT exercise_type, COUNT(*) AS answered, SUM(correct) AS correct
             FROM ear_answers
             WHERE user_id = :uid AND answered_at >= :since_utc
             GROUP BY exercise_type',
            ['uid' => $userId, 'since_utc' => $sinceUtc]
        );
    }

    public function referenceCounts(): array
    {
        $rows = $this->rows(
            "SELECT (SELECT COUNT(*) FROM chord_types) AS chord_types,
                    (SELECT COUNT(*) FROM scale_types) AS scale_types,
                    (SELECT COUNT(*) FROM progressions WHERE source = 'curated') AS progressions,
                    (SELECT COUNT(*) FROM tunings WHERE user_id IS NULL) AS tunings"
        );
        return $rows[0];
    }
}
