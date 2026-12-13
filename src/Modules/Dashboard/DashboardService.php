<?php

declare(strict_types=1);

namespace App\Modules\Dashboard;

use App\Modules\Library\LibraryRepository;
use App\Modules\Library\LibraryService;
use App\Modules\Practice\PlanStreak;
use App\Modules\Progress\MasteryLevel;
use App\Modules\Progress\MasteryStats;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Builds the dashboard view model from repository data. Pure PHP: no SQL, no HTML.
 * Every panel is either real data or an honest empty state naming the build step that fills it.
 */
final class DashboardService
{
    public const DEFAULT_TIMEZONE = 'Africa/Kigali';

    private const EAR_LABELS = [
        'interval' => 'Intervals',
        'chord_quality' => 'Chord qualities',
        'progression' => 'Progressions',
        'melody_note' => 'Melody notes',
        'scale_degree' => 'Scale degrees',
        'sing_check' => 'Singing checks',
    ];

    public function __construct(
        private readonly DashboardRepository $repo,
        private readonly LibraryRepository $library
    ) {
    }

    /**
     * @param array{id:int,display_name:string,timezone?:string} $user
     * @return array<string,mixed>
     */
    public function build(array $user, DateTimeImmutable $nowUtc): array
    {
        $uid = (int) $user['id'];
        $tz = self::timezone((string) ($user['timezone'] ?? ''));
        $nowLocal = $nowUtc->setTimezone($tz);
        $today = $nowLocal->format('Y-m-d');
        $utc = new DateTimeZone('UTC');

        $published = $this->countMap($this->repo->publishedLessonsPerPillar());
        $anyPublished = array_sum($published) > 0;
        $practice = $this->practice($uid, $today, $tz);
        $pillars = $this->pillars($uid, $published);

        return [
            'welcome' => (string) $user['display_name'],
            'today' => $nowLocal->format('l j F Y'),
            'stats' => [
                'streak' => $practice['streak'],
                'minutes7' => $practice['minutes7'],
                'proficient' => array_sum(array_column($pillars, 'proficientPlus')),
                'skillsTotal' => array_sum(array_column($pillars, 'skillTotal')),
            ],
            'practice' => $practice,
            'pillars' => $pillars,
            'nextUp' => $this->nextUp($uid, $pillars),
            'continue' => $this->continueLearning($uid, $anyPublished),
            'reviews' => $this->reviews($uid, $today),
            'assessments' => $this->assessments($uid, $tz, $utc),
            'ear' => $this->ear($uid, $nowUtc->setTimezone($utc)->modify('-30 days')->format('Y-m-d H:i:s')),
            'library' => $this->library(),
        ];
    }

    public static function timezone(string $name): DateTimeZone
    {
        try {
            return new DateTimeZone($name !== '' ? $name : self::DEFAULT_TIMEZONE);
        } catch (Throwable) {
            return new DateTimeZone(self::DEFAULT_TIMEZONE);
        }
    }

