<?php

declare(strict_types=1);

namespace App\Modules\Tutor;

use App\Core\Db;
use App\Modules\Lessons\Catalog;
use App\Modules\Lessons\LessonFile;
use PDO;
use Throwable;

final class PdoTutorRepository implements TutorRepository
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

    /** @param array<string,mixed> $params */
    private function exec(string $sql, array $params = []): int
    {
        $st = $this->db->pdo()->prepare($sql);
        $st->execute($params);
        return $st->rowCount();
    }

    private static function intOrNull(mixed $v): ?int
    {
        return $v === null ? null : (int) $v;
    }

    public function catalog(): Catalog
    {
        return $this->catalog ??= Catalog::fromDb($this->db);
    }

    public function chordScaleOptions(): array
    {
        $out = [];
        foreach ($this->rows(
            'SELECT c.code AS chord, s.code AS scale, o.preference, o.context FROM chord_scale_options o
             JOIN chord_types c ON c.id = o.chord_type_id JOIN scale_types s ON s.id = o.scale_type_id
             ORDER BY c.sort_order, o.preference, s.sort_order'
        ) as $r) {
            $out[(string) $r['chord']][] = ['scale' => (string) $r['scale'], 'preference' => (int) $r['preference'], 'context' => (string) $r['context']];
        }
        return $out;
    }

    public function scaleInfo(): array
    {
        $out = [];
        foreach ($this->rows('SELECT s.code, s.is_mode, s.mode_degree, p.code AS parent FROM scale_types s LEFT JOIN scale_types p ON p.id = s.parent_scale_id') as $r) {
            $out[(string) $r['code']] = ['is_mode' => (int) $r['is_mode'] === 1, 'parent' => $r['parent'] === null ? null : (string) $r['parent'], 'mode_degree' => self::intOrNull($r['mode_degree'])];
        }
        return $out;
    }

    public function tracks(): array
    {
        $out = [];
        foreach ($this->rows('SELECT t.id, t.code, t.name, p.code AS pillar FROM tracks t JOIN pillars p ON p.id = t.pillar_id ORDER BY p.priority, t.sort_order') as $r) {
            $out[(string) $r['code']] = ['id' => (int) $r['id'], 'code' => (string) $r['code'], 'name' => (string) $r['name'], 'pillar' => (string) $r['pillar']];
        }
        return $out;
    }

    public function pillars(): array
    {
        return array_map(static fn (array $r): array => ['code' => (string) $r['code'], 'name' => (string) $r['name'], 'priority' => (int) $r['priority']],
            $this->rows('SELECT code, name, priority FROM pillars ORDER BY priority, id'));
    }

    public function skills(int $userId): array
    {
        return array_map(static fn (array $r): array => [
            'code' => (string) $r['code'], 'name' => (string) $r['name'], 'kind' => (string) $r['kind'], 'pillar' => (string) $r['pillar'],
            'level' => (int) $r['level'], 'practice_count' => (int) $r['practice_count'],
            'last_practised_at' => $r['last_practised_at'], 'next_review_at' => $r['next_review_at'],
        ], $this->rows(
            'SELECT s.code, s.name, s.kind, p.code AS pillar, COALESCE(us.level, 0) AS level, COALESCE(us.practice_count, 0) AS practice_count,
                    us.last_practised_at, us.next_review_at
             FROM skills s JOIN pillars p ON p.id = s.pillar_id
             LEFT JOIN user_skills us ON us.skill_id = s.id AND us.user_id = :uid
             ORDER BY p.priority, s.sort_order, s.id',
            ['uid' => $userId]
        ));
    }

    public function lessons(int $userId): array
    {
        return array_map(static fn (array $r): array => [
            'slug' => (string) $r['slug'], 'title' => (string) $r['title'], 'summary' => $r['summary'], 'level' => (int) $r['level'],
            'pillar' => (string) $r['pillar'], 'track' => (string) $r['track'], 'status' => $r['status'], 'completed_at' => $r['completed_at'],
            'teaches' => (string) ($r['teaches'] ?? ''),
        ], $this->rows(
            "SELECT l.slug, l.title, l.summary, l.level, p.code AS pillar, t.name AS track, lp.status, lp.completed_at,
                    (SELECT GROUP_CONCAT(s.code ORDER BY s.code SEPARATOR ', ') FROM lesson_skills ls JOIN skills s ON s.id = ls.skill_id
                     WHERE ls.lesson_id = l.id AND ls.role = 'teaches') AS teaches
             FROM lessons l JOIN tracks t ON t.id = l.track_id JOIN pillars p ON p.id = t.pillar_id
             LEFT JOIN lesson_progress lp ON lp.lesson_id = l.id AND lp.user_id = :uid
             WHERE l.status = 'published'
             ORDER BY p.priority, t.sort_order, l.sort_order, l.id",
            ['uid' => $userId]
        ));
    }

    public function plan(int $userId): ?array
    {
        $r = $this->rows('SELECT days_mask, sessions_per_day, session_minutes FROM practice_plans WHERE user_id = :uid', ['uid' => $userId])[0] ?? null;
        return $r === null ? null : ['days_mask' => (int) $r['days_mask'], 'sessions_per_day' => (int) $r['sessions_per_day'], 'session_minutes' => (int) $r['session_minutes']];
    }

    public function weekMask(int $userId, string $weekStart): ?int
    {
        $r = $this->rows('SELECT days_mask FROM practice_weeks WHERE user_id = :uid AND week_start = :w', ['uid' => $userId, 'w' => $weekStart])[0] ?? null;
        return $r === null ? null : (int) $r['days_mask'];
    }

    public function sessionsBetween(int $userId, string $from, string $to): array
    {
        return array_map(static fn (array $r): array => [
            'session_date' => (string) $r['session_date'], 'slot' => self::intOrNull($r['slot']), 'status' => (string) $r['status'],
            'focus' => $r['focus'], 'key_root' => $r['key_root'], 'actual_minutes' => self::intOrNull($r['actual_minutes']),
        ], $this->rows(
            'SELECT ps.session_date, ps.slot, ps.status, p.code AS focus, ps.key_root, ps.actual_minutes
             FROM practice_sessions ps LEFT JOIN pillars p ON p.id = ps.focus_pillar_id
             WHERE ps.user_id = :uid AND ps.session_date BETWEEN :f AND :t ORDER BY ps.session_date, ps.slot, ps.id',
            ['uid' => $userId, 'f' => $from, 't' => $to]
        ));
    }

    public function recentPractice(int $userId, int $limit): array
    {
        $limit = max(1, min(20, $limit));
        $out = [];
        foreach ($this->rows(
            "SELECT ps.id, ps.session_date, p.code AS focus, ps.key_root, ps.actual_minutes, ps.reflection_md
             FROM practice_sessions ps LEFT JOIN pillars p ON p.id = ps.focus_pillar_id
             WHERE ps.user_id = :uid AND ps.status = 'done' ORDER BY ps.session_date DESC, ps.slot DESC, ps.id DESC LIMIT {$limit}",
            ['uid' => $userId]
        ) as $s) {
            $items = array_map(static fn (array $i): array => [
                'title' => (string) $i['title'], 'skill' => (string) $i['skill'], 'completed' => (int) $i['completed'],
                'result_value' => $i['result_value'] === null ? null : (string) $i['result_value'], 'measure' => (string) $i['measure'], 'notes' => $i['notes'],
            ], $this->rows(
                'SELECT COALESCE(e.title, c.title) AS title, s.name AS skill, pi.completed, pi.result_value, COALESCE(e.measure, \'checklist\') AS measure, pi.notes
                 FROM practice_items pi JOIN skills s ON s.id = pi.skill_id
                 LEFT JOIN exercises e ON e.id = pi.exercise_id LEFT JOIN challenges c ON c.id = pi.challenge_id
                 WHERE pi.session_id = :sid ORDER BY pi.position',
                ['sid' => (int) $s['id']]
            ));
            $out[] = [
                'id' => (int) $s['id'], 'session_date' => (string) $s['session_date'], 'focus' => $s['focus'], 'key_root' => $s['key_root'],
                'actual_minutes' => self::intOrNull($s['actual_minutes']), 'reflection_md' => $s['reflection_md'], 'items' => $items,
            ];
        }
        return $out;
    }

    public function itemHistory(int $userId, string $fromDate): array
    {
        return array_map(static fn (array $r): array => [
            'session_date' => (string) $r['session_date'], 'item_code' => (string) $r['item_code'], 'title' => (string) $r['title'],
            'skill_code' => (string) $r['skill_code'], 'skill_name' => (string) $r['skill_name'], 'pillar' => (string) $r['pillar'],
            'measure' => (string) $r['measure'], 'target_value' => $r['target_value'] === null ? null : (float) $r['target_value'],
            'result_value' => $r['result_value'] === null ? null : (float) $r['result_value'], 'completed' => (int) $r['completed'] === 1,
        ], $this->rows(
            "SELECT ps.session_date, COALESCE(e.code, c.code) AS item_code, COALESCE(e.title, c.title) AS title,
                    s.code AS skill_code, s.name AS skill_name, p.code AS pillar, COALESCE(e.measure, 'checklist') AS measure,
                    e.target_value, pi.result_value, pi.completed
             FROM practice_items pi
             JOIN practice_sessions ps ON ps.id = pi.session_id
             JOIN skills s ON s.id = pi.skill_id JOIN pillars p ON p.id = s.pillar_id
             LEFT JOIN exercises e ON e.id = pi.exercise_id LEFT JOIN challenges c ON c.id = pi.challenge_id
             WHERE ps.user_id = :uid AND ps.status = 'done' AND ps.session_date >= :f
             ORDER BY ps.session_date, ps.slot, ps.id, pi.position",
            ['uid' => $userId, 'f' => $fromDate]
        ));
    }

    public function earStats(int $userId, string $fromUtc): array
    {
        return array_map(static fn (array $r): array => [
            'exercise_type' => (string) $r['exercise_type'], 'item_key' => (string) $r['item_key'],
            'answers' => (int) $r['answers'], 'correct' => (int) $r['correct'],
        ], $this->rows(
            'SELECT exercise_type, item_key, COUNT(*) AS answers, SUM(correct) AS correct
             FROM ear_answers WHERE user_id = :uid AND answered_at >= :f
             GROUP BY exercise_type, item_key ORDER BY exercise_type, item_key',
            ['uid' => $userId, 'f' => $fromUtc]
        ));
    }

    public function firstSessionDate(int $userId): ?string
    {
        $r = $this->rows('SELECT MIN(session_date) AS d FROM practice_sessions WHERE user_id = :uid', ['uid' => $userId])[0]['d'] ?? null;
        return $r === null ? null : (string) $r;
    }

    public function lessonBySlug(string $slug): ?array
    {
        $r = $this->rows("SELECT id, slug, title, summary FROM lessons WHERE slug = :s AND status = 'published'", ['s' => $slug])[0] ?? null;
        return $r === null ? null : ['id' => (int) $r['id'], 'slug' => (string) $r['slug'], 'title' => (string) $r['title'], 'summary' => $r['summary']];
    }

    public function lessonById(int $id): ?array
    {
        $r = $this->rows("SELECT id, slug, title, summary FROM lessons WHERE id = :id AND status = 'published'", ['id' => $id])[0] ?? null;
        return $r === null ? null : ['id' => (int) $r['id'], 'slug' => (string) $r['slug'], 'title' => (string) $r['title'], 'summary' => $r['summary']];
    }

    public function practiceSession(int $userId, int $sessionId): ?array
    {
        $r = $this->rows(
            'SELECT ps.id, ps.session_date, p.code AS focus, p.name AS focus_name, ps.key_root, ps.status
             FROM practice_sessions ps LEFT JOIN pillars p ON p.id = ps.focus_pillar_id WHERE ps.id = :id AND ps.user_id = :uid',
            ['id' => $sessionId, 'uid' => $userId]
        )[0] ?? null;
        return $r === null ? null : [
            'id' => (int) $r['id'], 'session_date' => (string) $r['session_date'], 'focus' => $r['focus'], 'focus_name' => $r['focus_name'],
            'key_root' => $r['key_root'], 'status' => (string) $r['status'],
        ];
    }

    public function sessionItems(int $sessionId): array
    {
        return array_map(static fn (array $r): array => [
            'position' => (int) $r['position'], 'block' => (string) (json_decode((string) $r['params'], true)['block'] ?? ''),
            'title' => (string) $r['title'], 'skill' => (string) $r['skill'], 'skill_code' => (string) $r['skill_code'], 'reason' => (string) $r['reason'],
            'planned_minutes' => (int) $r['planned_minutes'], 'completed' => (int) $r['completed'] === 1,
            'result_value' => $r['result_value'] === null ? null : (float) $r['result_value'], 'measure' => (string) $r['measure'],
            'target_value' => $r['target_value'] === null ? null : (float) $r['target_value'],
        ], $this->rows(
            "SELECT pi.position, pi.reason, pi.planned_minutes, pi.completed, pi.result_value, COALESCE(e.title, c.title) AS title,
                    COALESCE(e.measure, 'checklist') AS measure, e.target_value, e.params, s.name AS skill, s.code AS skill_code
             FROM practice_items pi JOIN skills s ON s.id = pi.skill_id
             LEFT JOIN exercises e ON e.id = pi.exercise_id LEFT JOIN challenges c ON c.id = pi.challenge_id
             WHERE pi.session_id = :sid ORDER BY pi.position",
            ['sid' => $sessionId]
        ));
    }

    public function latestConversation(int $userId, string $contextType, int $contextId): ?int
    {
        $r = $this->rows(
            'SELECT id FROM tutor_conversations WHERE user_id = :uid AND context_type = :t AND context_id = :cid ORDER BY updated_at DESC, id DESC LIMIT 1',
            ['uid' => $userId, 't' => $contextType, 'cid' => $contextId]
        )[0] ?? null;
        return $r === null ? null : (int) $r['id'];
    }

    public function conversations(int $userId, int $limit): array
    {
        $limit = max(1, min(200, $limit));
        return array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'title' => (string) $r['title'], 'updated_at' => (string) $r['updated_at']],
            $this->rows("SELECT id, title, updated_at FROM tutor_conversations WHERE user_id = :uid ORDER BY updated_at DESC, id DESC LIMIT {$limit}", ['uid' => $userId]));
    }

    public function conversation(int $userId, int $id): ?array
    {
        $r = $this->rows('SELECT id, title, context_type, context_id, created_at FROM tutor_conversations WHERE id = :id AND user_id = :uid', ['id' => $id, 'uid' => $userId])[0] ?? null;
        return $r === null ? null : [
            'id' => (int) $r['id'], 'title' => (string) $r['title'], 'context_type' => (string) $r['context_type'],
            'context_id' => self::intOrNull($r['context_id']), 'created_at' => (string) $r['created_at'],
        ];
    }

    public function createConversation(int $userId, string $title, string $contextType, ?int $contextId): int
    {
        $this->exec('INSERT INTO tutor_conversations (user_id, title, context_type, context_id) VALUES (:uid, :t, :ct, :cid)',
            ['uid' => $userId, 't' => $title, 'ct' => $contextType, 'cid' => $contextId]);
        return (int) $this->db->pdo()->lastInsertId();
    }

    public function renameConversation(int $conversationId, string $title): void
    {
        $this->exec('UPDATE tutor_conversations SET title = :t WHERE id = :id', ['t' => $title, 'id' => $conversationId]);
    }

    public function deleteConversation(int $userId, int $id): bool
    {
        return $this->exec('DELETE FROM tutor_conversations WHERE id = :id AND user_id = :uid', ['id' => $id, 'uid' => $userId]) > 0;
    }

    public function messages(int $conversationId): array
    {
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'], 'role' => (string) $r['role'],
            'content' => json_decode((string) $r['content'], true, 64, JSON_THROW_ON_ERROR),
            'model' => $r['model'], 'stop_reason' => $r['stop_reason'], 'created_at' => (string) $r['created_at'],
        ], $this->rows('SELECT id, role, content, model, stop_reason, created_at FROM tutor_messages WHERE conversation_id = :c ORDER BY id', ['c' => $conversationId]));
    }

    public function addMessage(int $conversationId, string $role, array $content, ?string $model = null, ?string $stopReason = null, ?int $inputTokens = null, ?int $outputTokens = null): void
    {
        $this->exec(
            'INSERT INTO tutor_messages (conversation_id, role, content, model, stop_reason, input_tokens, output_tokens) VALUES (:c, :r, :content, :m, :s, :i, :o)',
            ['c' => $conversationId, 'r' => $role, 'content' => json_encode($content, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'm' => $model, 's' => $stopReason, 'i' => $inputTokens, 'o' => $outputTokens]
        );
        // updated_at moves on any update; set it explicitly so a new message reorders the list.
        $this->exec('UPDATE tutor_conversations SET updated_at = CURRENT_TIMESTAMP WHERE id = :id', ['id' => $conversationId]);
    }

    public function addUsage(int $userId, string $dateUtc, int $input, int $output, int $cacheRead, int $cacheWrite, int $costMicroUsd): void
    {
        $this->exec(
            'INSERT INTO tutor_usage (user_id, usage_date, requests, input_tokens, output_tokens, cache_read_tokens, cache_write_tokens, cost_microusd)
             VALUES (:uid, :d, 1, :i, :o, :cr, :cw, :cost)
             ON DUPLICATE KEY UPDATE requests = requests + 1, input_tokens = input_tokens + VALUES(input_tokens),
               output_tokens = output_tokens + VALUES(output_tokens), cache_read_tokens = cache_read_tokens + VALUES(cache_read_tokens),
               cache_write_tokens = cache_write_tokens + VALUES(cache_write_tokens), cost_microusd = cost_microusd + VALUES(cost_microusd)',
            ['uid' => $userId, 'd' => $dateUtc, 'i' => $input, 'o' => $output, 'cr' => $cacheRead, 'cw' => $cacheWrite, 'cost' => $costMicroUsd]
        );
    }

    public function costBetween(string $fromUtc, string $toUtc): int
    {
        return (int) ($this->rows('SELECT COALESCE(SUM(cost_microusd), 0) AS c FROM tutor_usage WHERE usage_date >= :f AND usage_date < :t', ['f' => $fromUtc, 't' => $toUtc])[0]['c'] ?? 0);
    }

    public function tokensOn(int $userId, string $dateUtc): int
    {
        return (int) ($this->rows(
            'SELECT COALESCE(SUM(input_tokens + output_tokens + cache_read_tokens + cache_write_tokens), 0) AS n FROM tutor_usage WHERE user_id = :uid AND usage_date = :d',
            ['uid' => $userId, 'd' => $dateUtc]
        )[0]['n'] ?? 0);
    }

    public function saveDraft(int $userId, ?int $conversationId, int $trackId, array $meta, array $sections, string $source, array $draftReasons): int
    {
        $pdo = $this->db->pdo();
        $pdo->beginTransaction();
        try {
            $slug = 'ai-' . substr((string) $meta['slug'], 0, 100) . '-' . bin2hex(random_bytes(3));
            $this->exec(
                "INSERT INTO lessons (track_id, slug, title, summary, level, estimated_minutes, sort_order, status, source, user_id)
                 VALUES (:t, :slug, :title, :summary, :level, :minutes, :ord, 'draft', 'ai', :uid)",
                ['t' => $trackId, 'slug' => $slug, 'title' => (string) $meta['title'], 'summary' => $meta['summary'],
                    'level' => (int) $meta['level'], 'minutes' => (int) $meta['minutes'], 'ord' => (int) $meta['order'], 'uid' => $userId]
            );
            $lessonId = (int) $pdo->lastInsertId();
            $positions = array_flip(array_keys(LessonFile::SECTIONS));
            $st = $pdo->prepare('INSERT INTO lesson_sections (lesson_id, kind, position, body_md) VALUES (:l, :k, :p, :b)');
            foreach ($sections as $kind => $body) {
                $st->execute(['l' => $lessonId, 'k' => $kind, 'p' => $positions[$kind] + 1, 'b' => $body]);
            }
            $this->exec(
                'INSERT INTO tutor_drafts (user_id, lesson_id, conversation_id, file_slug, source_md, draft_reasons) VALUES (:uid, :l, :c, :fs, :src, :dr)',
                ['uid' => $userId, 'l' => $lessonId, 'c' => $conversationId, 'fs' => (string) $meta['slug'], 'src' => $source,
                    'dr' => $draftReasons === [] ? null : implode("\n", $draftReasons)]
            );
            $id = (int) $pdo->lastInsertId();
            $pdo->commit();
            return $id;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public function drafts(int $userId): array
    {
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'], 'title' => (string) $r['title'], 'file_slug' => (string) $r['file_slug'], 'track' => (string) $r['track'], 'created_at' => (string) $r['created_at'],
        ], $this->rows(
            'SELECT d.id, l.title, d.file_slug, t.name AS track, d.created_at FROM tutor_drafts d
             JOIN lessons l ON l.id = d.lesson_id JOIN tracks t ON t.id = l.track_id
             WHERE d.user_id = :uid ORDER BY d.created_at DESC, d.id DESC',
            ['uid' => $userId]
        ));
    }

    public function draft(int $userId, int $id): ?array
    {
        $r = $this->rows(
            'SELECT d.id, d.lesson_id, l.title, l.summary, l.level, d.file_slug, t.code AS track, t.name AS track_name, d.source_md, d.draft_reasons,
                    d.conversation_id, d.created_at
             FROM tutor_drafts d JOIN lessons l ON l.id = d.lesson_id JOIN tracks t ON t.id = l.track_id
             WHERE d.id = :id AND d.user_id = :uid',
            ['id' => $id, 'uid' => $userId]
        )[0] ?? null;
        if ($r === null) {
            return null;
        }
        $sections = [];
        foreach ($this->rows('SELECT kind, body_md FROM lesson_sections WHERE lesson_id = :l ORDER BY position', ['l' => (int) $r['lesson_id']]) as $s) {
            $sections[(string) $s['kind']] = (string) $s['body_md'];
        }
        return [
            'id' => (int) $r['id'], 'lesson_id' => (int) $r['lesson_id'], 'title' => (string) $r['title'], 'summary' => $r['summary'], 'level' => (int) $r['level'],
            'file_slug' => (string) $r['file_slug'], 'track' => (string) $r['track'], 'track_name' => (string) $r['track_name'],
            'source_md' => (string) $r['source_md'], 'draft_reasons' => $r['draft_reasons'], 'conversation_id' => self::intOrNull($r['conversation_id']),
            'created_at' => (string) $r['created_at'], 'sections' => $sections,
        ];
    }

    public function deleteDraft(int $userId, int $id): bool
    {
        $d = $this->rows('SELECT lesson_id FROM tutor_drafts WHERE id = :id AND user_id = :uid', ['id' => $id, 'uid' => $userId])[0] ?? null;
        if ($d === null) {
            return false;
        }
        // The draft row goes with its lesson (ON DELETE CASCADE). Only AI drafts are ever deleted here.
        return $this->exec("DELETE FROM lessons WHERE id = :l AND source = 'ai' AND status = 'draft'", ['l' => (int) $d['lesson_id']]) > 0;
    }
}
