<?php

declare(strict_types=1);

namespace Tests;

use App\Modules\Dashboard\DashboardService;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeDashboardRepository;
use Tests\Support\FakeLibraryRepository;

final class DashboardServiceTest extends TestCase
{
    private FakeLibraryRepository $library;

    protected function setUp(): void
    {
        $this->library = new FakeLibraryRepository();
    }

    private const USER = ['id' => 7, 'display_name' => 'Alex', 'timezone' => 'Africa/Kigali'];

    private function build(FakeDashboardRepository $repo, array $user = self::USER, string $now = '2026-12-11 10:00:00'): array
    {
        return (new DashboardService($repo, $this->library))->build($user, new DateTimeImmutable($now, new DateTimeZone('UTC')));
    }

    public function testEveryEmptyStateAppearsWithAnEmptyRepository(): void
    {
        $repo = new FakeDashboardRepository();
        $repo->pillars = [['id' => 1, 'code' => 'soloing', 'name' => 'Soloing', 'priority' => 1]];
        $d = $this->build($repo);

        $this->assertSame(
            'No practice logged yet. Choose your practice days on the Practice page to get a daily plan.',
            $d['practice']['emptyMessage']
        );
        $this->assertSame('No skills defined for this pillar yet.', $d['pillars'][0]['skillsMessage']);
        $this->assertSame(
            'No lessons published for this pillar yet.',
            $d['pillars'][0]['lessonsMessage']
        );
        $this->assertSame('No lessons published yet.', $d['continue']['emptyMessage']);
        $this->assertSame(
            'No reviews due. Skills come up for review 30 days after they are mastered.',
            $d['reviews']['emptyMessage']
        );
        $this->assertSame('No assessments taken yet.', $d['assessments']['emptyMessage']);
        $this->assertSame('No ear-training answers in the last 30 days.', $d['ear']['emptyMessage']);
    }

    public function testPillarsAreOrderedByPriority(): void
    {
        $repo = new FakeDashboardRepository();
        $repo->pillars = [
            ['id' => 1, 'code' => 'harmony', 'name' => 'Harmony', 'priority' => 2],
            ['id' => 2, 'code' => 'soloing', 'name' => 'Soloing', 'priority' => 1],
            ['id' => 5, 'code' => 'styles', 'name' => 'Styles', 'priority' => 6],
            ['id' => 3, 'code' => 'scales', 'name' => 'Scales', 'priority' => 3],
        ];
        $names = array_column($this->build($repo)['pillars'], 'name');
        $this->assertSame(['Soloing', 'Harmony', 'Scales', 'Styles'], $names);
    }

    public function testLevelCountsBarAndProficientTotals(): void
    {
        $repo = new FakeDashboardRepository();
        $repo->pillars = [['id' => 1, 'code' => 'h', 'name' => 'H', 'priority' => 1]];
        // Skills with no user_skills row arrive from the query as level 0.
        $repo->skillLevelCounts = [
            ['pillar_id' => 1, 'level' => 0, 'n' => 6],
            ['pillar_id' => 1, 'level' => 3, 'n' => 3],
            ['pillar_id' => 1, 'level' => 4, 'n' => 1],
        ];
        $p = $this->build($repo)['pillars'][0];

        $this->assertSame(10, $p['skillTotal']);
        $this->assertSame(4, $p['proficientPlus']);
        $this->assertNull($p['skillsMessage']);
        $counts = array_column($p['levels'], 'count', 'level');
        $this->assertSame([0 => 6, 1 => 0, 2 => 0, 3 => 3, 4 => 1], $counts);
        $labels = array_column($p['levels'], 'label');
        $this->assertSame(['Not started', 'Introduced', 'Practising', 'Proficient', 'Mastered'], $labels);

        // Segments are contiguous and fill the bar.
        $end = 0.0;
        foreach ($p['levels'] as $lv) {
            $this->assertEqualsWithDelta($end, (float) $lv['x'], 0.011);
            $end += (float) $lv['width'];
        }
        $this->assertEqualsWithDelta(100.0, $end, 0.05);
    }

