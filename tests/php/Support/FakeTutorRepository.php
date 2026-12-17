<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Lessons\Catalog;
use App\Modules\Tutor\TutorRepository;

/** In-memory tutor data on the seeded reference data. */
final class FakeTutorRepository implements TutorRepository
{
    /** @var array<int,array<string,mixed>> */
    public array $conversations = [];
    /** @var array<int,array<int,array<string,mixed>>> conversation id => messages */
    public array $messages = [];
    /** @var array<int,array<string,mixed>> */
    public array $usage = [];
    /** @var array<int,array<string,mixed>> */
    public array $drafts = [];
    /** @var array<int,array<string,mixed>> */
    public array $skills = [];
    /** @var array<int,array<string,mixed>> */
    public array $lessons = [];
    /** @var array{days_mask:int,sessions_per_day:int,session_minutes:int}|null */
    public ?array $plan = null;
    /** @var array<int,array<string,mixed>> */
    public array $sessions = [];
    /** @var array<int,array<string,mixed>> */
    public array $recent = [];
    /** @var array<int,array<string,mixed>> */
    public array $items = [];
    /** @var array<int,array<string,mixed>> */
    public array $ear = [];
    private int $nextId = 1;

    public function catalog(): Catalog
    {
        return SeedCatalog::get();
    }

    public function chordScaleOptions(): array
    {
        return SeedReader::chordScaleOptions();
    }

    public function scaleInfo(): array
    {
        return [];
    }

    public function tracks(): array
    {
        return [
            'soloing-foundations' => ['id' => 1, 'code' => 'soloing-foundations', 'name' => 'Melodic soloing: foundations', 'pillar' => 'soloing'],
            'harmony-sevenths' => ['id' => 4, 'code' => 'harmony-sevenths', 'name' => 'Seventh chords and the ii-V-I', 'pillar' => 'harmony'],
        ];
    }

    public function pillars(): array
    {
        return [
            ['code' => 'soloing', 'name' => 'Melodic soloing and improvisation', 'priority' => 1],
            ['code' => 'harmony', 'name' => 'Advanced chords and harmony', 'priority' => 2],
        ];
    }

    public function skills(int $userId): array
    {
        return $this->skills;
    }

    public function lessons(int $userId): array
    {
        return $this->lessons;
    }

    public function plan(int $userId): ?array
    {
        return $this->plan;
    }

    public function weekMask(int $userId, string $weekStart): ?int
    {
        return null;
    }

    public function sessionsBetween(int $userId, string $from, string $to): array
    {
        return array_values(array_filter($this->sessions, static fn (array $s): bool => $s['session_date'] >= $from && $s['session_date'] <= $to));
    }

    public function recentPractice(int $userId, int $limit): array
    {
        return array_slice($this->recent, 0, $limit);
    }

    public function itemHistory(int $userId, string $fromDate): array
    {
        return array_values(array_filter($this->items, static fn (array $i): bool => $i['session_date'] >= $fromDate));
    }

    public function earStats(int $userId, string $fromUtc): array
    {
        return $this->ear;
    }

    public function firstSessionDate(int $userId): ?string
    {
        $dates = array_column($this->sessions, 'session_date');
        return $dates === [] ? null : min($dates);
    }

    public function lessonBySlug(string $slug): ?array
    {
        foreach ($this->lessons as $i => $l) {
            if ($l['slug'] === $slug) {
                return ['id' => $i + 1, 'slug' => $l['slug'], 'title' => $l['title'], 'summary' => $l['summary']];
            }
        }
        return null;
    }

    public function lessonById(int $id): ?array
    {
        $l = $this->lessons[$id - 1] ?? null;
        return $l === null ? null : ['id' => $id, 'slug' => $l['slug'], 'title' => $l['title'], 'summary' => $l['summary']];
    }

    /** @var array<int,array<string,mixed>> session id => practiceSession() row plus user_id */
    public array $practiceSessions = [];
    /** @var array<int,array<int,array<string,mixed>>> session id => sessionItems() rows */
    public array $sessionItems = [];

    public function practiceSession(int $userId, int $sessionId): ?array
    {
        $s = $this->practiceSessions[$sessionId] ?? null;
        if ($s === null || $s['user_id'] !== $userId) {
            return null;
        }
        unset($s['user_id']);
        return ['id' => $sessionId] + $s;
    }

    public function sessionItems(int $sessionId): array
    {
        return $this->sessionItems[$sessionId] ?? [];
    }

    public function latestConversation(int $userId, string $contextType, int $contextId): ?int
    {
        foreach (array_reverse($this->conversations, true) as $id => $c) {
            if ($c['user_id'] === $userId && $c['context_type'] === $contextType && $c['context_id'] === $contextId) {
                return $id;
            }
        }
        return null;
    }

