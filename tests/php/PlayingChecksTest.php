<?php

declare(strict_types=1);

namespace Tests;

use App\Modules\Assessments\AssessmentCatalog;
use App\Modules\Assessments\PlayingChecks;
use PHPUnit\Framework\TestCase;
use ReflectionClassConstant;
use Tests\Support\SeedAssessments;

final class PlayingChecksTest extends TestCase
{
    public function testEverySkillHasAMeasurablePlayingCheck(): void
    {
        foreach (SeedAssessments::skills() as $code => $s) {
            $c = PlayingChecks::for($s);
            $this->assertNotEmpty($c['task'], $code);
            $this->assertNotEmpty($c['measures'], $code);
            $this->assertNotEmpty($c['checks'], $code);
            $ids = array_column($c['measures'], 'id');
            $this->assertSame(array_unique($ids), $ids, $code);
            foreach ($c['measures'] as $m) {
                $this->assertGreaterThan(0, $m['target'], $code);
                $this->assertMatchesRegularExpression('/^[a-z]+$/', $m['id']);
            }
            $text = implode(' ', array_merge($c['task'], $c['checks'], array_column($c['measures'], 'label')));
            $this->assertStringNotContainsStringIgnoringCase('todo', $text);
            $this->assertStringNotContainsStringIgnoringCase('lorem', $text);
        }
    }

    public function testSkillsWithoutAGeneratedTestHaveTheirOwnCheck(): void
    {
        $own = array_keys((new ReflectionClassConstant(PlayingChecks::class, 'BY_CODE'))->getValue());
        $skills = SeedAssessments::skills();
        foreach ($own as $code) {
            $this->assertArrayHasKey($code, $skills, "BY_CODE names a skill that does not exist: {$code}");
        }
        foreach ($skills as $code => $s) {
            if (in_array($s['kind'], ['technique', 'improvisation', 'style', 'fretboard', 'ear'], true)) {
                $this->assertContains($code, $own, "{$code} needs its own playing check");
            }
        }
    }

    public function testGrading(): void
    {
        $c = PlayingChecks::for(SeedAssessments::skills()['tech-bends']);
        $pass = PlayingChecks::grade($c, ['bends' => '10'], [0, 1]);
        $this->assertTrue($pass['passed']);
        $this->assertSame(100, $pass['score']);

        $short = PlayingChecks::grade($c, ['bends' => '5'], [0, 1]);
        $this->assertFalse($short['passed']);
        $this->assertSame(83, $short['score'], '(0.5 + 1 + 1) / 3');

        $unticked = PlayingChecks::grade($c, ['bends' => '12'], [0]);
        $this->assertFalse($unticked['passed']);
        $this->assertSame(66, $unticked['score']);

        $junk = PlayingChecks::grade($c, ['bends' => 'lots', 'other' => 5], [7, -1, '0', 0]);
        $this->assertSame(['bends' => 0], $junk['values']);
        $this->assertSame([0], $junk['ticked']);
        $this->assertFalse($junk['passed']);
    }

    public function testCatalogRows(): void
    {
        $skills = [];
        $id = 0;
        foreach (SeedAssessments::skills() as $s) {
            $skills[] = $s + ['id' => ++$id];
        }
        $rows = AssessmentCatalog::rows($skills);
        $this->assertCount(233, $rows);
        $codes = array_column($rows, 'code');
        $this->assertSame(array_unique($codes), $codes);
        $this->assertSame(['quiz' => 94, 'performance' => 135, 'ear' => 4], array_count_values(array_column($rows, 'kind')));
        foreach ($rows as $r) {
            $this->assertLessThanOrEqual(120, strlen($r['code']));
            $this->assertLessThanOrEqual(200, mb_strlen($r['title']));
            $this->assertSame($r['kind'] === 'performance', $r['is_applied']);
        }
        $this->assertContains('theory-chord-7#5', $codes);
        $this->assertContains('listen-ear-intervals', $codes);
        $this->assertContains('play-tech-bends', $codes);
    }
}