    public function testPillarWithoutSkillsDoesNotDivideByZero(): void
    {
        $repo = new FakeDashboardRepository();
        $repo->pillars = [['id' => 5, 'code' => 'styles', 'name' => 'Styles', 'priority' => 6]];
        $p = $this->build($repo)['pillars'][0];

        $this->assertSame(0, $p['skillTotal']);
        $this->assertSame('No skills defined for this pillar yet.', $p['skillsMessage']);
        foreach ($p['levels'] as $lv) {
            $this->assertSame('0.00', $lv['width']);
        }
    }

    public function testLessonCountsPerPillar(): void
    {
        $repo = new FakeDashboardRepository();
        $repo->pillars = [
            ['id' => 1, 'code' => 'a', 'name' => 'A', 'priority' => 1],
            ['id' => 2, 'code' => 'b', 'name' => 'B', 'priority' => 2],
        ];
        $repo->published = [['pillar_id' => 1, 'n' => 4]];
        $repo->completed = [['pillar_id' => 1, 'n' => 1]];
        $d = $this->build($repo);

        $this->assertSame(4, $d['pillars'][0]['lessonsPublished']);
        $this->assertSame(1, $d['pillars'][0]['lessonsCompleted']);
        $this->assertNull($d['pillars'][0]['lessonsMessage']);
        $this->assertNotNull($d['pillars'][1]['lessonsMessage']);
        // Lessons are published somewhere, so the empty state changes wording.
        $this->assertSame('No lesson in progress.', $d['continue']['emptyMessage']);
    }

    public function testSectionBitCounts(): void
    {
        $this->assertSame(0, DashboardService::sectionsDone(0));
        $this->assertSame(1, DashboardService::sectionsDone(1));
        $this->assertSame(2, DashboardService::sectionsDone(5));
        $this->assertSame(8, DashboardService::sectionsDone(255));
    }

    public function testContinueLearningShowsSectionCounts(): void
    {
        $repo = new FakeDashboardRepository();
        $repo->inProgress = [
            ['title' => 'A', 'sections_done' => 0, 'first_opened_at' => '2026-12-01 10:00:00'],
            ['title' => 'B', 'sections_done' => 1, 'first_opened_at' => '2026-12-01 10:00:00'],
            ['title' => 'C', 'sections_done' => 255, 'first_opened_at' => '2026-12-01 10:00:00'],
        ];
        $items = $this->build($repo)['continue']['items'];
        $this->assertSame([0, 1, 8], array_column($items, 'sectionsDone'));
    }

    public function testPracticeStreakAndWeekUseTheUsersLocalDate(): void
    {
        $repo = new FakeDashboardRepository();
        // 23:30 UTC on 11 Dec is already 12 Dec at 01:30 in Kigali (UTC+2).
        $repo->practiceDays = ['2026-12-12', '2026-12-11', '2026-12-10', '2026-12-08'];
        $repo->totals = ['sessions' => 3, 'minutes' => 120];
        $d = $this->build($repo, self::USER, '2026-12-11 23:30:00');

        $this->assertSame('Saturday 12 December 2026', $d['today']);
        $this->assertSame('2026-12-06', $repo->args['from']);
        $this->assertSame('2026-12-12', $repo->args['to']);
        $this->assertSame('2025-11-07', $repo->args['since']);
        $this->assertSame('2026-12-12', $repo->args['reviewsToday']);
        $this->assertSame('2026-11-11 23:30:00', $repo->args['earSince']);
        $this->assertFalse($d['practice']['empty']);
        $this->assertNull($d['practice']['emptyMessage']);
        $this->assertSame(3, $d['practice']['streak']);
        $this->assertSame(3, $d['practice']['sessions7']);
        $this->assertSame(120, $d['practice']['minutes7']);
    }