    public function conversations(int $userId, int $limit): array
    {
        $out = [];
        foreach (array_reverse($this->conversations, true) as $id => $c) {
            if ($c['user_id'] === $userId) {
                $out[] = ['id' => $id, 'title' => $c['title'], 'updated_at' => '2026-12-13 10:00:00'];
            }
        }
        return $out;
    }

    public function conversation(int $userId, int $id): ?array
    {
        $c = $this->conversations[$id] ?? null;
        return $c === null || $c['user_id'] !== $userId ? null : [
            'id' => $id, 'title' => $c['title'], 'context_type' => $c['context_type'], 'context_id' => $c['context_id'], 'created_at' => '2026-12-13 10:00:00',
        ];
    }

    public function createConversation(int $userId, string $title, string $contextType, ?int $contextId): int
    {
        $id = $this->nextId++;
        $this->conversations[$id] = ['user_id' => $userId, 'title' => $title, 'context_type' => $contextType, 'context_id' => $contextId];
        $this->messages[$id] = [];
        return $id;
    }

    public function renameConversation(int $conversationId, string $title): void
    {
        $this->conversations[$conversationId]['title'] = $title;
    }

    public function deleteConversation(int $userId, int $id): bool
    {
        if (($this->conversations[$id]['user_id'] ?? null) !== $userId) {
            return false;
        }
        unset($this->conversations[$id], $this->messages[$id]);
        return true;
    }

    public function messages(int $conversationId): array
    {
        // Through JSON, like the database, so tests see exactly what would be stored.
        return array_map(static fn (array $m): array => ['content' => json_decode(json_encode($m['content'], JSON_THROW_ON_ERROR), true)] + $m, $this->messages[$conversationId] ?? []);
    }

    public function addMessage(int $conversationId, string $role, array $content, ?string $model = null, ?string $stopReason = null, ?int $inputTokens = null, ?int $outputTokens = null): void
    {
        $this->messages[$conversationId][] = [
            'id' => count($this->messages[$conversationId] ?? []) + 1, 'role' => $role, 'content' => $content, 'model' => $model,
            'stop_reason' => $stopReason, 'created_at' => '2026-12-13 10:00:00',
        ];
    }

    public function addUsage(int $userId, string $dateUtc, int $input, int $output, int $cacheRead, int $cacheWrite, int $costMicroUsd): void
    {
        $this->usage[] = ['user_id' => $userId, 'date' => $dateUtc, 'tokens' => $input + $output + $cacheRead + $cacheWrite, 'cost' => $costMicroUsd];
    }

    public function costBetween(string $fromUtc, string $toUtc): int
    {
        return array_sum(array_map(static fn (array $u): int => $u['date'] >= $fromUtc && $u['date'] < $toUtc ? $u['cost'] : 0, $this->usage));
    }

    public function tokensOn(int $userId, string $dateUtc): int
    {
        return array_sum(array_map(static fn (array $u): int => $u['user_id'] === $userId && $u['date'] === $dateUtc ? $u['tokens'] : 0, $this->usage));
    }

    public function saveDraft(int $userId, ?int $conversationId, int $trackId, array $meta, array $sections, string $source, array $draftReasons): int
    {
        $id = count($this->drafts) + 1;
        $this->drafts[$id] = compact('userId', 'conversationId', 'trackId', 'meta', 'sections', 'source', 'draftReasons');
        return $id;
    }

    public function drafts(int $userId): array
    {
        $out = [];
        foreach ($this->drafts as $id => $d) {
            if ($d['userId'] === $userId) {
                $out[] = ['id' => $id, 'title' => (string) $d['meta']['title'], 'file_slug' => (string) $d['meta']['slug'], 'track' => 'Track', 'created_at' => '2026-12-13 10:00:00'];
            }
        }
        return $out;
    }

    public function draft(int $userId, int $id): ?array
    {
        $d = $this->drafts[$id] ?? null;
        if ($d === null || $d['userId'] !== $userId) {
            return null;
        }
        return [
            'id' => $id, 'lesson_id' => 100 + $id, 'title' => (string) $d['meta']['title'], 'summary' => $d['meta']['summary'], 'level' => (int) $d['meta']['level'],
            'file_slug' => (string) $d['meta']['slug'], 'track' => (string) $d['meta']['track'], 'track_name' => 'Track', 'source_md' => $d['source'],
            'draft_reasons' => $d['draftReasons'] === [] ? null : implode("\n", $d['draftReasons']), 'conversation_id' => $d['conversationId'],
            'created_at' => '2026-12-13 10:00:00', 'sections' => $d['sections'],
        ];
    }

    public function deleteDraft(int $userId, int $id): bool
    {
        if (($this->drafts[$id]['userId'] ?? null) !== $userId) {
            return false;
        }
        unset($this->drafts[$id]);
        return true;
    }
}
