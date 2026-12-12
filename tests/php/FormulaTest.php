<?php

declare(strict_types=1);

namespace Tests;

use App\Theory\Formula;
use App\Theory\Interval;
use App\Theory\StepPattern;
use App\Theory\ToneRole;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\SeedReader;
use UnexpectedValueException;

final class FormulaTest extends TestCase
{
    private function role(string $token, string $formula): string
    {
        return ToneRole::for(Interval::parse($token), Formula::parse($formula))->value;
    }

    public function testToneRolesByDegree(): void
    {
        $f = '1 b3 5 b7 9 11 13';
        $this->assertSame('root', $this->role('1', $f));
        $this->assertSame('third', $this->role('b3', $f));
        $this->assertSame('fifth', $this->role('5', $f));
        $this->assertSame('seventh', $this->role('b7', $f));
        $this->assertSame('extension', $this->role('9', $f));
        $this->assertSame('extension', $this->role('11', $f));
        $this->assertSame('extension', $this->role('13', $f));
        $this->assertSame('sixth', $this->role('6', '1 3 5 6'));
        $this->assertSame('fifth', $this->role('b5', '1 b3 b5'));
        $this->assertSame('fifth', $this->role('#5', '1 3 #5'));
    }

    public function testTwoAndFourAreSuspensionsOnlyWithoutAThird(): void
    {
        $this->assertSame('suspension', $this->role('2', '1 2 5'));
        $this->assertSame('suspension', $this->role('4', '1 4 5'));
        $this->assertSame('suspension', $this->role('4', '1 4 5 b7'));
        $this->assertSame('colour', $this->role('4', '1 b3 4 5 b7'));
        $this->assertSame('colour', $this->role('2', '1 2 3 5'));
        $this->assertSame('colour', $this->role('4', '1 2 3 4 5 6 7'));
    }

    public function testDescribeGivesChipData(): void
    {
        $chips = Formula::describe('1 b3 5 b7');
        $this->assertSame(['1', 'b3', '5', 'b7'], array_column($chips, 'token'));
        $this->assertSame(['Root', 'minor 3rd', 'perfect 5th', 'minor 7th'], array_column($chips, 'name'));
        $this->assertSame([0, 3, 7, 10], array_column($chips, 'semitones'));
        $this->assertSame(['root', 'third', 'fifth', 'seventh'], array_column($chips, 'role'));
    }

    public function testEmptyFormulaAndBadTokenThrow(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Formula::parse('  ');
    }

    public function testBadTokenInFormulaThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Formula::parse('1 3 x');
    }

    /** @return array<string,array{string,string}> */
    public static function knownPatterns(): array
    {
        return [
            'major' => ['major', 'W W H W W W H'],
            'dorian' => ['dorian', 'W H W W W H W'],
            'lydian' => ['lydian', 'W W W H W W H'],
            'altered' => ['altered', 'H W H W W W W'],
            'harmonic minor' => ['harmonic_minor', 'W H W W H W+H H'],
            'major pentatonic' => ['major_pentatonic', 'W W W+H W W+H'],
            'minor blues' => ['minor_blues', 'W+H W H H W+H W'],
            'diminished whole-half' => ['dim_whole_half', 'W H W H W H W H'],
            'whole tone' => ['whole_tone', 'W W W W W W'],
        ];
    }

    #[DataProvider("knownPatterns")]
    public function testKnownStepPatternsFromTheSeed(string $code, string $expected): void
    {
        $scales = SeedReader::scaleTypes();
        $this->assertArrayHasKey($code, $scales);
        $this->assertSame($expected, implode(' ', StepPattern::names($scales[$code]['formula'])));
    }

    public function testGapsAddUpToAnOctave(): void
    {
        $this->assertSame([2, 2, 1, 2, 2, 2, 1], StepPattern::gaps('1 2 3 4 5 6 7'));
        $this->assertSame(12, array_sum(StepPattern::gaps('1 b3 4 b5 5 b7')));
    }

    public function testGapsOtherThanOneTwoAndThreeAreNamedInSemitones(): void
    {
        $this->assertSame(['7 st', '5 st'], StepPattern::names('1 5'));
        $this->assertSame(['4 st', 'W+H', '5 st'], StepPattern::names('1 3 5'));
    }

    /** @return array<string,array{string}> */
    public static function brokenPatterns(): array
    {
        return [
            'repeated pitch' => ['1 3 3'],
            'descending' => ['1 5 3'],
            'does not start at the root' => ['2 3 5'],
            'reaches past the octave' => ['1 9'],
            'single tone at the octave' => ['1 8'],
        ];
    }

    #[DataProvider("brokenPatterns")]
    public function testBrokenPatternsThrow(string $formula): void
    {
        $this->expectException(UnexpectedValueException::class);
        StepPattern::gaps($formula);
    }
}