    public function testWithAPlanTheStreakCountsPlannedDaysOnly(): void
    {
        $repo = new FakeDashboardRepository();
        // Plan: Monday, Wednesday, Friday. Practised Mon 7, Wed 9, Fri 11; Saturday 12 is a rest day.
        $repo->plan = ['days_mask' => 0b0010101, 'created_at' => '2026-12-01 08:00:00'];
        $repo->practiceDays = ['2026-12-11', '2026-12-09', '2026-12-07'];
        $repo->totals = ['sessions' => 9, 'minutes' => 270];
        $d = $this->build($repo, self::USER, '2026-12-12 10:00:00');
        $this->assertSame(3, $d['practice']['streak'], 'rest days do not break it');
        $this->assertTrue($d['practice']['streakByPlan']);

        $repo->practiceDays = [];
        $repo->totals = ['sessions' => 0, 'minutes' => 0];
        $d = $this->build($repo, self::USER, '2026-12-12 10:00:00');
        $this->assertSame("No practice logged yet. Today's plan is on the Practice page.", $d['practice']['emptyMessage']);
    }

    public function testUnknownTimezoneFallsBackToKigali(): void
    {
        $repo = new FakeDashboardRepository();
        $d = $this->build($repo, ['id' => 1, 'display_name' => 'A', 'timezone' => 'Mars/Olympus'], '2026-12-11 23:30:00');
        $this->assertSame('Saturday 12 December 2026', $d['today']);
    }

    public function testReviewsAndAssessmentsAreFormattedInTheUsersTimezone(): void
    {
        $repo = new FakeDashboardRepository();
        $repo->reviews = [['name' => 'Dm7 voicings', 'next_review_at' => '2026-12-09']];
        $repo->assessments = [
            ['title' => 'Chord quiz', 'score' => 90, 'passed' => 1, 'finished_at' => '2026-12-10 23:30:00'],
            ['title' => 'Tempo check', 'score' => null, 'passed' => 0, 'finished_at' => '2026-12-01 08:00:00'],
        ];
        $d = $this->build($repo);

        $this->assertSame('9 Dec 2026', $d['reviews']['items'][0]['due']);
        $this->assertNull($d['reviews']['emptyMessage']);
        $this->assertSame('11 Dec 2026', $d['assessments']['items'][0]['date']);
        $this->assertTrue($d['assessments']['items'][0]['passed']);
        $this->assertNull($d['assessments']['items'][1]['score']);
        $this->assertFalse($d['assessments']['items'][1]['passed']);
    }

    public function testEarTrainingAccuracyLabelsAndOrder(): void
    {
        $repo = new FakeDashboardRepository();
        $repo->ear = [
            ['exercise_type' => 'sing_check', 'answered' => 4, 'correct' => 4],
            ['exercise_type' => 'interval', 'answered' => 9, 'correct' => '7'],
            ['exercise_type' => 'melody_note', 'answered' => 3, 'correct' => null],
        ];
        $rows = $this->build($repo)['ear']['rows'];

        $this->assertSame(['Intervals', 'Melody notes', 'Singing checks'], array_column($rows, 'label'));
        $this->assertSame(78, $rows[0]['percent']);
        $this->assertSame(0, $rows[1]['percent']);
        $this->assertSame(100, $rows[2]['percent']);
    }

    public function testLibrarySummaryUsesWhatTheQueryReturns(): void
    {
        $repo = new FakeDashboardRepository();
        $repo->reference = ['chord_types' => '33', 'scale_types' => '28', 'progressions' => '15', 'tunings' => '5'];
        $this->assertSame(
            '33 chord types, 28 scales and modes, 15 progressions, 5 built-in tunings.',
            $this->build($repo)['library']['summary']
        );

        $repo->reference = ['chord_types' => 1, 'scale_types' => 1, 'progressions' => 1, 'tunings' => 1];
        $this->assertSame(
            '1 chord type, 1 scale or mode, 1 progression, 1 built-in tuning.',
            $this->build($repo)['library']['summary']
        );
    }

