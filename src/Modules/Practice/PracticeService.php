<?php

declare(strict_types=1);

namespace App\Modules\Practice;

use App\Modules\Dashboard\DashboardService;
use App\Modules\Progress\MasteryLevel;
use App\Modules\Progress\MasteryRules;
use App\Theory\Formula;
use App\Theory\Interval;
use App\Theory\Pitch;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Page models for the practice planner and the rules for logging. No SQL, no HTML.
 */
final class PracticeService
{
    /** Short pillar names for the week view. */
    public const SHORT = [
        'soloing' => 'Soloing', 'harmony' => 'Harmony', 'scales_modes' => 'Scales and modes',
        'fretboard' => 'Fretboard', 'ear' => 'Ear training', 'styles' => 'Styles',
    ];

    public function __construct(private readonly PracticeRepository $repo)
    {
    }

    /** @param array<string,mixed> $user */
    public static function today(array $user, DateTimeImmutable $nowUtc): string
    {
        return $nowUtc->setTimezone(DashboardService::timezone((string) ($user['timezone'] ?? '')))->format('Y-m-d');
    }

    /** @return string[] pillar codes, highest priority first */
    private function pillarCodes(): array
    {
        return array_column($this->repo->pillars(), 'code');
    }

    /** @return array<string,array{id:int,code:string,name:string,priority:int}> */
    private function pillarsByCode(): array
    {
        $out = [];
        foreach ($this->repo->pillars() as $p) {
            $out[$p['code']] = $p;
        }
        return $out;
    }

    // ---------- the plan ----------

    /**
     * Saves the usual practice days. Unstarted sessions left on days that are no longer practice days
     * this week (from today on) are removed; the days left share out the week again.
     *
     * @param mixed $days posted day indexes
     * @return string|null error message, null when saved
     */
    public function savePlan(int $userId, mixed $days, ?string $today = null): ?string
    {
        $mask = WeekPlan::mask(self::dayIndexes($days));
        if (!WeekPlan::validMask($mask)) {
            return 'Choose between 3 and 5 practice days.';
        }
        $old = $this->repo->plan($userId);
        $this->repo->savePlan($userId, $mask);
        if ($old !== null && $today !== null) {
            $weekStart = WeekPlan::weekStart($today);
            if (!isset($this->repo->weekMasks($userId, $weekStart, $weekStart)[$weekStart])) {
                $this->dropRemoved($userId, $today, (int) $old['days_mask'], $mask);
            }
        }
        return null;
    }

    /**
     * Sets the practice days of this week or next week only, or with $reset goes back to the usual days.
     * Any number of days is allowed, none for a week off.
     *
     * @param array<string,mixed> $user
     * @param mixed $days posted day indexes
     * @return string|null error message, null when saved
     */
    public function saveWeek(array $user, DateTimeImmutable $nowUtc, mixed $which, mixed $days, bool $reset): ?string
    {
        $uid = (int) $user['id'];
        $plan = $this->repo->plan($uid);
        if ($plan === null) {
            return 'Choose your usual practice days first.';
        }
        if ($which !== 'this' && $which !== 'next') {
            return 'Choose this week or next week.';
        }
        $today = self::today($user, $nowUtc);
        $weekStart = WeekPlan::weekStart($today);
        if ($which === 'next') {
            $weekStart = WeekPlan::addDays($weekStart, 7);
        }
        $old = $this->repo->weekMasks($uid, $weekStart, $weekStart)[$weekStart] ?? (int) $plan['days_mask'];
        $mask = $reset ? (int) $plan['days_mask'] : WeekPlan::mask(self::dayIndexes($days));
        $this->repo->saveWeek($uid, $weekStart, $reset ? null : $mask);
        $this->dropRemoved($uid, max($today, $weekStart), $old, $mask);
        return null;
    }

    /** Removes unstarted sessions from $from to the end of its week on days that $old had and $new has not. */
    private function dropRemoved(int $userId, string $from, int $old, int $new): void
    {
        $end = WeekPlan::addDays(WeekPlan::weekStart($from), 6);
        $dates = [];
        for ($d = $from; $d <= $end; $d = WeekPlan::addDays($d, 1)) {
            if (WeekPlan::isPlanDay($old, $d) && !WeekPlan::isPlanDay($new, $d)) {
                $dates[] = $d;
            }
        }
        if ($dates !== []) {
            $this->repo->dropUnstarted($userId, $dates);
        }
    }

