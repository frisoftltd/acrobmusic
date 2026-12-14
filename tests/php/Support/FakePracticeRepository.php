<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Practice\PracticeRepository;
use App\Modules\Progress\MasteryRules;

/** In-memory practice data built on the seed, for the route tests. */
final class FakePracticeRepository implements PracticeRepository
{
    /** @var array<int,array<string,mixed>> */
    public array $plans = [];
    /** @var array<int,array<string,int>> user id => week start => mask */
    public array $weeks = [];
    /** @var array<int,array<string,mixed>> id => session row */
    public array $sessions = [];
    /** @var array<int,array<string,mixed>> id => item row */
    public array $items = [];
    /** @var array<int,array<string,mixed>> */
    public array $ear = [];
    /** @var array<int,int> skill id => level */
    public array $levels = [];
    private int $nextSession = 1;
    private int $nextItem = 1;
    /** @var array<int,array<string,mixed>> */
    private array $skillRows;

    public function __construct()
    {
        $this->skillRows = SeedCandidates::all();
    }

    private const PILLARS = [
        ['id' => 2, 'code' => 'soloing', 'name' => 'Melodic soloing and improvisation', 'priority' => 1],
        ['id' => 1, 'code' => 'harmony', 'name' => 'Advanced chords and harmony', 'priority' => 2],
        ['id' => 3, 'code' => 'scales_modes', 'name' => 'Scales, modes and arpeggios', 'priority' => 3],
        ['id' => 4, 'code' => 'fretboard', 'name' => 'Fretboard mastery', 'priority' => 4],
        ['id' => 6, 'code' => 'ear', 'name' => 'Ear training and expression', 'priority' => 5],
        ['id' => 5, 'code' => 'styles', 'name' => 'Musical styles', 'priority' => 6],
    ];

    public function plan(int $userId): ?array
    {
        return $this->plans[$userId] ?? null;
    }

    public function savePlan(int $userId, int $daysMask): void
    {
        $this->plans[$userId] = ['days_mask' => $daysMask, 'sessions_per_day' => 3, 'session_minutes' => 30, 'created_at' => '2026-12-01 08:00:00'];
    }

    /** @var array<string,array<string,string>> slug => kind => Markdown */
    public array $lessonSections = [];

    public function catalog(): \App\Modules\Lessons\Catalog
    {
        return SeedCatalog::get();
    }

    public function lessonSection(string $slug, string $kind): ?string
    {
        return $this->lessonSections[$slug][$kind] ?? null;
    }

    public function weekMasks(int $userId, string $from, string $to): array
    {
        return array_filter($this->weeks[$userId] ?? [], static fn (string $w): bool => $w >= $from && $w <= $to, ARRAY_FILTER_USE_KEY);
    }

    public function saveWeek(int $userId, string $weekStart, ?int $daysMask): void
    {
        if ($daysMask === null) {
            unset($this->weeks[$userId][$weekStart]);
        } else {
            $this->weeks[$userId][$weekStart] = $daysMask;
        }
    }

    public function dropUnstarted(int $userId, array $dates): void
    {
        foreach ($this->sessions as $id => $s) {
            if ($s['user_id'] === $userId && in_array($s['session_date'], $dates, true) && $s['status'] === 'planned' && $s['started_at'] === null) {
                unset($this->sessions[$id]);
                $this->items = array_filter($this->items, static fn (array $i): bool => $i['session_id'] !== $id);
            }
        }
    }

    public function pillars(): array
    {
        return self::PILLARS;
    }

    public function skills(int $userId): array
    {
        return array_map(fn (array $s): array => [
            'id' => $s['id'], 'code' => $s['code'], 'name' => $s['name'], 'kind' => $s['kind'], 'pillar' => $s['pillar'],
            'sort_order' => $s['sort_order'], 'level' => $this->levels[$s['id']] ?? 0, 'next_review_at' => null,
            'chord_code' => $s['chord']['code'] ?? null, 'chord_symbol' => $s['chord']['symbol'] ?? null, 'chord_formula' => $s['chord']['formula'] ?? null,
            'scale_code' => $s['scale']['code'] ?? null, 'scale_name' => $s['scale']['name'] ?? null, 'scale_formula' => $s['scale']['formula'] ?? null,
            'prog_code' => $s['progression']['code'] ?? null,
        ], $this->skillRows);
    }

