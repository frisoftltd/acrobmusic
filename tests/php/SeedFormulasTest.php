<?php

declare(strict_types=1);

namespace Tests;

use App\Theory\Formula;
use App\Theory\Interval;
use App\Theory\Roman;
use App\Theory\StepPattern;
use PHPUnit\Framework\TestCase;
use Tests\Support\SeedReader;

/** Runs the theory helpers over every formula that database/seed_reference.sql holds. */
final class SeedFormulasTest extends TestCase
{
    public function testTheSeedParsesToTheExpectedCounts(): void
    {
        $this->assertCount(33, SeedReader::chordTypes());
        $this->assertCount(28, SeedReader::scaleTypes());
        $this->assertCount(15, SeedReader::progressions());
    }

    public function testEveryChordFormulaAndEssentialToneParses(): void
    {
        foreach (SeedReader::chordTypes() as $code => $chord) {
            $tokens = array_map(static fn (Interval $i): string => $i->token(), Formula::parse($chord['formula']));
            $this->assertSame($tokens[0], '1', "chord {$code} starts on the root");
            foreach (Formula::parse($chord['essential']) as $essential) {
                $this->assertContains($essential->token(), $tokens, "chord {$code}: essential tone is in the formula");
            }
            foreach (Formula::describe($chord['formula']) as $chip) {
                $this->assertNotSame('', $chip['name'], "chord {$code}");
            }
        }
    }

    public function testEveryScaleFormulaParsesAndItsStepsAddUpToTwelve(): void
    {
        foreach (SeedReader::scaleTypes() as $code => $scale) {
            $gaps = StepPattern::gaps($scale['formula']);
            $this->assertSame(12, array_sum($gaps), "scale {$code}");
            $this->assertCount(count(Formula::parse($scale['formula'])), $gaps, "scale {$code}: one step per tone");
        }
    }

    public function testEveryProgressionStepIsUsable(): void
    {
        $chords = SeedReader::chordTypes();
        foreach (SeedReader::progressions() as $code => $progression) {
            $this->assertNotSame([], $progression['steps'], $code);
            foreach ($progression['steps'] as $i => $step) {
                $this->assertArrayHasKey($step['q'], $chords, "{$code} step {$i}: chord type exists");
                $this->assertContains($step['beats'], [2, 4, 8, 16], "{$code} step {$i}: beats the chips support");
                $this->assertNotSame('', Roman::numeral($step['deg'], $chords[$step['q']]['formula']), "{$code} step {$i}");
            }
            $beats = array_sum(array_column($progression['steps'], 'beats'));
            $this->assertSame(0, $beats % 4, "{$code}: whole bars of 4/4");
        }
    }

    public function testModesPointAtAParentThatExists(): void
    {
        $byId = [];
        foreach (SeedReader::scaleTypes() as $s) {
            $byId[$s['id']] = $s;
        }
        foreach ($byId as $s) {
            if ($s['parent'] !== null) {
                $this->assertArrayHasKey($s['parent'], $byId, $s['code']);
                $this->assertNotNull($s['modeDegree'], $s['code']);
            }
        }
    }
}