    /** @return int[] valid posted day indexes 0..6, without repeats */
    private static function dayIndexes(mixed $days): array
    {
        $idx = [];
        foreach (is_array($days) ? $days : [] as $d) {
            if (is_string($d) && preg_match('/^[0-6]$/D', $d) === 1) {
                $idx[] = (int) $d;
            }
        }
        return array_values(array_unique($idx));
    }

    /**
     * Where this week stands: its practice days, its share per pillar, what is done or made, and the
     * focus of every practice day still to come, rebalanced around anything missed.
     *
     * @param array<string,mixed>|null $plan
     * @return array{start:string,mask:int,custom:bool,nextMask:int,nextCustom:bool,target:array<string,int>,have:array<string,int>,made:array<string,bool>,forecast:array<int,array<int,string>>,sessions:array<int,array<string,mixed>>}
     */
    private function weekState(int $uid, string $today, ?array $plan): array
    {
        $start = WeekPlan::weekStart($today);
        $next = WeekPlan::addDays($start, 7);
        $base = $plan['days_mask'] ?? WeekPlan::DEFAULT_MASK;
        $weeks = $plan === null ? [] : $this->repo->weekMasks($uid, $start, $next);
        $mask = $weeks[$start] ?? $base;
        $codes = $this->pillarCodes();
        $days = WeekPlan::days($mask);
        $target = $days === [] ? [] : WeekPlan::allocate(count($days) * WeekPlan::SESSIONS_PER_DAY, $codes);
        $sessions = $this->repo->sessionsBetween($uid, $start, WeekPlan::addDays($start, 6));
        $have = [];
        $made = [];
        foreach ($sessions as $s) {
            $date = (string) $s['session_date'];
            $made[$date] = true;
            $code = (string) ($s['focus'] ?? '');
            if ($code !== '' && ($s['status'] === 'done' || ($date >= $today && $s['status'] !== 'abandoned'))) {
                $have[$code] = ($have[$code] ?? 0) + 1;
            }
        }
        $left = [];
        foreach ($days as $i) {
            $date = WeekPlan::addDays($start, $i);
            if ($date >= $today && !isset($made[$date])) {
                $left[] = $i;
            }
        }
        return [
            'start' => $start, 'mask' => $mask, 'custom' => isset($weeks[$start]),
            'nextMask' => $weeks[$next] ?? $base, 'nextCustom' => isset($weeks[$next]),
            'target' => $target, 'have' => $have, 'made' => $made,
            'forecast' => WeekPlan::rebalance($target, $have, $left),
            'sessions' => $sessions,
        ];
    }

    // ---------- the overview page ----------