    public function lessonLinks(int $userId): array
    {
        return [];
    }

    public function progressions(): array
    {
        return SeedCandidates::progressions();
    }

    public function chordTypes(): array
    {
        $out = [];
        foreach (SeedReader::chordTypes() as $c) {
            $out[$c['code']] = ['code' => $c['code'], 'symbol' => $c['symbol'], 'formula' => $c['formula']];
        }
        return $out;
    }

    public function scaleChords(): array
    {
        return [];
    }

    public function practiceBySkill(int $userId): array
    {
        $out = [];
        foreach ($this->items as $it) {
            $s = $this->sessions[$it['session_id']];
            if ($s['status'] !== 'done' || $it['completed'] !== 1) {
                continue;
            }
            $o = $out[$it['skill_id']] ?? ['items' => 0, 'dates' => [], 'last' => ''];
            $o['items']++;
            $o['dates'][$s['session_date']] = true;
            $o['last'] = max($o['last'], $s['session_date']);
            $out[$it['skill_id']] = $o;
        }
        return array_map(static fn (array $o): array => ['items' => $o['items'], 'days' => count($o['dates']), 'last' => $o['last']], $out);
    }

    public function focusCounts(int $userId): array
    {
        $out = [];
        foreach ($this->sessions as $s) {
            $out[$s['focus']] = ($out[$s['focus']] ?? 0) + 1;
        }
        return $out;
    }

    public function plannedDaysBefore(int $userId, string $date): int
    {
        return count(array_unique(array_column(array_filter($this->sessions, static fn (array $s): bool => $s['session_date'] < $date), 'session_date')));
    }

    public function sessionsOn(int $userId, string $date): array
    {
        return array_values(array_filter($this->sessions, static fn (array $s): bool => $s['session_date'] === $date && $s['user_id'] === $userId));
    }

    public function sessionsBetween(int $userId, string $from, string $to): array
    {
        return array_values(array_filter($this->sessions, static fn (array $s): bool => $s['session_date'] >= $from && $s['session_date'] <= $to && $s['user_id'] === $userId));
    }

    public function createDay(int $userId, string $date, string $key, int $minutes, array $sessions): void
    {
        $names = array_column(self::PILLARS, 'name', 'id');
        $codes = array_column(self::PILLARS, 'code', 'id');
        foreach ($sessions as $slot => $s) {
            $id = $this->nextSession++;
            $this->sessions[$id] = [
                'id' => $id, 'user_id' => $userId, 'session_date' => $date, 'slot' => $slot, 'status' => 'planned', 'key_root' => $key,
                'planned_minutes' => $minutes, 'actual_minutes' => null, 'reflection_md' => null, 'started_at' => null, 'ended_at' => null,
                'focus' => $codes[$s['focus_id']], 'focus_name' => $names[$s['focus_id']],
            ];
            foreach ($s['items'] as $it) {
                $iid = $this->nextItem++;
                $this->items[$iid] = [
                    'id' => $iid, 'session_id' => $id, 'position' => $it['position'], 'category' => $it['category'], 'reason' => $it['reason'],
                    'planned_minutes' => $it['minutes'], 'actual_minutes' => null, 'completed' => 0, 'result_value' => null, 'notes' => null,
                    'exercise_code' => $it['code'], 'title' => $it['title'], 'measure' => $it['measure'], 'target_value' => $it['target'],
                    'params' => json_encode(['block' => $it['block'], 'steps' => $it['steps'], 'links' => $it['links'], 'backing' => $it['backing'], 'quiz' => $it['quiz'], 'lesson_slug' => $it['lesson_slug']]),
                    'skill_id' => $it['skill_id'], 'skill_code' => $it['skill_code'], 'skill_name' => $it['skill_name'], 'last_result' => null,
                    'skill_kind' => $this->kindOf($it['skill_code']), 'chord_code' => $this->refOf($it['skill_code'], ['chord-', 'arp-']),
                    'scale_code' => $this->refOf($it['skill_code'], ['scale-']),
                ];
            }
        }
    }

