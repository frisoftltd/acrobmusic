<?php

declare(strict_types=1);

namespace App\Modules\Lessons;

use App\Modules\Progress\MasteryLevel;
use InvalidArgumentException;

/**
 * Page models for /lessons and /lessons/{slug}, and the two actions: marking a section done, and
 * completing the lesson through its self-assessment.
 *
 * Completing needs the seven sections before the self-assessment marked done, every self-assessment
 * statement ticked and a rating from 1 to 5. Then each skill the lesson teaches rises to Introduced
 * (level 1) if it was below. That is the only level a lesson can give: the higher levels come from
 * practice (step 7) and assessments, and self-ratings never lift a skill above level 2.
 */
final class LessonsService
{
    public const ALL_DONE = 255;
    /** Sections 1 to 7: everything before the self-assessment. */
    public const BEFORE_SELF_ASSESSMENT = 127;

    public function __construct(private readonly LessonsRepository $repo)
    {
    }

    public static function bit(string $kind): int
    {
        $pos = array_search($kind, array_keys(LessonFile::SECTIONS), true);
        if ($pos === false) {
            throw new InvalidArgumentException("Unknown section {$kind}");
        }
        return 1 << $pos;
    }

    public static function countDone(int $mask): int
    {
        $n = 0;
        for ($i = 0; $i < 8; $i++) {
            $n += ($mask >> $i) & 1;
        }
        return $n;
    }

    /** @param array<string,mixed> $r */
    private static function state(array $r): string
    {
        return match ($r['status'] ?? null) {
            'completed' => 'done',
            'in_progress' => 'progress',
            default => 'new',
        };
    }

    /** @return array<string,mixed> */
    public function index(int $userId): array
    {
        $pillars = [];
        $total = 0;
        $done = 0;
        foreach ($this->repo->lessonList($userId) as $r) {
            $pc = (string) $r['pillar_code'];
            $tc = (string) $r['track_code'];
            $pillars[$pc] ??= ['code' => $pc, 'name' => (string) $r['pillar_name'], 'href' => '/pillars/' . rawurlencode($pc), 'tracks' => []];
            $pillars[$pc]['tracks'][$tc] ??= ['name' => (string) $r['track_name'], 'description' => $r['track_description'], 'lessons' => []];
            $state = self::state($r);
            $pillars[$pc]['tracks'][$tc]['lessons'][] = [
                'href' => '/lessons/' . rawurlencode((string) $r['slug']),
                'title' => (string) $r['title'],
                'summary' => $r['summary'],
                'level' => (int) $r['level'],
                'minutes' => (int) $r['estimated_minutes'],
                'state' => $state,
                'stateLabel' => match ($state) {
                    'done' => 'Completed',
                    'progress' => self::countDone((int) $r['sections_done']) . ' of 8 sections done',
                    default => 'Not started',
                },
            ];
            $total++;
            $done += $state === 'done' ? 1 : 0;
        }
        foreach ($pillars as &$p) {
            $p['tracks'] = array_values($p['tracks']);
        }
        unset($p);
        return [
            'pillars' => array_values($pillars),
            'total' => $total,
            'done' => $done,
            'emptyMessage' => $total === 0
                ? 'No lessons are published yet. Lessons are imported from content/ with bin/import-content.php.'
                : null,
        ];
    }

    /** @return array<string,mixed>|null */
    public function page(int $userId, string $slug): ?array
    {
        $l = $this->repo->lesson($userId, $slug);
        if ($l === null) {
            return null;
        }
        $id = (int) $l['id'];
        $mask = (int) $l['sections_done'];
        $catalog = $this->repo->catalog();
        $widgets = [];
        $render = static function (string $name, array $attrs) use (&$widgets, $catalog): string {
            try {
                $model = Widgets::build($name, $attrs, $catalog);
            } catch (InvalidArgumentException $e) {
                // The importer refuses such a tag, so this only happens if reference data changed after import.
                error_log("lesson widget [[{$name}]]: " . $e->getMessage());
                return '<p class="empty">This diagram could not be drawn: ' . e($e->getMessage()) . '</p>';
            }
            $n = count($widgets);
            $widgets[] = $model;
            return WidgetHtml::render($n, $model);
        };

        $sections = [];
        $bodies = $this->repo->sections($id);
        $n = 0;
        foreach (LessonFile::SECTIONS as $kind => $heading) {
            $n++;
            if (!isset($bodies[$kind])) {
                continue;
            }
            $md = $kind === 'self_assessment' ? Markdown::withoutChecklist($bodies[$kind]) : $bodies[$kind];
            $sections[] = [
                'kind' => $kind,
                'number' => $n,
                'heading' => $heading,
                'anchor' => 's-' . str_replace('_', '-', $kind),
                'html' => Markdown::render($md, $render),
                'done' => ($mask & self::bit($kind)) !== 0,
            ];
        }

        $answers = is_string($l['self_assessment'] ?? null) ? (json_decode((string) $l['self_assessment'], true) ?: []) : [];
        $checked = array_map('intval', is_array($answers['checked'] ?? null) ? $answers['checked'] : []);
        $checks = [];
        foreach (Markdown::checklist($bodies['self_assessment'] ?? '') as $i => $text) {
            $checks[] = ['index' => $i, 'html' => Markdown::inline($text), 'checked' => in_array($i, $checked, true)];
        }

        $skills = array_map(static function (array $s): array {
            $level = MasteryLevel::from(max(0, min(4, $s['level'])));
            return $s + ['href' => '/skills/' . rawurlencode($s['code']), 'levelLabel' => $level->label()];
        }, $this->repo->skills($userId, $id));
        $state = self::state($l);
        $missing = [];
        foreach ($sections as $s) {
            if ($s['kind'] !== 'self_assessment' && !$s['done']) {
                $missing[] = $s['heading'];
            }
        }
        return [
            'lesson' => [
                'slug' => (string) $l['slug'],
                'href' => '/lessons/' . rawurlencode((string) $l['slug']),
                'title' => (string) $l['title'],
                'summary' => $l['summary'],
                'level' => (int) $l['level'],
                'minutes' => (int) $l['estimated_minutes'],
                'track' => (string) $l['track_name'],
                'pillar' => ['name' => (string) $l['pillar_name'], 'href' => '/pillars/' . rawurlencode((string) $l['pillar_code'])],
                'state' => $state,
                'doneCount' => $state === 'done' ? 8 : self::countDone($mask),
                'completedAt' => $l['completed_at'],
                'rating' => $l['self_rating'] === null ? null : (int) $l['self_rating'],
            ],
            'sections' => $sections,
            'checks' => $checks,
            'missing' => $missing,
            'teaches' => array_values(array_filter($skills, static fn (array $s): bool => $s['role'] === 'teaches')),
            'practises' => array_values(array_filter($skills, static fn (array $s): bool => $s['role'] === 'practises')),
            'prerequisites' => array_map(static fn (array $p): array => $p + ['href' => '/lessons/' . rawurlencode($p['slug'])], $this->repo->prerequisites($userId, $id)),
            'widgets' => $widgets,
            'tuning' => $catalog->tuning,
        ];
    }