    /**
     * Today's sessions (made now if today is a practice day), the week, and the history.
     *
     * @param array<string,mixed> $user
     * @return array<string,mixed>
     */
    public function overview(array $user, DateTimeImmutable $nowUtc): array
    {
        $uid = (int) $user['id'];
        $today = self::today($user, $nowUtc);
        $plan = $this->repo->plan($uid);
        $base = $plan['days_mask'] ?? WeekPlan::DEFAULT_MASK;
        $pillars = $this->pillarsByCode();
        $layout = WeekPlan::layout($base, array_keys($pillars));

        $w = $this->weekState($uid, $today, $plan);
        $todayIdx = WeekPlan::dayIndex($today);
        if ($plan !== null && isset($w['forecast'][$todayIdx])) {
            $this->ensureDay($uid, $today, $w['forecast'][$todayIdx]);
            $w = $this->weekState($uid, $today, $plan);
        }
        $mask = $w['mask'];

        $tz = DashboardService::timezone((string) ($user['timezone'] ?? ''));
        $planStart = $plan === null ? $today
            : (new DateTimeImmutable($plan['created_at'], new DateTimeZone('UTC')))->setTimezone($tz)->format('Y-m-d');
        $weekStart = $w['start'];
        $byDate = [];
        foreach ($w['sessions'] as $s) {
            $byDate[(string) $s['session_date']][] = $s;
        }
        $week = [];
        $doneWeek = 0;
        $minutesWeek = 0;
        for ($i = 0; $i < 7; $i++) {
            $date = WeekPlan::addDays($weekStart, $i);
            $sessions = [];
            foreach ($byDate[$date] ?? [] as $s) {
                $sessions[] = $this->sessionSummary($s, $pillars, $date < $today);
                if ($s['status'] === 'done') {
                    $doneWeek++;
                    $minutesWeek += (int) $s['actual_minutes'];
                }
            }
            $note = null;
            if ($sessions === [] && isset($w['forecast'][$i])) {
                foreach ($w['forecast'][$i] as $slot => $code) {
                    $sessions[] = [
                        'id' => null, 'slot' => $slot, 'focus' => $code, 'focusName' => $pillars[$code]['name'] ?? $code,
                        'focusShort' => self::SHORT[$code] ?? ($pillars[$code]['name'] ?? $code),
                        'status' => 'upcoming', 'statusLabel' => 'Planned',
                        'href' => null, 'minutes' => null, 'key' => null,
                    ];
                }
            } elseif ($sessions === [] && WeekPlan::isPlanDay($mask, $date)) {
                $note = $date < $planStart ? 'Before your plan' : ($date < $today ? 'Not practised' : null);
            }
            $week[] = [
                'date' => $date,
                'dayName' => WeekPlan::DAY_NAMES[$i],
                'dayShort' => WeekPlan::DAY_SHORT[$i],
                'label' => self::dateLabel($date),
                'isToday' => $date === $today,
                'isPlanDay' => WeekPlan::isPlanDay($mask, $date),
                'sessions' => $sessions,
                'note' => $note,
            ];
        }

        $todaySessions = [];
        foreach ($this->repo->sessionsOn($uid, $today) as $s) {
            $todaySessions[] = $this->sessionSummary($s, $pillars, false) + ['items' => $this->itemTitles((int) $s['id'], (string) ($s['key_root'] ?? 'C'))];
        }

        $since = WeekPlan::addDays($today, -400);
        $done = $this->repo->doneDates($uid, $since);
        $weekMasks = $plan === null ? [] : $this->repo->weekMasks($uid, WeekPlan::weekStart($since), $weekStart);
        $perWeek = count(WeekPlan::days($mask)) * WeekPlan::SESSIONS_PER_DAY;
        return [
            'today' => $today,
            'todayLabel' => self::dateLabel($today, true),
            'hasPlan' => $plan !== null,
            'isPlanDay' => WeekPlan::isPlanDay($mask, $today),
            'days' => WeekPlan::days($base),
            'weeks' => [
                'this' => self::weekForm($weekStart, $w['mask'], $w['custom']),
                'next' => self::weekForm(WeekPlan::addDays($weekStart, 7), $w['nextMask'], $w['nextCustom']),
            ],
            'dayNames' => WeekPlan::DAY_NAMES,
            'blocks' => array_map(static fn (string $b): array => ['name' => Drills::BLOCK_NAMES[$b], 'minutes' => Drills::MINUTES[$b]], Drills::BLOCKS),
            'focusCounts' => $this->focusSummary($layout, $pillars),
            'week' => $week,
            'todaySessions' => $todaySessions,
            'stats' => [
                'streak' => PlanStreak::current($done, $base, $today, 400, $planStart, $weekMasks),
                'sessionsWeek' => $doneWeek,
                'sessionsPlanned' => $perWeek,
                'minutesWeek' => $minutesWeek,
                'minutesPlanned' => $perWeek * WeekPlan::SESSION_MINUTES,
            ],
            'pillarMinutes' => $this->pillarMinutes($uid, $today, $pillars),
            'recent' => $this->recent($uid, $pillars),
        ];
    }

    /**
     * Starts sessions on a day that is not a practice day ("practise anyway"). They take what the week
     * still owes, and the practice days after it share out the rest. Returns the first session id.
     */
    public function extraDay(array $user, DateTimeImmutable $nowUtc): ?int
    {
        $uid = (int) $user['id'];
        $today = self::today($user, $nowUtc);
        $plan = $this->repo->plan($uid);
        $w = $this->weekState($uid, $today, $plan);
        $target = $w['target'];
        if ($target === []) {
            // A week off: use the share of a usual week.
            $base = $plan['days_mask'] ?? WeekPlan::DEFAULT_MASK;
            $target = WeekPlan::allocate(count(WeekPlan::days($base)) * WeekPlan::SESSIONS_PER_DAY, $this->pillarCodes());
        }
        $i = WeekPlan::dayIndex($today);
        $focus = $w['forecast'][$i] ?? (WeekPlan::rebalance($target, $w['have'], [$i])[$i] ?? []);
        $this->ensureDay($uid, $today, $focus);
        $first = $this->repo->sessionsOn($uid, $today)[0] ?? null;
        return $first === null ? null : (int) $first['id'];
    }

