<?php

declare(strict_types=1);

namespace Tests;

use App\Modules\Tutor\PracticeAnalysis;
use PHPUnit\Framework\TestCase;

final class PracticeAnalysisTest extends TestCase
{
    private const PILLARS = ['soloing' => 'Soloing', 'harmony' => 'Harmony', 'scales_modes' => 'Scales', 'fretboard' => 'Fretboard', 'ear' => 'Ear', 'styles' => 'Styles'];
    private const MWF = ['days_mask' => 0b0010101, 'sessions_per_day' => 3, 'session_minutes' => 30];

    /** @param array<string,mixed> $over @return array<string,mixed> */
    private static function build(array $over = []): array
    {
        $a = $over + ['today' => '2026-12-13', 'plan' => self::MWF, 'weeks' => [], 'first' => null, 'sessions' => [], 'skills' => [], 'items' => [], 'ear' => [], 'lessons' => []];
        return PracticeAnalysis::build($a['today'], $a['plan'], $a['weeks'], $a['first'], $a['sessions'], $a['skills'], $a['items'], $a['ear'], $a['lessons'], self::PILLARS);
    }

    private static function done(string $date, string $focus, int $slot = 1): array
    {
        return ['session_date' => $date, 'slot' => $slot, 'status' => 'done', 'focus' => $focus, 'key_root' => 'C', 'actual_minutes' => 30];
    }

    public function testThePeriodIsFourWeeksEndingThisWeek(): void
    {
        $this->assertSame('2026-11-16', PracticeAnalysis::periodStart('2026-12-13'));
        $this->assertSame('2026-11-23', PracticeAnalysis::periodStart('2026-12-14'));
    }

    public function testNoDataAsksForAPlanAndASession(): void
    {
        $a = self::build(['plan' => null]);
        $this->assertSame(0, $a['sessions_done']);
        $this->assertStringContainsString('Choose your practice days', $a['suggestions'][0]);
        $this->assertStringContainsString('no finished practice sessions', $a['suggestions'][1]);
    }

    public function testCountsSessionsAgainstThePlanFromTheFirstSessionOnAndNotAnUnfinishedToday(): void
    {
        $sessions = [self::done('2026-11-30', 'soloing'), self::done('2026-11-30', 'harmony', 2), self::done('2026-12-02', 'soloing'), self::done('2026-12-11', 'soloing')];
        // Today (Friday) is a plan day with nothing done yet: it is not counted as missed.
        $a = self::build(['today' => '2026-12-11', 'first' => '2026-11-30', 'sessions' => $sessions]);
        $this->assertSame(['2026-11-30', '2026-12-07'], array_column($a['weeks'], 'week_of'));
        $this->assertSame([9, 7], array_column($a['weeks'], 'sessions_planned_so_far'));
        $this->assertSame(4, $a['sessions_done']);
        $this->assertSame(25, $a['plan_kept_percent']);
        $this->assertStringContainsString('give a busy week its own days', $a['suggestions'][0], 'already on the fewest days');
    }

    public function testAWeekWithItsOwnDaysUsesThem(): void
    {
        $a = self::build(['first' => '2026-12-07', 'weeks' => ['2026-12-07' => 0], 'sessions' => []]);
        $this->assertSame(0, $a['weeks'][0]['sessions_planned_so_far'], 'a week off asks for nothing');
    }

    public function testResultsTrendsAndWhatToDoAboutThem(): void
    {
        $item = static fn (string $d, string $code, float $v, ?float $target, string $measure = 'bpm'): array => [
            'session_date' => $d, 'item_code' => $code, 'title' => $code, 'skill_code' => 's-' . $code, 'skill_name' => 'Skill ' . $code,
            'pillar' => 'soloing', 'measure' => $measure, 'target_value' => $target, 'result_value' => $v, 'completed' => true,
        ];
        $a = self::build(['first' => '2026-12-01', 'sessions' => [self::done('2026-12-02', 'soloing')], 'items' => [
            $item('2026-12-02', 'down', 90, 100), $item('2026-12-09', 'down', 80, 100),
            $item('2026-12-02', 'made', 70, 80), $item('2026-12-09', 'made', 82, 80),
            $item('2026-12-02', 'acc', 60, 90, 'accuracy'), $item('2026-12-09', 'acc', 61, 90, 'accuracy'),
        ]]);
        $t = array_column($a['exercise_trends'], null, 'exercise');
        $this->assertSame('falling', $t['down']['trend']);
        $this->assertTrue($t['made']['reached_target']);
        $this->assertSame('steady', $t['acc']['trend']);
        $s = implode("\n", $a['suggestions']);
        $this->assertStringContainsString('**down** went from 90 BPM to 80 BPM', $s);
        $this->assertStringContainsString('**made** reached its target (82 BPM, target 80 BPM)', $s);
        $this->assertStringContainsString('**acc**: best 61%, target 90% (steady)', $s);
    }

    public function testReviewsAssessmentsEarAndUnfinishedItems(): void
    {
        $skills = [
            ['code' => 'a', 'name' => 'Alpha', 'pillar' => 'soloing', 'kind' => 'concept', 'level' => 2, 'practice_count' => 6, 'last_practised_at' => null, 'next_review_at' => '2026-12-12'],
            ['code' => 'b', 'name' => 'Beta', 'pillar' => 'harmony', 'kind' => 'concept', 'level' => 1, 'practice_count' => 0, 'last_practised_at' => null, 'next_review_at' => null],
        ];
        $unfinished = static fn (bool $done): array => ['session_date' => '2026-12-09', 'item_code' => 'x', 'title' => 'X', 'skill_code' => 'b', 'skill_name' => 'Beta', 'pillar' => 'harmony', 'measure' => 'checklist', 'target_value' => null, 'result_value' => null, 'completed' => $done];
        $a = self::build(['skills' => $skills, 'first' => '2026-12-01', 'sessions' => [self::done('2026-12-09', 'soloing')],
            'items' => [$unfinished(false), $unfinished(false), $unfinished(true)],
            'ear' => [['exercise_type' => 'interval', 'item_key' => 'interval:m6:asc', 'answers' => 8, 'correct' => 4], ['exercise_type' => 'chord_quality', 'item_key' => 'quality:m7b5', 'answers' => 4, 'correct' => 0]],
        ]);
        $s = implode("\n", $a['suggestions']);
        $this->assertStringContainsString('1 skill is due for review: [Alpha](/skills/a)', $s);
        $this->assertStringContainsString('You have practised [Alpha](/skills/a) 6 times at Practising', $s);
        $this->assertSame([['item' => 'minor 6th (ascending)', 'answers' => 8, 'correct_percent' => 50]], $a['ear_training'], 'fewer than 5 answers are not judged');
        $this->assertStringContainsString('Items for [Beta](/skills/b) were left unfinished 2 of 3 times', $s);
        $this->assertSame(1, $a['introduced_not_practised']);
        $this->assertSame(['Soloing' => 1], array_column(array_filter($a['levels'], static fn (array $l): bool => isset($l['Practising'])), 'Practising', 'pillar'));
    }
}