    /** Number of set bits in the eight-section mask. */
    public static function sectionsDone(int $mask): int
    {
        return substr_count(decbin($mask & 0xFF), '1');
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     * @return array<int,int>
     */
    private function countMap(array $rows): array
    {
        $map = [];
        foreach ($rows as $r) {
            $map[(int) $r['pillar_id']] = (int) $r['n'];
        }
        return $map;
    }

    /** @return array<string,mixed> */
    private function practice(int $uid, string $today, DateTimeZone $tz): array
    {
        $plan = $this->repo->practicePlan($uid);
        $since = (new DateTimeImmutable($today, new DateTimeZone('UTC')))->modify('-400 days')->format('Y-m-d');
        $from = (new DateTimeImmutable($today, new DateTimeZone('UTC')))->modify('-6 days')->format('Y-m-d');
        // Days outside the 400-day window are not read, so "no practice" means none in that window.
        $days = $this->repo->practiceDays($uid, $since);
        $totals = $this->repo->practiceTotals($uid, $from, $today);
        $none = $days === [] && $totals['sessions'] === 0;
        // With a plan the streak counts planned practice days, so rest days do not break it.
        $streak = $plan === null
            ? Streak::current($days, $today)
            : PlanStreak::current(
                $days,
                (int) $plan['days_mask'],
                $today,
                400,
                (new DateTimeImmutable($plan['created_at'], new DateTimeZone('UTC')))->setTimezone($tz)->format('Y-m-d'),
                $plan['weeks'] ?? []
            );
        return [
            'empty' => $none,
            'emptyMessage' => $none
                ? ($plan === null
                    ? 'No practice logged yet. Choose your practice days on the Practice page to get a daily plan.'
                    : 'No practice logged yet. Today\'s plan is on the Practice page.')
                : null,
            'hasPlan' => $plan !== null,
            'streakByPlan' => $plan !== null,
            'streak' => $streak,
            'sessions7' => $totals['sessions'],
            'minutes7' => $totals['minutes'],
        ];
    }

    /**
     * @param array<int,int> $published
     * @return array<int,array<string,mixed>>
     */
    private function pillars(int $uid, array $published): array
    {
        $levels = [];
        foreach ($this->repo->skillLevelCounts($uid) as $r) {
            $levels[(int) $r['pillar_id']][(int) $r['level']] = (int) $r['n'];
        }
        $completed = $this->countMap($this->repo->completedLessonsPerPillar($uid));

        $pillars = $this->repo->pillars();
        usort(
            $pillars,
            static fn (array $a, array $b): int => [(int) $a['priority'], (int) $a['id']] <=> [(int) $b['priority'], (int) $b['id']]
        );

        $out = [];
        foreach ($pillars as $p) {
            $id = (int) $p['id'];
            $counts = $levels[$id] ?? [];
            $counts = $counts + array_fill_keys([0, 1, 2, 3, 4], 0);
            $total = MasteryStats::total($counts);

            $pub = $published[$id] ?? 0;
            $out[] = [
                'id' => $id,
                'code' => (string) $p['code'],
                'href' => LibraryService::pillarHref((string) $p['code']),
                'name' => (string) $p['name'],
                'priority' => (int) $p['priority'],
                'skillTotal' => $total,
                'levels' => MasteryStats::bar($counts),
                'ringPercent' => MasteryStats::ringPercent($counts),
                'proficientPlus' => MasteryStats::proficientPlus($counts),
                'skillsMessage' => $total === 0 ? 'No skills defined for this pillar yet.' : null,
                'lessonsPublished' => $pub,
                'lessonsCompleted' => $completed[$id] ?? 0,
                'lessonsMessage' => $pub === 0
                    ? 'No lessons published for this pillar yet.'
                    : null,
            ];
        }
        return $out;
    }

    /** @return array<string,mixed> */
    private function continueLearning(int $uid, bool $anyPublished): array
    {
        $items = [];
        foreach ($this->repo->lessonsInProgress($uid) as $r) {
            $items[] = [
                'title' => (string) $r['title'],
                'href' => isset($r['slug']) ? '/lessons/' . rawurlencode((string) $r['slug']) : null,
                'sectionsDone' => self::sectionsDone((int) $r['sections_done']),
            ];
        }
        return [
            'items' => $items,
            'emptyMessage' => $items !== [] ? null
                : ($anyPublished ? 'No lesson in progress.' : 'No lessons published yet.'),
        ];
    }

    /** @return array<string,mixed> */
    private function reviews(int $uid, string $today): array
    {
        $items = [];
        foreach ($this->repo->reviewsDue($uid, $today) as $r) {
            $items[] = ['name' => (string) $r['name'], 'due' => self::dateLabel((string) $r['next_review_at'])];
        }
        return [
            'items' => $items,
            'emptyMessage' => $items === []
                ? 'No reviews due. Skills come up for review 30 days after they are mastered.'
                : null,
        ];
    }

    /** @return array<string,mixed> */
    private function assessments(int $uid, DateTimeZone $tz, DateTimeZone $utc): array
    {
        $items = [];
        foreach ($this->repo->recentAssessments($uid) as $r) {
            $when = (new DateTimeImmutable((string) $r['finished_at'], $utc))->setTimezone($tz);
            $items[] = [
                'title' => (string) $r['title'],
                'score' => $r['score'] === null ? null : (int) $r['score'],
                'passed' => (int) $r['passed'] === 1,
                'date' => $when->format('j M Y'),
            ];
        }
        return [
            'items' => $items,
            'emptyMessage' => $items === [] ? 'No assessments taken yet.' : null,
        ];
    }

    /** @return array<string,mixed> */
    private function ear(int $uid, string $sinceUtc): array
    {
        $byType = [];
        foreach ($this->repo->earTraining($uid, $sinceUtc) as $r) {
            $byType[(string) $r['exercise_type']] = [(int) $r['answered'], (int) $r['correct']];
        }
        $rows = [];
        foreach (self::EAR_LABELS as $type => $label) {
            if (!isset($byType[$type])) {
                continue;
            }
            [$answered, $correct] = $byType[$type];
            if ($answered === 0) {
                continue;
            }
            $rows[] = [
                'label' => $label,
                'answered' => $answered,
                'correct' => $correct,
                'percent' => (int) round($correct / $answered * 100),
            ];
        }
        return [
            'rows' => $rows,
            'emptyMessage' => $rows === [] ? 'No ear-training answers in the last 30 days.' : null,
        ];
    }

    /**
     * "Next up in your top pillar": from the highest-priority pillar that has skills, the first skill
     * (by sort_order, then kind order, then code) whose level is below Proficient.
     *
     * @param array<int,array<string,mixed>> $pillars pillar models in priority order
     * @return array<string,mixed>
     */
    private function nextUp(int $uid, array $pillars): array
    {
        $heading = 'Next up in your top pillar';
        foreach ($pillars as $p) {
            if ($p['skillTotal'] === 0) {
                continue;
            }
            $skills = $this->library->pillarSkills($uid, (int) $p['id']);
            $kindRank = array_flip(LibraryService::KIND_ORDER);
            usort(
                $skills,
                static fn (array $a, array $b): int => [(int) $a['sort_order'], $kindRank[$a['kind']] ?? 99, (string) $a['code']]
                    <=> [(int) $b['sort_order'], $kindRank[$b['kind']] ?? 99, (string) $b['code']]
            );
            foreach ($skills as $s) {
                $level = MasteryLevel::from((int) $s['level']);
                if ($level->value < MasteryLevel::Proficient->value) {
                    $next = $level->next();
                    return [
                        'heading' => $heading,
                        'pillarName' => $p['name'],
                        'skill' => [
                            'name' => (string) $s['name'],
                            'href' => LibraryService::skillHref((string) $s['code']),
                            'levelLabel' => $level->label(),
                            'nextLabel' => $next?->label(),
                            'nextRule' => $next?->rule(),
                        ],
                        'message' => null,
                    ];
                }
            }
            return [
                'heading' => $heading,
                'pillarName' => $p['name'],
                'skill' => null,
                'message' => 'Every skill in ' . $p['name'] . ' is at Proficient or above.',
            ];
        }
        return [
            'heading' => $heading,
            'pillarName' => null,
            'skill' => null,
            'message' => 'No skills are defined yet.',
        ];
    }

    /** @return array<string,mixed> */
    private function library(): array
    {
        $c = $this->repo->referenceCounts();
        $chords = (int) $c['chord_types'];
        $scales = (int) $c['scale_types'];
        $progs = (int) $c['progressions'];
        $tunings = (int) $c['tunings'];
        return [
            'chordTypes' => $chords,
            'scaleTypes' => $scales,
            'progressions' => $progs,
            'tunings' => $tunings,
            'chordHref' => '/pillars/harmony#chord',
            'scaleHref' => '/pillars/scales_modes#scale',
            'progressionHref' => '/pillars/harmony#progression',
            'summary' => sprintf(
                '%d %s, %d %s, %d %s, %d %s.',
                $chords,
                $chords === 1 ? 'chord type' : 'chord types',
                $scales,
                $scales === 1 ? 'scale or mode' : 'scales and modes',
                $progs,
                $progs === 1 ? 'progression' : 'progressions',
                $tunings,
                $tunings === 1 ? 'built-in tuning' : 'built-in tunings'
            ),
        ];
    }

    private static function dateLabel(string $ymd): string
    {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $ymd, new DateTimeZone('UTC'));
        return $d === false ? $ymd : $d->format('j M Y');
    }
}