    /** @return array{start:string,label:string,days:int[],custom:bool} */
    private static function weekForm(string $start, int $mask, bool $custom): array
    {
        return [
            'start' => $start,
            'label' => self::dateLabel($start) . ' to ' . self::dateLabel(WeekPlan::addDays($start, 6)),
            'days' => WeekPlan::days($mask), 'custom' => $custom,
        ];
    }

    /** @param array<int,string> $focus slot => pillar code */
    private function ensureDay(int $userId, string $date, array $focus): void
    {
        if ($focus === [] || $this->repo->sessionsOn($userId, $date) !== []) {
            return;
        }
        $pillars = $this->pillarsByCode();
        $progressions = $this->repo->progressions();
        $plan = Planner::day($this->candidates($userId, $progressions), $focus, $date, $this->repo->focusCounts($userId), $progressions);
        $key = Backing::keyOfDay($this->repo->plannedDaysBefore($userId, $date));
        $sessions = [];
        foreach ($plan as $slot => $s) {
            if ($s['items'] === []) {
                continue;
            }
            $sessions[$slot] = ['focus_id' => $pillars[$s['focus']]['id'], 'items' => $s['items']];
        }
        if ($sessions === []) {
            return;
        }
        try {
            $this->repo->createDay($userId, $date, $key, WeekPlan::SESSION_MINUTES, $sessions);
        } catch (Throwable $e) {
            // Another request made the day first (unique slot per date): use that one.
            if ($this->repo->sessionsOn($userId, $date) === []) {
                throw $e;
            }
        }
    }

    /**
     * Planner candidates built from the skills, the user's levels and practice, and the lessons.
     *
     * @param array<int,array<string,mixed>> $progressions
     * @return array<int,array<string,mixed>>
     */
    public function candidates(int $userId, array $progressions): array
    {
        $progs = [];
        foreach ($progressions as $p) {
            $progs[$p['code']] = $p;
        }
        $scaleChords = $this->repo->scaleChords();
        $practice = $this->repo->practiceBySkill($userId);
        $lessons = [];
        foreach ($this->repo->lessonLinks($userId) as $r) {
            $sid = (int) $r['skill_id'];
            $status = $r['status'] === null ? null : (string) $r['status'];
            if ($r['role'] !== 'teaches' && $status === null) {
                continue; // a lesson that only practises the skill is not where to start it
            }
            $rank = [$r['role'] === 'teaches' ? 0 : 1, match ($status) { 'in_progress' => 0, null => 1, default => 2 }, (int) $r['lesson_order']];
            if (!isset($lessons[$sid]) || $rank < $lessons[$sid][0]) {
                $lessons[$sid] = [$rank, [
                    'slug' => (string) $r['slug'],
                    'title' => (string) $r['title'],
                    'status' => $status,
                    'role' => (string) $r['role'],
                    'order' => (int) $r['lesson_order'],
                    'backing' => $r['backing_md'] === null ? null : Backing::fromLessonSection((string) $r['backing_md']),
                ]];
            }
        }
        $out = [];
        foreach ($this->repo->skills($userId) as $r) {
            $id = (int) $r['id'];
            $p = $practice[$id] ?? null;
            $out[] = [
                'id' => $id,
                'code' => (string) $r['code'],
                'name' => (string) $r['name'],
                'kind' => (string) $r['kind'],
                'pillar' => (string) $r['pillar'],
                'sort_order' => (int) $r['sort_order'],
                'level' => (int) $r['level'],
                'next_review_at' => $r['next_review_at'] === null ? null : (string) $r['next_review_at'],
                'practice_count' => $p['items'] ?? 0,
                'practice_days' => $p['days'] ?? 0,
                'last_practised' => $p['last'] ?? null,
                'chord' => $r['chord_code'] === null ? null
                    : ['code' => (string) $r['chord_code'], 'symbol' => (string) $r['chord_symbol'], 'formula' => (string) $r['chord_formula']],
                'scale' => $r['scale_code'] === null ? null
                    : ['code' => (string) $r['scale_code'], 'name' => (string) $r['scale_name'], 'formula' => (string) $r['scale_formula'],
                        'chord' => $scaleChords[(string) $r['scale_code']] ?? null],
                'progression' => $r['prog_code'] === null ? null : ($progs[(string) $r['prog_code']] ?? null),
                'lesson' => $lessons[$id][1] ?? null,
            ];
        }
        return $out;
    }

    // ---------- one session ----------

