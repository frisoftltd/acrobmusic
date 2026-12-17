<?php

declare(strict_types=1);

namespace App\Modules\Tutor;

use App\Modules\Dashboard\DashboardService;
use App\Modules\Lessons\LessonFile;
use App\Modules\Lessons\Markdown;
use App\Modules\Lessons\Widgets;
use App\Modules\Progress\MasteryLevel;
use DateTimeImmutable;
use InvalidArgumentException;
use JsonException;
use Throwable;

/**
 * The tutor's tools: their definitions for the API and the code that runs them. Theory tools call the
 * app's theory engine; learner tools read the user's own skills, lessons and practice; one tool saves a
 * lesson the tutor wrote, always as a draft.
 */
final class Toolbox
{
    public const DAY_NAMES = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    public function __construct(private readonly TheoryTools $theory, private readonly TutorRepository $repo)
    {
    }

    public function theoryCatalog(): \App\Modules\Lessons\Catalog
    {
        return $this->theory->catalog();
    }

    /** @return array<int,array<string,mixed>> tool definitions in the API's format, in a fixed order (prompt caching) */
    public static function definitions(): array
    {
        $note = ['type' => 'string', 'description' => 'A note name: A to G with an optional b, bb, # or ## (Bb, F#, C##)'];
        return [
            [
                'name' => 'chord_notes',
                'description' => 'Spells a chord with the app\'s theory engine: its notes, intervals and tone roles, the essential and guide tones, and the scales that fit it (best first, with when each one applies). Use it before naming any chord\'s notes.',
                'input_schema' => ['type' => 'object', 'properties' => [
                    'root' => $note,
                    'chord' => ['type' => 'string', 'description' => 'A chord type code from the reference list (m7, 7b9, maj7#11) or the symbol written after the root (m7, 7(b9), maj7(#11)); empty string for a major triad'],
                ], 'required' => ['root', 'chord']],
            ],
            [
                'name' => 'scale_notes',
                'description' => 'Spells a scale or mode with the app\'s theory engine: notes, intervals, step pattern, which scale it is a mode of, the chords it fits, and for seven-note scales the diatonic triads and seventh chords with Roman numerals.',
                'input_schema' => ['type' => 'object', 'properties' => [
                    'root' => $note,
                    'scale' => ['type' => 'string', 'description' => 'A scale code from the reference list (dorian, minor_pentatonic, altered)'],
                ], 'required' => ['root', 'scale']],
            ],
            [
                'name' => 'identify_chord',
                'description' => 'Names the chord a set of notes makes (exact matches), and the chords that contain them with one or two tones left out, as in shell or rootless voicings.',
                'input_schema' => ['type' => 'object', 'properties' => [
                    'notes' => ['type' => 'array', 'items' => $note, 'description' => '2 to 8 note names, any order'],
                    'bass' => ['type' => 'string', 'description' => 'Optional: the lowest note, for slash chords and inversions'],
                ], 'required' => ['notes']],
            ],
            [
                'name' => 'analyze_progression',
                'description' => 'Analyses a chord progression in a key: Roman numeral, notes and guide tones of every chord, the notes outside the key, and the best scale choices for soloing over each chord. Give either chord symbols or a curated progression code.',
                'input_schema' => ['type' => 'object', 'properties' => [
                    'key' => $note,
                    'tonality' => ['type' => 'string', 'enum' => ['major', 'minor']],
                    'chords' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Chord symbols in order, e.g. ["Dm7", "G7", "Cmaj7"]. No slash chords.'],
                    'progression' => ['type' => 'string', 'description' => 'Instead of chords: a curated progression code from the reference list'],
                ], 'required' => ['key']],
            ],
            [
                'name' => 'check_widgets',
                'description' => 'Checks widget tags ([[fretboard ...]], [[chord ...]], [[phrase ...]], [[backing ...]]) against the theory engine exactly as the app will when it draws your reply. Returns ok or the error for each tag.',
                'input_schema' => ['type' => 'object', 'properties' => [
                    'widgets' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Each tag as it will appear in the reply, one per item'],
                ], 'required' => ['widgets']],
            ],
            [
                'name' => 'learner_profile',
                'description' => 'The learner\'s current state: skill levels per pillar (0 not started, 1 introduced, 2 practising, 3 proficient, 4 mastered), lessons completed and in progress, the weekly practice plan and this week\'s sessions, and skills due for review.',
                'input_schema' => ['type' => 'object', 'properties' => new \stdClass()],
            ],
            [
                'name' => 'recent_practice',
                'description' => 'The learner\'s last finished practice sessions, newest first: date, focus pillar, key, minutes, each item\'s result and notes, and the learner\'s own reflection.',
                'input_schema' => ['type' => 'object', 'properties' => [
                    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 20, 'description' => 'How many sessions (default 5)'],
                ]],
            ],
            [
                'name' => 'practice_analysis',
                'description' => 'Analyses the learner\'s last four weeks from their own data: sessions finished against the plan, minutes, focus balance against the plan\'s pillar weights, exercise results over time (tempo and accuracy against targets), ear-training accuracy, skills due for review or ready for an assessment, items often left unfinished, the next lessons, and suggestions that quote the numbers behind them.',
                'input_schema' => ['type' => 'object', 'properties' => new \stdClass()],
            ],
            [
                'name' => 'practice_session',
                'description' => 'One of the learner\'s practice sessions: date, key of the day, main focus, status, and each block in order (warm-up and technique, main focus, apply it over a backing track, review) with its item, the skill it trains, why the planner chose it, its minutes and what was logged.',
                'input_schema' => ['type' => 'object', 'properties' => [
                    'session_id' => ['type' => 'integer', 'description' => 'The session id, as given in the conversation context'],
                ], 'required' => ['session_id']],
            ],
            [
                'name' => 'find_lessons',
                'description' => 'The app\'s published lessons in curriculum order with the learner\'s progress, the skills each teaches and its link. Optionally only one pillar.',
                'input_schema' => ['type' => 'object', 'properties' => [
                    'pillar' => ['type' => 'string', 'description' => 'Optional pillar code: soloing, harmony, scales_modes, fretboard, styles, ear'],
                ]],
            ],
            [
                'name' => 'lesson_authoring_guide',
                'description' => 'What a lesson file must contain to be saved with save_draft_lesson: the format, the track codes and every skill code. Call it before writing a lesson.',
                'input_schema' => ['type' => 'object', 'properties' => new \stdClass()],
            ],
            [
                'name' => 'save_draft_lesson',
                'description' => 'Saves a lesson you wrote as a draft for the learner to review. The whole file is checked like a curriculum lesson: front matter, the eight sections in order, and every widget against the theory engine. On errors nothing is saved and the errors are returned; fix them and call again. Drafts never appear in the lesson list.',
                'input_schema' => ['type' => 'object', 'properties' => [
                    'lesson_file' => ['type' => 'string', 'description' => 'The complete lesson file: front matter between --- lines, then the eight ## sections'],
                ], 'required' => ['lesson_file']],
            ],
        ];
    }

    /**
     * Runs one tool. Returns [result text, is_error].
     *
     * @param array<string,mixed> $input
     * @param array<string,mixed> $user the signed-in user row
     * @return array{0:string,1:bool}
     */
    public function run(string $name, array $input, array $user, ?int $conversationId, DateTimeImmutable $nowUtc): array
    {
        try {
            $result = match ($name) {
                'chord_notes' => $this->theory->chordNotes(self::str($input, 'root'), self::str($input, 'chord', true)),
                'scale_notes' => $this->theory->scaleNotes(self::str($input, 'root'), self::str($input, 'scale')),
                'identify_chord' => $this->theory->identifyChord(self::strList($input, 'notes'), isset($input['bass']) ? self::str($input, 'bass', true) : null),
                'analyze_progression' => $this->theory->analyzeProgression(
                    self::str($input, 'key'),
                    isset($input['tonality']) ? self::str($input, 'tonality') : 'major',
                    isset($input['chords']) ? self::strList($input, 'chords') : [],
                    isset($input['progression']) ? self::str($input, 'progression', true) : null
                ),
                'check_widgets' => $this->checkWidgets(self::strList($input, 'widgets')),
                'learner_profile' => $this->profile($user, $nowUtc),
                'recent_practice' => $this->recentPractice((int) $user['id'], isset($input['limit']) && is_int($input['limit']) ? $input['limit'] : 5),
                'practice_analysis' => $this->analysis($user, $nowUtc),
                'practice_session' => $this->practiceSession((int) $user['id'], $input['session_id'] ?? null),
                'find_lessons' => $this->findLessons((int) $user['id'], isset($input['pillar']) ? self::str($input, 'pillar', true) : null),
                'lesson_authoring_guide' => $this->authoringGuide(),
                'save_draft_lesson' => $this->saveDraft((int) $user['id'], $conversationId, self::str($input, 'lesson_file')),
                default => throw new InvalidArgumentException("Unknown tool {$name}"),
            };
        } catch (InvalidArgumentException $e) {
            return [$e->getMessage(), true];
        } catch (Throwable $e) {
            error_log("tutor tool {$name}: " . $e->getMessage());
            return ['The tool failed on the server. Tell the learner it is not available right now instead of answering without it.', true];
        }
        try {
            return [json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), false];
        } catch (JsonException) {
            return ['The tool result could not be encoded.', true];
        }
    }

    /** @return array<string,mixed> */
    public function practiceSession(int $userId, mixed $id): array
    {
        if (is_string($id) && ctype_digit($id)) {
            $id = (int) $id;
        }
        $s = is_int($id) ? $this->repo->practiceSession($userId, $id) : null;
        if ($s === null) {
            throw new InvalidArgumentException('No such practice session.');
        }
        $key = $s['key_root'] !== null ? \App\Theory\Pitch::display((string) $s['key_root']) : null;
        $blocks = [];
        foreach ($this->repo->sessionItems($s['id']) as $it) {
            $title = (string) preg_replace('/^(Start|Continue) the lesson: |: practical exercise$/', '', $it['title']);
            $blocks[] = [
                'block' => \App\Modules\Practice\Drills::BLOCK_NAMES[$it['block'] !== '' ? $it['block'] : (\App\Modules\Practice\Drills::BLOCKS[$it['position'] - 1] ?? '')] ?? 'Step ' . $it['position'],
                'minutes' => $it['planned_minutes'],
                'item' => $key !== null ? str_replace('{key}', $key, $title) : $title,
                'skill' => $it['skill'], 'skill_link' => '/skills/' . rawurlencode($it['skill_code']),
                'why' => $it['reason'],
                'done' => $it['completed'],
                'result' => $it['result_value'] === null ? null : self::result((string) $it['result_value'], $it['measure']),
                'target' => $it['target_value'] === null ? null : self::result((string) $it['target_value'], $it['measure']),
            ];
        }
        return [
            'session_date' => $s['session_date'], 'key_of_the_day' => $key, 'main_focus' => $s['focus_name'], 'status' => $s['status'],
            'link' => '/practice/session/' . $s['id'], 'blocks' => $blocks,
        ];
    }

    /** @param array<string,mixed> $user @return array<string,mixed> */
    public function profile(array $user, DateTimeImmutable $nowUtc): array
    {
        $userId = (int) $user['id'];
        $tz = DashboardService::timezone((string) ($user['timezone'] ?? ''));
        $local = $nowUtc->setTimezone($tz);
        $today = $local->format('Y-m-d');
        $monday = $local->modify('monday this week')->format('Y-m-d');
        $sunday = $local->modify('sunday this week')->format('Y-m-d');

        $pillars = [];
        foreach ($this->repo->pillars() as $p) {
            $pillars[$p['code']] = ['pillar' => $p['name'], 'code' => $p['code'], 'priority' => $p['priority'], 'not_started' => 0];
        }
        $due = [];
        foreach ($this->repo->skills($userId) as $s) {
            if (!isset($pillars[$s['pillar']])) {
                continue;
            }
            if ($s['level'] <= 0) {
                $pillars[$s['pillar']]['not_started']++;
                continue;
            }
            $label = MasteryLevel::from(max(0, min(4, $s['level'])))->label();
            $pillars[$s['pillar']][$label][] = $s['name'] . ' (' . $s['code'] . ')';
            if ($s['next_review_at'] !== null && (string) $s['next_review_at'] <= $today) {
                $due[] = $s['name'];
            }
        }

        $completed = 0;
        $inProgress = [];
        foreach ($this->repo->lessons($userId) as $l) {
            if ($l['status'] === 'completed') {
                $completed++;
            } elseif ($l['status'] === 'in_progress') {
                $inProgress[] = $l['title'] . ' (/lessons/' . $l['slug'] . ')';
            }
        }

        $plan = $this->repo->plan($userId);
        $planOut = null;
        if ($plan !== null) {
            $week = $this->repo->weekMask($userId, $monday);
            $mask = $week ?? $plan['days_mask'];
            $sessions = $this->repo->sessionsBetween($userId, $monday, $sunday);
            $done = array_values(array_filter($sessions, static fn (array $s): bool => $s['status'] === 'done'));
            $byFocus = [];
            foreach ($done as $s) {
                $byFocus[(string) ($s['focus'] ?? 'other')] = ($byFocus[(string) ($s['focus'] ?? 'other')] ?? 0) + 1;
            }
            $todayKey = null;
            foreach ($sessions as $s) {
                if ($s['session_date'] === $today && $s['key_root'] !== null) {
                    $todayKey = $s['key_root'];
                }
            }
            $planOut = [
                'usual_days' => self::days($plan['days_mask']),
                'this_week_days' => self::days($mask) ?: ['none (a week off)'],
                'this_week_changed' => $week !== null,
                'sessions_per_day' => $plan['sessions_per_day'],
                'session_minutes' => $plan['session_minutes'],
                'this_week_sessions_done' => count($done),
                'this_week_done_by_focus' => $byFocus,
                'key_of_the_day' => $todayKey,
                'page' => '/practice',
            ];
        }
        return [
            'learner' => (string) ($user['display_name'] ?? ''),
            'today' => $local->format('l j F Y'),
            'pillars' => array_values($pillars),
            'reviews_due' => $due,
            'lessons_completed' => $completed,
            'lessons_in_progress' => $inProgress,
            'practice_plan' => $planOut ?? 'No practice plan chosen yet (/practice)',
            'levels' => 'Levels rise through practice and passed assessments, not through lessons alone: a lesson gives Introduced, logged practice gives Practising, and Proficient and Mastered need assessments.',
        ];
    }

    /** @param array<string,mixed> $user @return array<string,mixed> */
    public function analysis(array $user, DateTimeImmutable $nowUtc): array
    {
        $userId = (int) $user['id'];
        $tz = DashboardService::timezone((string) ($user['timezone'] ?? ''));
        $today = $nowUtc->setTimezone($tz)->format('Y-m-d');
        $start = PracticeAnalysis::periodStart($today);
        $weekMasks = [];
        for ($w = 0; $w < PracticeAnalysis::WEEKS; $w++) {
            $monday = \App\Modules\Practice\WeekPlan::addDays($start, 7 * $w);
            $m = $this->repo->weekMask($userId, $monday);
            if ($m !== null) {
                $weekMasks[$monday] = $m;
            }
        }
        $pillars = [];
        foreach ($this->repo->pillars() as $p) {
            $pillars[(string) $p['code']] = (string) $p['name'];
        }
        $fromUtc = (new DateTimeImmutable($start . ' 00:00:00', $tz))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        return PracticeAnalysis::build(
            $today,
            $this->repo->plan($userId),
            $weekMasks,
            $this->repo->firstSessionDate($userId),
            $this->repo->sessionsBetween($userId, $start, $today),
            $this->repo->skills($userId),
            $this->repo->itemHistory($userId, $start),
            $this->repo->earStats($userId, $fromUtc),
            $this->repo->lessons($userId),
            $pillars,
        );
    }

    /**
     * @param string[] $tags
     * @return array<string,mixed>
     */
    private function checkWidgets(array $tags): array
    {
        if (count($tags) > 12) {
            throw new InvalidArgumentException('Check at most 12 widgets at a time');
        }
        $out = [];
        foreach ($tags as $tag) {
            $tag = trim($tag);
            if (preg_match(Markdown::WIDGET_LINE, $tag, $m) !== 1) {
                $out[] = ['widget' => $tag, 'ok' => false, 'error' => 'Cannot read this tag: it must look like [[name key=value ...]], with quotes around values that contain spaces'];
                continue;
            }
            try {
                $model = Widgets::build($m[1], Markdown::attributes($m[2]), $this->theory->catalog());
                $out[] = ['widget' => $tag, 'ok' => true, 'draws' => trim(($model['title'] ?? '') . ' ' . ($model['detail'] ?? ''))];
            } catch (InvalidArgumentException $e) {
                $out[] = ['widget' => $tag, 'ok' => false, 'error' => $e->getMessage()];
            }
        }
        return ['results' => $out];
    }

    /** @return array<string,mixed> */
    private function recentPractice(int $userId, int $limit): array
    {
        $out = [];
        foreach ($this->repo->recentPractice($userId, max(1, min(20, $limit))) as $s) {
            $out[] = array_filter([
                'date' => $s['session_date'],
                'focus' => $s['focus'],
                'key' => $s['key_root'],
                'minutes' => $s['actual_minutes'],
                'reflection' => $s['reflection_md'],
                'items' => array_map(static fn (array $i): array => array_filter([
                    'exercise' => $i['title'], 'skill' => $i['skill'], 'done' => $i['completed'] === 1,
                    'result' => self::result($i['result_value'], $i['measure']), 'notes' => $i['notes'],
                ], static fn ($v): bool => $v !== null), $s['items']),
            ], static fn ($v): bool => $v !== null);
        }
        return ['sessions' => $out, 'note' => $out === [] ? 'No finished practice sessions yet.' : null];
    }

    /** @return array<string,mixed> */
    private function findLessons(int $userId, ?string $pillar): array
    {
        $out = [];
        foreach ($this->repo->lessons($userId) as $l) {
            if ($pillar !== null && $pillar !== '' && $l['pillar'] !== $pillar) {
                continue;
            }
            $out[] = [
                'title' => $l['title'], 'link' => '/lessons/' . $l['slug'], 'pillar' => $l['pillar'], 'track' => $l['track'], 'level' => $l['level'],
                'summary' => $l['summary'], 'teaches' => $l['teaches'], 'learner_status' => $l['status'] ?? 'not started',
            ];
        }
        return ['lessons' => $out];
    }

    /** @return array<string,mixed> */
    private function authoringGuide(): array
    {
        $skills = [];
        foreach ($this->theory->catalog()->skills as $code => $s) {
            $skills[(string) $s['pillar']][] = $code;
        }
        $tracks = [];
        foreach ($this->repo->tracks() as $t) {
            $tracks[] = $t['code'] . ' (' . $t['pillar'] . ': ' . $t['name'] . ')';
        }
        return [
            'format' => Prompt::LESSON_FORMAT,
            'tracks' => $tracks,
            'skill_codes_by_pillar' => $skills,
        ];
    }

    /** @return array<string,mixed> */
    private function saveDraft(int $userId, ?int $conversationId, string $file): array
    {
        if (strlen($file) > 60000) {
            throw new InvalidArgumentException('The lesson file is longer than 60,000 characters; make it shorter.');
        }
        $tracks = $this->repo->tracks();
        $r = LessonFile::parse($file, $this->theory->catalog(), $tracks);
        if ($r['errors'] !== []) {
            throw new InvalidArgumentException("Nothing was saved. Fix these errors and call save_draft_lesson again:\n- " . implode("\n- ", $r['errors']));
        }
        $id = $this->repo->saveDraft($userId, $conversationId, (int) $tracks[$r['meta']['track']]['id'], $r['meta'], $r['sections'], str_replace("\r\n", "\n", $file), $r['draftReasons']);
        return [
            'saved' => true,
            'draft_link' => '/tutor/drafts/' . $id,
            'widgets_checked' => $r['widgets'],
            'would_still_be_a_draft_because' => array_values(array_filter($r['draftReasons'], static fn (string $s): bool => $s !== 'Marked status: draft')),
            'note' => 'Saved as a draft. Give the learner the link; it stays a draft until a person reviews it and adds it to content/.',
        ];
    }

    private static function result(?string $value, string $measure): ?string
    {
        if ($value === null) {
            return null;
        }
        $v = str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
        return match ($measure) {
            'bpm' => $v . ' BPM',
            'accuracy' => $v . '%',
            'minutes' => $v . ' minutes',
            default => $v,
        };
    }

    /** @return string[] */
    public static function days(int $mask): array
    {
        $out = [];
        foreach (self::DAY_NAMES as $i => $d) {
            if (($mask >> $i) & 1) {
                $out[] = $d;
            }
        }
        return $out;
    }

    /** @param array<string,mixed> $input */
    private static function str(array $input, string $key, bool $allowEmpty = false): string
    {
        $v = $input[$key] ?? null;
        if (!is_string($v) || (!$allowEmpty && trim($v) === '')) {
            throw new InvalidArgumentException("{$key} must be a non-empty string");
        }
        return trim($v);
    }

    /** @param array<string,mixed> $input @return string[] */
    private static function strList(array $input, string $key): array
    {
        $v = $input[$key] ?? null;
        if (!is_array($v) || $v === [] || array_filter($v, static fn ($x): bool => !is_string($x)) !== []) {
            throw new InvalidArgumentException("{$key} must be a list of strings");
        }
        return array_values($v);
    }
}