    /** @param array<int,array{id:int,code:string,name:string,priority:int}> $pillars */
    private function nextUpSetup(array $pillars, array $skills, array $levels): FakeDashboardRepository
    {
        $repo = new FakeDashboardRepository();
        $repo->pillars = $pillars;
        $this->library->pillars = $pillars;
        $this->library->skills = $skills;
        $this->library->levels = $levels;
        // The dashboard repository reports how many skills each pillar has at each level.
        $byPillar = [];
        foreach ($skills as $sk) {
            $lvl = $levels[$sk['code']] ?? 0;
            $byPillar[$sk['pillar_id']][$lvl] = ($byPillar[$sk['pillar_id']][$lvl] ?? 0) + 1;
        }
        foreach ($byPillar as $pid => $counts) {
            foreach ($counts as $lvl => $n) {
                $repo->skillLevelCounts[] = ['pillar_id' => $pid, 'level' => $lvl, 'n' => $n];
            }
        }
        return $repo;
    }

    private function sk(int $id, string $code, int $pillar, int $sort, string $kind = 'improvisation'): array
    {
        return ['id' => $id, 'code' => $code, 'name' => 'Skill ' . $code, 'kind' => $kind, 'pillar_id' => $pillar, 'sort_order' => $sort];
    }

    private const TOP = ['id' => 2, 'code' => 'soloing', 'name' => 'Soloing', 'priority' => 1];
    private const SECOND = ['id' => 1, 'code' => 'harmony', 'name' => 'Harmony', 'priority' => 2];

    public function testNextUpIsTheFirstSkillByOrderBelowProficientInTheTopPillar(): void
    {
        $repo = $this->nextUpSetup(
            [self::SECOND, self::TOP],
            [$this->sk(1, 'c', 2, 30), $this->sk(2, 'a', 2, 10), $this->sk(3, 'b', 2, 20), $this->sk(4, 'h', 1, 1)],
            ['a' => 4, 'b' => 3, 'c' => 1]
        );
        $n = $this->build($repo)['nextUp'];

        $this->assertSame('Next up in your top pillar', $n['heading']);
        $this->assertSame('Skill c', $n['skill']['name']);
        $this->assertSame('/skills/c', $n['skill']['href']);
        $this->assertSame('Introduced', $n['skill']['levelLabel']);
        $this->assertSame('Practising', $n['skill']['nextLabel']);
        $this->assertSame('3 or more practice items on 2 or more different days.', $n['skill']['nextRule']);
        $this->assertSame('Soloing', $n['pillarName']);
        $this->assertNull($n['message']);
    }

    public function testNextUpForANotStartedSkillShowsTheIntroducedRule(): void
    {
        $repo = $this->nextUpSetup([self::TOP], [$this->sk(1, 'a', 2, 10)], []);
        $n = $this->build($repo)['nextUp'];
        $this->assertSame('Not started', $n['skill']['levelLabel']);
        $this->assertSame('Introduced', $n['skill']['nextLabel']);
        $this->assertSame('Complete a lesson for the skill, with its self-assessment.', $n['skill']['nextRule']);
    }

    public function testNextUpLinkEncodesCodesWithAHash(): void
    {
        $repo = $this->nextUpSetup([self::SECOND], [$this->sk(1, 'chord-7#5', 1, 10, 'chord')], []);
        $this->assertSame('/skills/chord-7%235', $this->build($repo)['nextUp']['skill']['href']);
    }

    public function testNextUpSaysSoWhenEverySkillIsProficientOrAbove(): void
    {
        $repo = $this->nextUpSetup(
            [self::TOP, self::SECOND],
            [$this->sk(1, 'a', 2, 10), $this->sk(2, 'b', 2, 20), $this->sk(3, 'h', 1, 1)],
            ['a' => 3, 'b' => 4]
        );
        $n = $this->build($repo)['nextUp'];
        $this->assertNull($n['skill']);
        $this->assertSame('Every skill in Soloing is at Proficient or above.', $n['message']);
    }