    /** @return array<string,mixed>|null */
    public function sessionPage(int $userId, int $sessionId): ?array
    {
        $s = $this->repo->session($userId, $sessionId);
        if ($s === null) {
            return null;
        }
        $key = (string) ($s['key_root'] ?? 'C');
        $chordTypes = $this->repo->chordTypes();
        $progs = [];
        foreach ($this->repo->progressions() as $p) {
            $progs[$p['code']] = $p;
        }
        $blocks = [];
        $widgets = [];
        $catalog = null;
        foreach ($this->repo->items($sessionId) as $it) {
            $params = json_decode((string) $it['params'], true) ?: [];
            $block = (string) ($params['block'] ?? Drills::BLOCKS[(int) $it['position'] - 1] ?? 'main');
            $kind = (string) ($it['skill_kind'] ?? '');
            $slug = null;
            $lessonLink = null;
            $exerciseCode = (string) ($it['exercise_code'] ?? '');
            $visuals = [];
            try {
                $catalog ??= $this->repo->catalog();
                $slug = is_string($params['lesson_slug'] ?? null) ? $params['lesson_slug'] : null;
                $lessonMd = $slug !== null && str_starts_with($exerciseCode, 'lesson:')
                    ? $this->repo->lessonSection($slug, $block === 'apply' ? 'backing_track' : 'exercise')
                    : null;
                foreach (Visuals::forItem([
                    'block' => $block, 'skill_code' => (string) $it['skill_code'], 'kind' => $kind,
                    'chord_code' => $it['chord_code'] ?? null, 'scale_code' => $it['scale_code'] ?? null,
                    'exercise_code' => $exerciseCode, 'lesson_slug' => $slug,
                    'backing' => is_array($params['backing'] ?? null) ? $params['backing'] : null,
                ], $key, $catalog, $lessonMd) as $model) {
                    $visuals[] = count($widgets);
                    $widgets[] = $model;
                }
            } catch (Throwable $e) {
                error_log('practice visuals: ' . $e->getMessage()); // the steps still show
            }
            $backing = is_array($params['backing'] ?? null) ? Backing::build($params['backing'], $key, $chordTypes, $progs) : null;
            $quiz = is_string($params['quiz'] ?? null)
                ? EarQuiz::model((string) $params['quiz'], $chordTypes, static fn (string $f): array => array_map(
                    static fn (Interval $i): int => $i->semitones(),
                    Formula::parse($f)
                ))
                : null;
            $measure = (string) $it['measure'];
            $title = self::fill((string) $it['title'], $key);
            $steps = array_map(static fn (string $t): string => self::fill($t, $key), $params['steps'] ?? []);
            $idea = null;
            if (str_starts_with($exerciseCode, 'lesson:') && $block !== 'apply' && $slug !== null) {
                // Practise the lesson right here: its idea in a few lines and its exercise, no trip to the lesson page.
                $title = (string) preg_replace('/^(Start|Continue) the lesson: |: practical exercise$/', '', $title);
                $steps = self::LESSON_STEPS;
                if ($block === 'main') {
                    $idea = self::idea((string) $this->repo->lessonSection($slug, 'concept'));
                }
                $lessonLink = ['href' => '/lessons/' . rawurlencode($slug), 'label' => 'Open the full lesson'];
            }
            $blocks[] = [
                'id' => (int) $it['id'],
                'block' => $block,
                'blockName' => Drills::BLOCK_NAMES[$block] ?? $block,
                'minutes' => (int) $it['planned_minutes'],
                'title' => $title,
                'idea' => $idea,
                'skillName' => (string) $it['skill_name'],
                'skillHref' => '/skills/' . rawurlencode((string) $it['skill_code']),
                'reason' => (string) $it['reason'],
                'steps' => $steps,
                'links' => $lessonLink !== null ? [$lessonLink] : array_map(static fn (array $l): array => [
                    'href' => str_replace('{key}', rawurlencode($key), (string) $l['href']),
                    'label' => self::fill((string) $l['label'], $key),
                ], $params['links'] ?? []),
                'backing' => $backing,
                'quiz' => $quiz,
                'measure' => $measure,
                'measureLabel' => Drills::MEASURE_LABELS[$measure] ?? $measure,
                'target' => $it['target_value'] === null ? null : (float) $it['target_value'],
                'lastResult' => $it['last_result'] === null ? null : (float) $it['last_result'],
                'completed' => (int) $it['completed'] === 1,
                'actualMinutes' => $it['actual_minutes'] === null ? null : (int) $it['actual_minutes'],
                'result' => $it['result_value'] === null ? null : (float) $it['result_value'],
                'notes' => $it['notes'] === null ? null : (string) $it['notes'],
                'visuals' => $visuals,
                'guide' => Guide::forItem($block, (string) $it['skill_code'], $kind, $exerciseCode),
                'logHelp' => Guide::logHelp($measure, $it['target_value'] === null ? null : (float) $it['target_value']),
            ];
        }
        $slot = $s['slot'] === null ? null : (int) $s['slot'];
        return [
            'id' => (int) $s['id'],
            'date' => (string) $s['session_date'],
            'dateLabel' => self::dateLabel((string) $s['session_date'], true),
            'slot' => $slot,
            'title' => ($slot !== null ? 'Session ' . $slot : 'Practice session') . ($s['focus_name'] !== null ? ': ' . $s['focus_name'] : ''),
            'focusName' => $s['focus_name'],
            'key' => $key,
            'keyLabel' => Pitch::display($key),
            'status' => (string) $s['status'],
            'done' => $s['status'] === 'done',
            'plannedMinutes' => (int) $s['planned_minutes'],
            'actualMinutes' => $s['actual_minutes'] === null ? null : (int) $s['actual_minutes'],
            'reflection' => $s['reflection_md'],
            'blocks' => $blocks,
            'widgets' => $widgets,
            'tuning' => $catalog?->tuning ?? [40, 45, 50, 55, 59, 64],
        ];
    }

