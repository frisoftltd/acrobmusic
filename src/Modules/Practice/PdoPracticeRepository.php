<?php

declare(strict_types=1);

namespace App\Modules\Practice;

use App\Core\Db;
use App\Modules\Lessons\Catalog;
use App\Modules\Progress\MasteryRules;
use PDO;
use Throwable;

final class PdoPracticeRepository implements PracticeRepository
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

    public function plan(int $userId): ?array
    {
        $r = $this->rows('SELECT days_mask, sessions_per_day, session_minutes, created_at FROM practice_plans WHERE user_id = :uid', ['uid' => $userId])[0] ?? null;
        return $r === null ? null : [
            'days_mask' => (int) $r['days_mask'], 'sessions_per_day' => (int) $r['sessions_per_day'],
            'session_minutes' => (int) $r['session_minutes'], 'created_at' => (string) $r['created_at'],
        ];
    }

    public function savePlan(int $userId, int $daysMask): void
    {
        $this->db->pdo()->prepare(
            'INSERT INTO practice_plans (user_id, days_mask) VALUES (:uid, :mask)
             ON DUPLICATE KEY UPDATE days_mask = VALUES(days_mask)'
        )->execute(['uid' => $userId, 'mask' => $daysMask]);
    }

    public function catalog(): Catalog
    {
        return $this->catalog ??= Catalog::fromDb($this->db);
    }

    public function lessonSection(string $slug, string $kind): ?string
    {
        $r = $this->rows(
            "SELECT ls.body_md FROM lesson_sections ls JOIN lessons l ON l.id = ls.lesson_id
             WHERE l.slug = :slug AND l.status = 'published' AND ls.kind = :kind",
            ['slug' => $slug, 'kind' => $kind]
        )[0] ?? null;
        return $r === null ? null : (string) $r['body_md'];
    }

    public function weekMasks(int $userId, string $from, string $to): array
    {
        $out = [];
        foreach ($this->rows('SELECT week_start, days_mask FROM practice_weeks WHERE user_id = :uid AND week_start BETWEEN :f AND :t', ['uid' => $userId, 'f' => $from, 't' => $to]) as $r) {
            $out[(string) $r['week_start']] = (int) $r['days_mask'];
        }
        return $out;
    }

    public function saveWeek(int $userId, string $weekStart, ?int $daysMask): void
    {
        if ($daysMask === null) {
            $this->db->pdo()->prepare('DELETE FROM practice_weeks WHERE user_id = :uid AND week_start = :w')
                ->execute(['uid' => $userId, 'w' => $weekStart]);
            return;
        }
        $this->db->pdo()->prepare(
            'INSERT INTO practice_weeks (user_id, week_start, days_mask) VALUES (:uid, :w, :mask)
             ON DUPLICATE KEY UPDATE days_mask = VALUES(days_mask)'
        )->execute(['uid' => $userId, 'w' => $weekStart, 'mask' => $daysMask]);
    }

    public function dropUnstarted(int $userId, array $dates): void
    {
        $st = $this->db->pdo()->prepare(
            "DELETE FROM practice_sessions WHERE user_id = :uid AND session_date = :d AND status = 'planned' AND started_at IS NULL"
        );
        foreach ($dates as $d) {
            $st->execute(['uid' => $userId, 'd' => $d]);
        }
    }

    public function pillars(): array
    {
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'], 'code' => (string) $r['code'], 'name' => (string) $r['name'], 'priority' => (int) $r['priority'],
        ], $this->rows('SELECT id, code, name, priority FROM pillars ORDER BY priority, id'));
    }

    public function skills(int $userId): array
    {
        return $this->rows(
            'SELECT s.id, s.code, s.name, s.kind, p.code AS pillar, s.sort_order,
                    COALESCE(us.level, 0) AS level, us.next_review_at,
                    c.code AS chord_code, c.symbol AS chord_symbol, c.formula AS chord_formula,
                    st.code AS scale_code, st.name AS scale_name, st.formula AS scale_formula,
                    pr.code AS prog_code
             FROM skills s
             JOIN pillars p ON p.id = s.pillar_id
             LEFT JOIN user_skills us ON us.skill_id = s.id AND us.user_id = :uid
             LEFT JOIN chord_types c ON c.id = s.chord_type_id
             LEFT JOIN scale_types st ON st.id = s.scale_type_id
             LEFT JOIN progressions pr ON pr.id = s.progression_id
             ORDER BY p.priority, s.sort_order, s.id',
            ['uid' => $userId]
        );
    }

    public function lessonLinks(int $userId): array
    {
        return $this->rows(
            "SELECT ls.skill_id, ls.role, l.slug, l.title, lp.status,
                    (p.priority * 1000000 + t.sort_order * 1000 + l.sort_order) AS lesson_order,
                    bt.body_md AS backing_md
             FROM lesson_skills ls
             JOIN lessons l ON l.id = ls.lesson_id AND l.status = 'published'
             JOIN tracks t ON t.id = l.track_id
             JOIN pillars p ON p.id = t.pillar_id
             LEFT JOIN lesson_progress lp ON lp.lesson_id = l.id AND lp.user_id = :uid
             LEFT JOIN lesson_sections bt ON bt.lesson_id = l.id AND bt.kind = 'backing_track'
             ORDER BY lesson_order, l.id",
            ['uid' => $userId]
        );
    }

    public function progressions(): array
    {
        $out = [];
        foreach ($this->rows("SELECT code, name, tonality, style, steps FROM progressions WHERE source = 'curated' ORDER BY id") as $r) {
            $out[] = [
                'code' => (string) $r['code'], 'name' => (string) $r['name'], 'tonality' => (string) $r['tonality'],
                'style' => (string) $r['style'], 'steps' => json_decode((string) $r['steps'], true, 8, JSON_THROW_ON_ERROR),
            ];
        }
        return $out;
    }

    public function chordTypes(): array
    {
        $out = [];
        foreach ($this->rows('SELECT code, symbol, formula FROM chord_types ORDER BY sort_order') as $r) {
            $out[(string) $r['code']] = array_map('strval', $r);
        }
        return $out;
    }

    public function scaleChords(): array
    {
        $out = [];
        foreach ($this->rows(
            'SELECT s.code AS scale, c.code AS chord FROM chord_scale_options o
             JOIN scale_types s ON s.id = o.scale_type_id JOIN chord_types c ON c.id = o.chord_type_id
             ORDER BY s.code, o.preference, c.sort_order'
        ) as $r) {
            $out[(string) $r['scale']] ??= (string) $r['chord'];
        }
        return $out;
    }

    public function practiceBySkill(int $userId): array
    {
        $out = [];
        foreach ($this->rows(
            "SELECT pi.skill_id, COUNT(*) AS items, COUNT(DISTINCT ps.session_date) AS days, MAX(ps.session_date) AS last
             FROM practice_items pi JOIN practice_sessions ps ON ps.id = pi.session_id
             WHERE ps.user_id = :uid AND ps.status = 'done' AND pi.completed = 1
             GROUP BY pi.skill_id",
            ['uid' => $userId]
        ) as $r) {
            $out[(int) $r['skill_id']] = ['items' => (int) $r['items'], 'days' => (int) $r['days'], 'last' => (string) $r['last']];
        }
        return $out;
    }

    public function focusCounts(int $userId): array
    {
        $out = [];
        foreach ($this->rows(
            'SELECT p.code, COUNT(*) AS n FROM practice_sessions ps JOIN pillars p ON p.id = ps.focus_pillar_id
             WHERE ps.user_id = :uid GROUP BY p.code',
            ['uid' => $userId]
        ) as $r) {
            $out[(string) $r['code']] = (int) $r['n'];
        }
        return $out;
    }

    public function plannedDaysBefore(int $userId, string $date): int
    {
        return (int) ($this->rows(
            'SELECT COUNT(DISTINCT session_date) AS n FROM practice_sessions WHERE user_id = :uid AND slot IS NOT NULL AND session_date < :d',
            ['uid' => $userId, 'd' => $date]
        )[0]['n'] ?? 0);
    }

    private const SESSION_SQL = 'SELECT ps.id, ps.session_date, ps.slot, ps.status, ps.key_root, ps.planned_minutes, ps.actual_minutes,
            ps.reflection_md, ps.started_at, ps.ended_at, p.code AS focus, p.name AS focus_name
        FROM practice_sessions ps LEFT JOIN pillars p ON p.id = ps.focus_pillar_id';

    public function sessionsOn(int $userId, string $date): array
    {
        return $this->rows(self::SESSION_SQL . ' WHERE ps.user_id = :uid AND ps.session_date = :d ORDER BY ps.slot IS NULL, ps.slot, ps.id', ['uid' => $userId, 'd' => $date]);
    }

    public function sessionsBetween(int $userId, string $from, string $to): array
    {
        return $this->rows(
            self::SESSION_SQL . ' WHERE ps.user_id = :uid AND ps.session_date BETWEEN :f AND :t ORDER BY ps.session_date, ps.slot, ps.id',
            ['uid' => $userId, 'f' => $from, 't' => $to]
        );
    }

    public function createDay(int $userId, string $date, string $key, int $minutes, array $sessions): void
    {
        $pdo = $this->db->pdo();
        $pdo->beginTransaction();
        try {
            $ex = $pdo->prepare(
                'INSERT INTO exercises (code, lesson_id, skill_id, title, category, instructions_md, params, measure, target_value, min_minutes, difficulty)
                 VALUES (:code, (SELECT id FROM lessons WHERE slug = :slug), :skill, :title, :cat, :md, :params, :measure, :target, :min, 2)
                 ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id), lesson_id = VALUES(lesson_id), skill_id = VALUES(skill_id), title = VALUES(title),
                     category = VALUES(category), instructions_md = VALUES(instructions_md), params = VALUES(params),
                     measure = VALUES(measure), target_value = VALUES(target_value), min_minutes = VALUES(min_minutes)'
            );
            $ps = $pdo->prepare(
                "INSERT INTO practice_sessions (user_id, session_date, slot, focus_pillar_id, key_root, planned_minutes, status)
                 VALUES (:uid, :d, :slot, :focus, :key, :min, 'planned')"
            );
            $pi = $pdo->prepare(
                'INSERT INTO practice_items (session_id, position, category, exercise_id, skill_id, reason, planned_minutes)
                 VALUES (:sid, :pos, :cat, :ex, :skill, :reason, :min)'
            );
            foreach ($sessions as $slot => $s) {
                $ps->execute(['uid' => $userId, 'd' => $date, 'slot' => $slot, 'focus' => $s['focus_id'], 'key' => $key, 'min' => $minutes]);
                $sid = (int) $pdo->lastInsertId();
                foreach ($s['items'] as $it) {
                    $ex->execute([
                        'code' => $it['code'], 'slug' => $it['lesson_slug'], 'skill' => $it['skill_id'], 'title' => mb_substr($it['title'], 0, 200),
                        'cat' => $it['category'], 'md' => implode("\n", array_map(static fn (string $s): string => '- ' . $s, $it['steps'])),
                        'params' => json_encode([
                            'block' => $it['block'], 'steps' => $it['steps'], 'links' => $it['links'], 'backing' => $it['backing'],
                            'quiz' => $it['quiz'], 'lesson_slug' => $it['lesson_slug'],
                        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                        'measure' => $it['measure'], 'target' => $it['target'], 'min' => $it['minutes'],
                    ]);
                    $exId = (int) $pdo->lastInsertId();
                    $pi->execute([
                        'sid' => $sid, 'pos' => $it['position'], 'cat' => $it['category'], 'ex' => $exId,
                        'skill' => $it['skill_id'], 'reason' => mb_substr($it['reason'], 0, 255), 'min' => $it['minutes'],
                    ]);
                }
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public function session(int $userId, int $sessionId): ?array
    {
        return $this->rows(self::SESSION_SQL . ' WHERE ps.user_id = :uid AND ps.id = :id', ['uid' => $userId, 'id' => $sessionId])[0] ?? null;
    }

    public function items(int $sessionId): array
    {
        return $this->rows(
            "SELECT pi.id, pi.position, pi.category, pi.reason, pi.planned_minutes, pi.actual_minutes, pi.completed, pi.result_value, pi.notes,
                    e.code AS exercise_code, e.title, e.measure, e.target_value, e.params,
                    s.id AS skill_id, s.code AS skill_code, s.name AS skill_name, s.kind AS skill_kind,
                    ct.code AS chord_code, st.code AS scale_code,
                    (SELECT p2.result_value FROM practice_items p2 JOIN practice_sessions s2 ON s2.id = p2.session_id
                     WHERE p2.exercise_id = pi.exercise_id AND s2.user_id = ps.user_id AND s2.status = 'done' AND p2.completed = 1
                       AND p2.result_value IS NOT NULL AND p2.id <> pi.id
                     ORDER BY p2.completed_at DESC, p2.id DESC LIMIT 1) AS last_result
             FROM practice_items pi
             JOIN practice_sessions ps ON ps.id = pi.session_id
             JOIN exercises e ON e.id = pi.exercise_id
             JOIN skills s ON s.id = pi.skill_id
             LEFT JOIN chord_types ct ON ct.id = s.chord_type_id
             LEFT JOIN scale_types st ON st.id = s.scale_type_id
             WHERE pi.session_id = :sid ORDER BY pi.position",
            ['sid' => $sessionId]
        );
    }

    public function startSession(int $userId, int $sessionId): void
    {
        $this->db->pdo()->prepare(
            "UPDATE practice_sessions SET status = 'active', started_at = COALESCE(started_at, UTC_TIMESTAMP())
             WHERE id = :id AND user_id = :uid AND status = 'planned'"
        )->execute(['id' => $sessionId, 'uid' => $userId]);
    }

    public function finishSession(int $userId, int $sessionId, array $results, ?string $reflection, string $endedUtc): array
    {
        $pdo = $this->db->pdo();
        $pdo->beginTransaction();
        try {
            $item = $pdo->prepare(
                'UPDATE practice_items SET completed = :done, actual_minutes = :min, result_value = :res, notes = :notes,
                     completed_at = IF(:done2 = 1, :ended, NULL)
                 WHERE id = :id AND session_id = :sid'
            );
            $total = 0;
            foreach ($results as $id => $r) {
                $total += $r['minutes'];
                $item->execute([
                    'done' => $r['completed'] ? 1 : 0, 'done2' => $r['completed'] ? 1 : 0, 'min' => $r['minutes'], 'res' => $r['result'],
                    'notes' => $r['notes'], 'ended' => $endedUtc, 'id' => $id, 'sid' => $sessionId,
                ]);
            }
            $pdo->prepare(
                "UPDATE practice_sessions SET status = 'done', actual_minutes = :min, reflection_md = :refl, ended_at = :ended,
                     started_at = COALESCE(started_at, DATE_SUB(:ended2, INTERVAL :min2 MINUTE))
                 WHERE id = :id AND user_id = :uid"
            )->execute(['min' => $total, 'min2' => $total, 'refl' => $reflection, 'ended' => $endedUtc, 'ended2' => $endedUtc, 'id' => $sessionId, 'uid' => $userId]);

            // Ratings by skill (the last one given wins) and the skills practised.
            $skills = [];
            foreach ($this->rows('SELECT id, skill_id, completed FROM practice_items WHERE session_id = :sid', ['sid' => $sessionId]) as $r) {
                $sid = (int) $r['skill_id'];
                $rating = $results[(int) $r['id']]['rating'] ?? null;
                if ((int) $r['completed'] === 1) {
                    $skills[$sid] ??= null;
                    if ($rating !== null) {
                        $skills[$sid] = $rating;
                    }
                }
            }
            $changes = [];
            $count = $pdo->prepare(
                "SELECT COUNT(*) AS items, COUNT(DISTINCT ps.session_date) AS days
                 FROM practice_items pi JOIN practice_sessions ps ON ps.id = pi.session_id
                 WHERE ps.user_id = :uid AND ps.status = 'done' AND pi.completed = 1 AND pi.skill_id = :sid"
            );
            $current = $pdo->prepare('SELECT us.level, s.name FROM skills s LEFT JOIN user_skills us ON us.skill_id = s.id AND us.user_id = :uid WHERE s.id = :sid');
            $save = $pdo->prepare(
                'INSERT INTO user_skills (user_id, skill_id, level, practice_count, practice_days, self_rating, last_practised_at)
                 VALUES (:uid, :sid, :level, :items, :days, :rating, :ended)
                 ON DUPLICATE KEY UPDATE level = VALUES(level), practice_count = VALUES(practice_count), practice_days = VALUES(practice_days),
                     self_rating = COALESCE(VALUES(self_rating), self_rating), last_practised_at = VALUES(last_practised_at)'
            );
            foreach ($skills as $sid => $rating) {
                $count->execute(['uid' => $userId, 'sid' => $sid]);
                $c = $count->fetch(PDO::FETCH_ASSOC);
                $current->execute(['uid' => $userId, 'sid' => $sid]);
                $cur = $current->fetch(PDO::FETCH_ASSOC);
                $before = (int) ($cur['level'] ?? 0);
                $after = MasteryRules::afterPractice($before, (int) $c['items'], (int) $c['days']);
                $save->execute([
                    'uid' => $userId, 'sid' => $sid, 'level' => $after, 'items' => (int) $c['items'], 'days' => (int) $c['days'],
                    'rating' => $rating, 'ended' => $endedUtc,
                ]);
                $changes[] = [
                    'skill_id' => $sid, 'name' => (string) ($cur['name'] ?? ''), 'before' => $before, 'after' => $after,
                    'items' => (int) $c['items'], 'days' => (int) $c['days'],
                ];
            }
            $pdo->commit();
            return $changes;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public function doneDates(int $userId, string $since): array
    {
        return array_map(static fn (array $r): string => (string) $r['session_date'], $this->rows(
            "SELECT DISTINCT session_date FROM practice_sessions WHERE user_id = :uid AND status = 'done' AND session_date >= :since ORDER BY session_date DESC",
            ['uid' => $userId, 'since' => $since]
        ));
    }

    public function minutesByPillar(int $userId, string $since): array
    {
        return array_map(static fn (array $r): array => [
            'pillar' => (string) $r['code'], 'name' => (string) $r['name'], 'minutes' => (int) $r['minutes'],
        ], $this->rows(
            "SELECT p.code, p.name, COALESCE(SUM(pi.actual_minutes), 0) AS minutes
             FROM practice_items pi
             JOIN practice_sessions ps ON ps.id = pi.session_id
             JOIN skills s ON s.id = pi.skill_id
             JOIN pillars p ON p.id = s.pillar_id
             WHERE ps.user_id = :uid AND ps.status = 'done' AND pi.completed = 1 AND ps.session_date >= :since
             GROUP BY p.code, p.name, p.priority ORDER BY p.priority",
            ['uid' => $userId, 'since' => $since]
        ));
    }

    public function recentSessions(int $userId, int $limit): array
    {
        $limit = max(1, min(50, $limit));
        $sessions = $this->rows(
            self::SESSION_SQL . " WHERE ps.user_id = :uid AND ps.status = 'done' ORDER BY ps.session_date DESC, ps.slot DESC, ps.id DESC LIMIT {$limit}",
            ['uid' => $userId]
        );
        foreach ($sessions as &$s) {
            $s['items'] = $this->rows(
                'SELECT e.title, pi.completed, pi.actual_minutes, pi.result_value, e.measure FROM practice_items pi
                 JOIN exercises e ON e.id = pi.exercise_id WHERE pi.session_id = :sid ORDER BY pi.position',
                ['sid' => (int) $s['id']]
            );
        }
        return $sessions;
    }

    public function markKnown(int $userId, int $skillId): int
    {
        $this->db->pdo()->prepare(
            'INSERT INTO user_skills (user_id, skill_id, level) VALUES (:uid, :sid, 2)
             ON DUPLICATE KEY UPDATE level = GREATEST(level, 2)'
        )->execute(['uid' => $userId, 'sid' => $skillId]);
        return (int) ($this->rows('SELECT level FROM user_skills WHERE user_id = :uid AND skill_id = :sid', ['uid' => $userId, 'sid' => $skillId])[0]['level'] ?? 2);
    }

    public function saveEarAnswer(int $userId, string $type, string $itemKey, array $prompt, string $answer, bool $correct, ?int $ms): void
    {
        $this->db->pdo()->prepare(
            'INSERT INTO ear_answers (user_id, exercise_type, item_key, prompt, answer, correct, response_ms)
             VALUES (:uid, :type, :key, :prompt, :answer, :correct, :ms)'
        )->execute([
            'uid' => $userId, 'type' => $type, 'key' => $itemKey, 'prompt' => json_encode($prompt, JSON_THROW_ON_ERROR),
            'answer' => $answer, 'correct' => $correct ? 1 : 0, 'ms' => $ms,
        ]);
    }
}