    public function testNextUpSkipsATopPillarThatHasNoSkills(): void
    {
        $repo = $this->nextUpSetup([self::TOP, self::SECOND], [$this->sk(1, 'h', 1, 5, 'chord')], []);
        $n = $this->build($repo)['nextUp'];
        $this->assertSame('Harmony', $n['pillarName']);
        $this->assertSame('Skill h', $n['skill']['name']);
    }

    public function testNextUpWithNoSkillsAnywhere(): void
    {
        $repo = $this->nextUpSetup([self::TOP, self::SECOND], [], []);
        $n = $this->build($repo)['nextUp'];
        $this->assertNull($n['skill']);
        $this->assertSame('No skills are defined yet.', $n['message']);
    }

    public function testNextUpBreaksSortOrderTiesByKindOrderThenCode(): void
    {
        $repo = $this->nextUpSetup(
            [self::SECOND],
            [$this->sk(1, 'chord-x', 1, 10, 'chord'), $this->sk(2, 'solo-x', 1, 10, 'improvisation'), $this->sk(3, 'arp-x', 1, 10, 'arpeggio')],
            []
        );
        $this->assertSame('solo-x', basename($this->build($repo)['nextUp']['skill']['href']));
    }

    public function testHeroStatsTotalAcrossAllPillars(): void
    {
        $repo = new FakeDashboardRepository();
        $repo->pillars = [self::TOP, self::SECOND];
        $repo->skillLevelCounts = [
            ['pillar_id' => 2, 'level' => 0, 'n' => 4], ['pillar_id' => 2, 'level' => 3, 'n' => 1],
            ['pillar_id' => 1, 'level' => 4, 'n' => 2], ['pillar_id' => 1, 'level' => 1, 'n' => 3],
        ];
        $repo->practiceDays = ['2026-12-11', '2026-12-10'];
        $repo->totals = ['sessions' => 2, 'minutes' => 75];
        $stats = $this->build($repo)['stats'];
        $this->assertSame(3, $stats['proficient']);
        $this->assertSame(10, $stats['skillsTotal']);
        $this->assertSame(75, $stats['minutes7']);
        $this->assertSame(2, $stats['streak']);
    }

    public function testHeroStatsAreHonestZerosWhenThereIsNothing(): void
    {
        $stats = $this->build(new FakeDashboardRepository())['stats'];
        $this->assertSame(['streak' => 0, 'minutes7' => 0, 'proficient' => 0, 'skillsTotal' => 0], $stats);
    }

    public function testPillarCardsCarryLinkPriorityAndRing(): void
    {
        $repo = new FakeDashboardRepository();
        $repo->pillars = [self::SECOND, self::TOP, ['id' => 6, 'code' => 'scales_modes', 'name' => 'Scales', 'priority' => 3]];
        $repo->skillLevelCounts = [['pillar_id' => 2, 'level' => 2, 'n' => 2], ['pillar_id' => 6, 'level' => 4, 'n' => 1]];
        $p = $this->build($repo)['pillars'];

        $this->assertSame(['soloing', 'harmony', 'scales_modes'], array_column($p, 'code'));
        $this->assertSame(['/pillars/soloing', '/pillars/harmony', '/pillars/scales_modes'], array_column($p, 'href'));
        $this->assertSame([1, 2, 3], array_column($p, 'priority'));
        $this->assertSame([50, 0, 100], array_column($p, 'ringPercent'), 'a pillar with no skills has a ring of 0, not a division by zero');
    }

    public function testLibraryLinksPointAtTheRightGroupsAndTuningsHaveNone(): void
    {
        $lib = $this->build(new FakeDashboardRepository())['library'];
        $this->assertSame('/pillars/harmony#chord', $lib['chordHref']);
        $this->assertSame('/pillars/scales_modes#scale', $lib['scaleHref']);
        $this->assertSame('/pillars/harmony#progression', $lib['progressionHref']);
        $this->assertArrayNotHasKey('tuningHref', $lib);
    }
}