    /**
     * The time spent on each exercise of a block, posted by the session timer as seconds
     * ("100,100,62"), written as a short line for the item's notes, or null.
     */
    public static function exerciseTimes(mixed $v): ?string
    {
        if (!is_string($v) || preg_match('/^\d{1,5}(,\d{1,5}){1,11}$/D', $v) !== 1) {
            return null;
        }
        $out = [];
        foreach (explode(',', $v) as $n => $sec) {
            $sec = min((int) $sec, 5400);
            $out[] = 'Ex ' . ($n + 1) . ' ' . intdiv($sec, 60) . ':' . str_pad((string) ($sec % 60), 2, '0', STR_PAD_LEFT);
        }
        return 'Time per exercise: ' . implode(', ', $out);
    }

    /** Steps for practising a lesson's exercise inside a session. */
    public const LESSON_STEPS = [
        'Press Play on each example to hear it.',
        'Play it along with the click, slow enough to get every note.',
        'Raise the tempo by 5 BPM after each clean run, and log the last clean tempo.',
    ];

    /** The first paragraph of a lesson's Concept section, as HTML, or null. */
    public static function idea(string $md): ?string
    {
        foreach (preg_split('/\R\s*\R/', trim($md)) ?: [] as $para) {
            $para = trim($para);
            if ($para !== '' && !str_starts_with($para, '[[') && !str_starts_with($para, '#') && !str_starts_with($para, '|')) {
                return \App\Modules\Lessons\Markdown::render($para);
            }
        }
        return null;
    }

    public function start(int $userId, int $sessionId): bool
    {
        $s = $this->repo->session($userId, $sessionId);
        if ($s === null) {
            return false;
        }
        $this->repo->startSession($userId, $sessionId);
        return true;
    }

