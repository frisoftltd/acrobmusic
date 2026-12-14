<?php

declare(strict_types=1);

namespace Tests;

use App\Modules\Progress\MasteryRules;
use PHPUnit\Framework\TestCase;

/** How assessment results move a skill to Proficient and Mastered (MasteryRules::afterAssessments). */
final class AssessmentMasteryTest extends TestCase
{
    private static function a(string $at, bool $passed, bool $applied = false): array
    {
        return ['at' => $at, 'passed' => $passed, 'applied' => $applied];
    }

    public function testNoAttemptsKeepTheBaseLevel(): void
    {
        $r = MasteryRules::afterAssessments(2, []);
        $this->assertSame(2, $r['level']);
        $this->assertNull($r['first_passed_at']);
    }

    public function testAFailOnlyChangesNothing(): void
    {
        $this->assertSame(1, MasteryRules::afterAssessments(1, [self::a('2026-12-01 10:00:00', false)])['level']);
    }

    public function testOnePassMakesProficientFromAnyLevel(): void
    {
        foreach ([0, 1, 2] as $base) {
            $r = MasteryRules::afterAssessments($base, [self::a('2026-12-01 10:00:00', true)]);
            $this->assertSame(3, $r['level']);
            $this->assertSame('2026-12-01 10:00:00', $r['first_passed_at']);
            $this->assertNull($r['mastered_at']);
            $this->assertNull($r['next_review_at']);
        }
    }

    public function testTwoTheoryPassesAreNotEnoughForMastered(): void
    {
        $r = MasteryRules::afterAssessments(2, [self::a('2026-12-01 10:00:00', true), self::a('2026-12-20 10:00:00', true)]);
        $this->assertSame(3, $r['level'], 'one of the two passes must be a playing check');
    }

    public function testAPlayingCheckSevenDaysLaterMakesMastered(): void
    {
        $r = MasteryRules::afterAssessments(2, [self::a('2026-12-01 10:00:00', true), self::a('2026-12-08 10:00:00', true, true)]);
        $this->assertSame(4, $r['level']);
        $this->assertSame('2026-12-08 10:00:00', $r['mastered_at']);
        $this->assertSame('2027-01-07', $r['next_review_at'], '30 days after mastering');
    }

    public function testTheGapMustBeSevenFullDays(): void
    {
        $r = MasteryRules::afterAssessments(2, [self::a('2026-12-01 10:00:00', true, true), self::a('2026-12-08 09:59:59', true)]);
        $this->assertSame(3, $r['level']);
        $r = MasteryRules::afterAssessments(2, [self::a('2026-12-01 10:00:00', true, true), self::a('2026-12-08 10:00:00', true)]);
        $this->assertSame(4, $r['level'], 'the applied pass may come first');
    }

    public function testPassesWhileMasteredMoveTheReviewOn(): void
    {
        $r = MasteryRules::afterAssessments(4, [
            self::a('2026-12-01 10:00:00', true), self::a('2026-12-08 10:00:00', true, true), self::a('2027-01-10 18:00:00', true),
        ]);
        $this->assertSame(4, $r['level']);
        $this->assertSame('2027-02-09', $r['next_review_at']);
        $this->assertSame('2026-12-08 10:00:00', $r['mastered_at']);
    }

    public function testAFailedReviewDropsToProficientAndNeedsTwoNewPasses(): void
    {
        $history = [
            self::a('2026-12-01 10:00:00', true), self::a('2026-12-08 10:00:00', true, true), self::a('2027-01-10 18:00:00', false),
        ];
        $r = MasteryRules::afterAssessments(4, $history);
        $this->assertSame(3, $r['level']);
        $this->assertNull($r['mastered_at']);
        $this->assertNull($r['next_review_at']);

        $history[] = self::a('2027-01-11 18:00:00', true, true);
        $this->assertSame(3, MasteryRules::afterAssessments(4, $history)['level'], 'the passes before the failed review do not count again');
        $history[] = self::a('2027-01-18 18:00:00', true);
        $this->assertSame(4, MasteryRules::afterAssessments(4, $history)['level']);
    }

    public function testAFailWhileProficientDoesNotDropIt(): void
    {
        $r = MasteryRules::afterAssessments(3, [self::a('2026-12-01 10:00:00', true), self::a('2026-12-02 10:00:00', false)]);
        $this->assertSame(3, $r['level']);
    }

    public function testNextStep(): void
    {
        $this->assertSame(['kind' => 'proficient', 'after' => null], MasteryRules::nextStep(2, [], '2026-12-14'));
        $this->assertSame(['kind' => 'applied', 'after' => '2026-12-08'], MasteryRules::nextStep(3, [self::a('2026-12-01 10:00:00', true)], '2026-12-14'));
        $this->assertSame(['kind' => 'mastered', 'after' => '2026-12-08'], MasteryRules::nextStep(3, [self::a('2026-12-01 10:00:00', true, true)], '2026-12-14'));
        $mastered = [self::a('2026-12-01 10:00:00', true), self::a('2026-12-08 10:00:00', true, true)];
        $this->assertSame(['kind' => 'none', 'after' => null], MasteryRules::nextStep(4, $mastered, '2026-12-14'));
        $this->assertSame(['kind' => 'review', 'after' => null], MasteryRules::nextStep(4, $mastered, '2027-01-07'));
        $mastered[] = self::a('2027-01-10 18:00:00', false);
        $this->assertSame(['kind' => 'mastered', 'after' => null], MasteryRules::nextStep(3, $mastered, '2027-01-11'), 'after a failed review two new passes are needed');
    }
}