    /** Marks a section done or not done. Returns the section's anchor, or null when the lesson or section is unknown. */
    public function markSection(int $userId, string $slug, string $kind, bool $done): ?string
    {
        $l = $this->repo->lesson($userId, $slug);
        if ($l === null || !isset(LessonFile::SECTIONS[$kind]) || $kind === 'self_assessment') {
            return null;
        }
        $mask = (int) $l['sections_done'];
        $mask = $done ? $mask | self::bit($kind) : $mask & ~self::bit($kind);
        $this->repo->saveSections($userId, (int) $l['id'], $mask);
        return 's-' . str_replace('_', '-', $kind);
    }

    /**
     * Handles the self-assessment form.
     *
     * @param array<string,mixed> $post
     * @return array{type:string,text:string,raised?:array<int,string>}|null null when the lesson is unknown
     */
    public function complete(int $userId, string $slug, array $post): ?array
    {
        $l = $this->repo->lesson($userId, $slug);
        if ($l === null) {
            return null;
        }
        $id = (int) $l['id'];
        $checks = Markdown::checklist($this->repo->sections($id)['self_assessment'] ?? '');
        $rating = $post['rating'] ?? null;
        $rating = is_string($rating) && preg_match('/^[1-5]$/D', $rating) === 1 ? (int) $rating : null;
        $ticked = [];
        foreach (is_array($post['checks'] ?? null) ? $post['checks'] : [] as $v) {
            if (is_string($v) && preg_match('/^\d{1,2}$/D', $v) === 1 && (int) $v < count($checks)) {
                $ticked[(int) $v] = true;
            }
        }
        $ticked = array_keys($ticked);
        sort($ticked);
        if ($rating === null) {
            return ['type' => 'error', 'text' => 'Choose how confident you feel, from 1 to 5, then submit again.'];
        }
        $answers = ['checked' => $ticked, 'of' => count($checks), 'rating' => $rating];
        if (count($ticked) < count($checks)) {
            $this->repo->saveSelfAssessment($userId, $id, $rating, $answers);
            return ['type' => 'notyet', 'text' => 'Saved. You ticked ' . count($ticked) . ' of ' . count($checks) . ' statements, so '
                . ($l['status'] === 'completed' ? 'nothing changes: the lesson stays completed and your skills keep their levels.' : 'the lesson stays in progress. Keep working on the rest with the exercises and the backing track, then come back and tick them honestly.')];
        }
        $mask = (int) $l['sections_done'];
        if ($l['status'] !== 'completed' && ($mask & self::BEFORE_SELF_ASSESSMENT) !== self::BEFORE_SELF_ASSESSMENT) {
            $this->repo->saveSelfAssessment($userId, $id, $rating, $answers);
            return ['type' => 'error', 'text' => 'Mark every section above as done first. Your answers are saved.'];
        }
        $skills = array_values(array_filter($this->repo->skills($userId, $id), static fn (array $s): bool => $s['role'] === 'teaches'));
        $this->repo->complete($userId, $id, $rating, $answers, array_column($skills, 'id'));
        $raised = array_values(array_map(static fn (array $s): string => $s['name'], array_filter($skills, static fn (array $s): bool => $s['level'] < 1)));
        return [
            'type' => 'done',
            'text' => $raised === []
                ? 'Lesson completed. The skills it teaches were already at Introduced or above.'
                : 'Lesson completed. Now at Introduced: ' . implode(', ', $raised) . '. Practice moves them further (practice tracking arrives in step 7).',
            'raised' => $raised,
        ];
    }
}