    /**
     * Logs a session from the posted form.
     *
     * @param array<string,mixed> $post
     * @return array{ok:bool,message:string,changes:array<int,array<string,mixed>>}|null null when the session is not the user's
     */
    public function finish(int $userId, int $sessionId, array $post, DateTimeImmutable $nowUtc): ?array
    {
        $s = $this->repo->session($userId, $sessionId);
        if ($s === null) {
            return null;
        }
        if ($s['status'] === 'done') {
            return ['ok' => false, 'message' => 'This session is already logged.', 'changes' => []];
        }
        $items = $this->repo->items($sessionId);
        $given = is_array($post['item'] ?? null) ? $post['item'] : [];
        $results = [];
        $anyDone = false;
        foreach ($items as $it) {
            $id = (int) $it['id'];
            $g = is_array($given[$id] ?? null) ? $given[$id] : [];
            $done = ($g['done'] ?? '') === '1';
            $minutes = self::intIn($g['minutes'] ?? null, 0, 90) ?? ($done ? (int) $it['planned_minutes'] : 0);
            if ($done && $minutes === 0) {
                $minutes = 1;
            }
            $max = (string) $it['measure'] === 'accuracy' ? 100 : 400;
            $result = $done && in_array((string) $it['measure'], ['bpm', 'accuracy'], true) ? self::numIn($g['result'] ?? null, 0, $max) : null;
            $rating = $done ? self::intIn($g['rating'] ?? null, 1, 5) : null;
            $notes = is_string($g['notes'] ?? null) ? trim(mb_substr($g['notes'], 0, 1000)) : '';
            $parts = self::exerciseTimes($g['exercises'] ?? null);
            if ($parts !== null) {
                $notes = trim(mb_substr(($notes === '' ? '' : $notes . ' · ') . $parts, 0, 1000));
            }
            $results[$id] = ['completed' => $done, 'minutes' => $minutes, 'result' => $result, 'notes' => $notes === '' ? null : $notes, 'rating' => $rating];
            $anyDone = $anyDone || $done;
        }
        if (!$anyDone) {
            return ['ok' => false, 'message' => 'Tick at least one block you practised before logging the session.', 'changes' => []];
        }
        $reflection = is_string($post['reflection'] ?? null) ? trim(mb_substr($post['reflection'], 0, 2000)) : '';
        $changes = $this->repo->finishSession($userId, $sessionId, $results, $reflection === '' ? null : $reflection, $nowUtc->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'));
        $lines = [];
        foreach ($changes as $c) {
            if ($c['after'] > $c['before']) {
                $lines[] = ['skill' => $c['name'], 'text' => 'moved to ' . MasteryLevel::from($c['after'])->label() . '.', 'up' => true];
            } else {
                $need = MasteryRules::toPractising($c['after'], $c['items'], $c['days']);
                $lines[] = ['skill' => $c['name'], 'up' => false, 'text' => $need === null
                    ? MasteryLevel::from($c['after'])->label() . ', practised ' . $c['items'] . ' times.'
                    : $c['items'] . ' of 3 practice items on ' . min($c['days'], 2) . ' of 2 days; ' . $need . ' for Practising.'];
            }
        }
        $total = array_sum(array_column($results, 'minutes'));
        return ['ok' => true, 'message' => 'Logged ' . $total . ' minutes.', 'changes' => $lines];
    }

    /**
     * "I already know this": a self-report, so it lifts the skill to Practising at most.
     * Only for a skill in one of the user's own sessions.
     *
     * @return array{skill:string,level:string}|null
     */
    public function markKnown(int $userId, int $sessionId, mixed $itemId): ?array
    {
        if ($this->repo->session($userId, $sessionId) === null || !is_string($itemId) || preg_match('/^\d{1,10}$/D', $itemId) !== 1) {
            return null;
        }
        foreach ($this->repo->items($sessionId) as $it) {
            if ((int) $it['id'] === (int) $itemId) {
                $level = $this->repo->markKnown($userId, (int) $it['skill_id']);
                return ['skill' => (string) $it['skill_name'], 'level' => MasteryLevel::from($level)->label()];
            }
        }
        return null;
    }

    /**
     * @param array<string,mixed> $post type, asked, answer, root, ms
     * @return array{correct:bool,answer:string}|null
     */
    public function earAnswer(int $userId, array $post): ?array
    {
        $type = is_string($post['type'] ?? null) ? $post['type'] : '';
        $asked = is_string($post['asked'] ?? null) ? $post['asked'] : '';
        $answer = is_string($post['answer'] ?? null) ? $post['answer'] : '';
        $root = self::intIn($post['root'] ?? null, 0, 127);
        if ($root === null) {
            return null;
        }
        $check = EarQuiz::check($type, $asked, $answer, $root);
        if ($check === null) {
            return null;
        }
        [$etype, $key, $correct] = $check;
        $ms = self::intIn($post['ms'] ?? null, 0, 600000);
        $this->repo->saveEarAnswer($userId, $etype, $key, ['root' => $root, 'asked' => $asked, 'direction' => 'asc'], $answer, $correct, $ms);
        return ['correct' => $correct, 'answer' => $asked];
    }

    // ---------- helpers ----------

    /** Replaces {key} with the displayed key name. */
    public static function fill(string $text, string $key): string
    {
        return str_replace('{key}', Pitch::display($key), $text);
    }

    private static function intIn(mixed $v, int $min, int $max): ?int
    {
        if (is_int($v)) {
            $v = (string) $v;
        }
        if (!is_string($v) || preg_match('/^\d{1,6}$/D', trim($v)) !== 1) {
            return null;
        }
        $n = (int) trim($v);
        return $n < $min || $n > $max ? null : $n;
    }

    private static function numIn(mixed $v, float $min, float $max): ?float
    {
        if (!is_string($v) || preg_match('/^\d{1,4}(\.\d)?$/D', trim($v)) !== 1) {
            return null;
        }
        $n = (float) trim($v);
        return $n < $min || $n > $max ? null : $n;
    }

    public static function dateLabel(string $ymd, bool $long = false): string
    {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $ymd, new DateTimeZone('UTC'));
        return $d === false ? $ymd : $d->format($long ? 'l j F' : 'j M');
    }