    private function kindOf(string $code): string
    {
        foreach ($this->skillRows as $r) {
            if ($r['code'] === $code) {
                return (string) $r['kind'];
            }
        }
        return 'improvisation';
    }

    /** @param string[] $prefixes */
    private function refOf(string $code, array $prefixes): ?string
    {
        foreach ($prefixes as $p) {
            if (str_starts_with($code, $p)) {
                return substr($code, strlen($p));
            }
        }
        return null;
    }

    public function session(int $userId, int $sessionId): ?array
    {
        $s = $this->sessions[$sessionId] ?? null;
        return $s !== null && $s['user_id'] === $userId ? $s : null;
    }

    public function items(int $sessionId): array
    {
        return array_values(array_filter($this->items, static fn (array $i): bool => $i['session_id'] === $sessionId));
    }

    public function startSession(int $userId, int $sessionId): void
    {
        if ($this->sessions[$sessionId]['status'] === 'planned') {
            $this->sessions[$sessionId]['status'] = 'active';
        }
    }

    public function finishSession(int $userId, int $sessionId, array $results, ?string $reflection, string $endedUtc): array
    {
        $total = 0;
        foreach ($results as $id => $r) {
            $this->items[$id]['completed'] = $r['completed'] ? 1 : 0;
            $this->items[$id]['actual_minutes'] = $r['minutes'];
            $this->items[$id]['result_value'] = $r['result'];
            $this->items[$id]['notes'] = $r['notes'];
            $total += $r['minutes'];
        }
        $this->sessions[$sessionId]['status'] = 'done';
        $this->sessions[$sessionId]['actual_minutes'] = $total;
        $this->sessions[$sessionId]['reflection_md'] = $reflection;
        $by = $this->practiceBySkill($userId);
        $out = [];
        foreach ($this->items($sessionId) as $it) {
            if ($it['completed'] !== 1 || isset($out[$it['skill_id']])) {
                continue;
            }
            $before = $this->levels[$it['skill_id']] ?? 0;
            $p = $by[$it['skill_id']];
            $after = MasteryRules::afterPractice($before, $p['items'], $p['days']);
            $this->levels[$it['skill_id']] = $after;
            $out[$it['skill_id']] = ['skill_id' => $it['skill_id'], 'name' => $it['skill_name'], 'before' => $before, 'after' => $after, 'items' => $p['items'], 'days' => $p['days']];
        }
        return array_values($out);
    }

    public function doneDates(int $userId, string $since): array
    {
        return array_values(array_unique(array_column(array_filter($this->sessions, static fn (array $s): bool => $s['status'] === 'done'), 'session_date')));
    }

    public function minutesByPillar(int $userId, string $since): array
    {
        return [];
    }

    public function recentSessions(int $userId, int $limit): array
    {
        $out = [];
        foreach (array_reverse($this->sessions) as $s) {
            if ($s['status'] === 'done') {
                $s['items'] = array_map(static fn (array $i): array => [
                    'title' => $i['title'], 'completed' => $i['completed'], 'actual_minutes' => $i['actual_minutes'],
                    'result_value' => $i['result_value'], 'measure' => $i['measure'],
                ], $this->items($s['id']));
                $out[] = $s;
            }
        }
        return array_slice($out, 0, $limit);
    }

    public function markKnown(int $userId, int $skillId): int
    {
        return $this->levels[$skillId] = max($this->levels[$skillId] ?? 0, 2);
    }

    public function saveEarAnswer(int $userId, string $type, string $itemKey, array $prompt, string $answer, bool $correct, ?int $ms): void
    {
        $this->ear[] = compact('type', 'itemKey', 'answer', 'correct');
    }
}
