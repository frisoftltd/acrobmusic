<?php

declare(strict_types=1);

namespace App\Modules\Dashboard;

use App\Modules\Progress\MasteryLevel;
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

    public function __construct(private readonly DashboardRepository $repo)
    {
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

        return [
            'welcome' => (string) $user['display_name'],
            'today' => $nowLocal->format('l j F Y'),
            'practice' => $this->practice($uid, $today),
            'pillars' => $this->pillars($uid, $published),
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
    private function practice(int $uid, string $today): array
    {
        $since = (new DateTimeImmutable($today, new DateTimeZone('UTC')))->modify('-400 days')->format('Y-m-d');
        $from = (new DateTimeImmutable($today, new DateTimeZone('UTC')))->modify('-6 days')->format('Y-m-d');
        // Days outside the 400-day window are not read, so "no practice" means none in that window.
        $days = $this->repo->practiceDays($uid, $since);
        $totals = $this->repo->practiceTotals($uid, $from, $today);
        $none = $days === [] && $totals['sessions'] === 0;
        return [
            'empty' => $none,
            'emptyMessage' => $none
                ? 'No practice logged yet. Practice sessions arrive with practice tracking (build step 7).'
                : null,
            'streak' => Streak::current($days, $today),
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
            $total = array_sum($counts);

            $bar = [];
            $x = 0.0;
            foreach (MasteryLevel::cases() as $level) {
                $n = $counts[$level->value] ?? 0;
                $width = $total > 0 ? $n / $total * 100 : 0.0;
                $bar[] = [
                    'level' => $level->value,
                    'label' => $level->label(),
                    'count' => $n,
                    'x' => sprintf('%.2F', $x),
                    'width' => sprintf('%.2F', $width),
                ];
                $x += $width;
            }

            $pub = $published[$id] ?? 0;
            $out[] = [
                'id' => $id,
                'name' => (string) $p['name'],
                'skillTotal' => $total,
                'levels' => $bar,
                'proficientPlus' => ($counts[MasteryLevel::Proficient->value] ?? 0) + ($counts[MasteryLevel::Mastered->value] ?? 0),
                'skillsMessage' => $total === 0 ? 'No skills defined for this pillar yet.' : null,
                'lessonsPublished' => $pub,
                'lessonsCompleted' => $completed[$id] ?? 0,
                'lessonsMessage' => $pub === 0
                    ? 'No lessons published yet. Lessons arrive with the lesson engine (build step 6).'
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
            $items[] = ['title' => (string) $r['title'], 'sectionsDone' => self::sectionsDone((int) $r['sections_done'])];
        }
        return [
            'items' => $items,
            'emptyMessage' => $items !== [] ? null
                : ($anyPublished ? 'No lesson in progress.' : 'No lessons published yet (build step 6).'),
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