    /** @param array<string,array<string,mixed>> $pillars */
    private function sessionSummary(array $s, array $pillars, bool $past): array
    {
        $status = (string) $s['status'];
        $label = match ($status) {
            'done' => 'Done, ' . (int) $s['actual_minutes'] . ' min',
            'active' => 'Started',
            'abandoned' => 'Skipped',
            default => $past ? 'Not practised' : 'Ready',
        };
        return [
            'id' => (int) $s['id'],
            'slot' => $s['slot'] === null ? null : (int) $s['slot'],
            'focus' => $s['focus'],
            'focusName' => $s['focus_name'] ?? 'Practice',
            'focusShort' => self::SHORT[(string) $s['focus']] ?? ($s['focus_name'] ?? 'Practice'),
            'status' => $status === 'planned' && $past ? 'missed' : $status,
            'statusLabel' => $label,
            'href' => '/practice/session/' . (int) $s['id'],
            'minutes' => $s['actual_minutes'] === null ? null : (int) $s['actual_minutes'],
            'key' => $s['key_root'] === null ? null : Pitch::display((string) $s['key_root']),
        ];
    }

    /** @return string[] */
    private function itemTitles(int $sessionId, string $key): array
    {
        $out = [];
        foreach ($this->repo->items($sessionId) as $it) {
            $params = json_decode((string) $it['params'], true) ?: [];
            $out[] = (Drills::BLOCK_NAMES[$params['block'] ?? ''] ?? '') . ': ' . self::fill((string) $it['title'], $key);
        }
        return $out;
    }

    /**
     * @param array<int,array<int,string>> $layout
     * @param array<string,array<string,mixed>> $pillars
     * @return array<int,array{name:string,sessions:int}>
     */
    private function focusSummary(array $layout, array $pillars): array
    {
        $n = [];
        foreach ($layout as $day) {
            foreach ($day as $code) {
                $n[$code] = ($n[$code] ?? 0) + 1;
            }
        }
        $out = [];
        foreach ($pillars as $code => $p) {
            if (isset($n[$code])) {
                $out[] = ['name' => $p['name'], 'sessions' => $n[$code]];
            }
        }
        return $out;
    }

    /** @param array<string,array<string,mixed>> $pillars */
    private function pillarMinutes(int $uid, string $today, array $pillars): array
    {
        $since = WeekPlan::addDays($today, -29);
        $got = [];
        foreach ($this->repo->minutesByPillar($uid, $since) as $r) {
            $got[$r['pillar']] = $r['minutes'];
        }
        $max = max([1, ...array_values($got)]);
        $out = [];
        foreach ($pillars as $code => $p) {
            $m = $got[$code] ?? 0;
            $out[] = ['name' => $p['name'], 'minutes' => $m, 'width' => sprintf('%.2F', $m / $max * 100)];
        }
        return ['rows' => $out, 'total' => array_sum($got), 'empty' => array_sum($got) === 0];
    }

    /** @param array<string,array<string,mixed>> $pillars */
    private function recent(int $uid, array $pillars): array
    {
        $out = [];
        foreach ($this->repo->recentSessions($uid, 10) as $s) {
            $out[] = [
                'href' => '/practice/session/' . (int) $s['id'],
                'date' => self::dateLabel((string) $s['session_date']),
                'title' => ($s['slot'] !== null ? 'Session ' . (int) $s['slot'] : 'Session') . ($s['focus_name'] !== null ? ': ' . $s['focus_name'] : ''),
                'minutes' => (int) $s['actual_minutes'],
                'items' => array_map(static fn (array $i): array => [
                    'title' => PracticeService::fill((string) $i['title'], (string) ($s['key_root'] ?? 'C')),
                    'done' => (int) $i['completed'] === 1,
                    'result' => $i['result_value'] === null ? null
                        : rtrim(rtrim((string) $i['result_value'], '0'), '.') . ($i['measure'] === 'bpm' ? ' BPM' : ($i['measure'] === 'accuracy' ? '%' : '')),
                ], $s['items']),
            ];
        }
        return $out;
    }
}
