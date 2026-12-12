<?php

declare(strict_types=1);

namespace Tests;

use App\Theory\Interval;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class IntervalTest extends TestCase
{
    /** @return array<string,array{string,int}> */
    public static function semitoneCases(): array
    {
        return [
            'root' => ['1', 0], 'b2' => ['b2', 1], '2' => ['2', 2], '#2' => ['#2', 3],
            'b3' => ['b3', 3], '3' => ['3', 4], '4' => ['4', 5], '#4' => ['#4', 6],
            'b5' => ['b5', 6], '5' => ['5', 7], '#5' => ['#5', 8], 'b6' => ['b6', 8],
            '6' => ['6', 9], 'bb7' => ['bb7', 9], 'b7' => ['b7', 10], '7' => ['7', 11],
            '8' => ['8', 12], 'b9' => ['b9', 13], '9' => ['9', 14], '#9' => ['#9', 15],
            '10' => ['10', 16], '11' => ['11', 17], '#11' => ['#11', 18], '12' => ['12', 19],
            'b13' => ['b13', 20], '13' => ['13', 21], '##4' => ['##4', 7], 'bb3' => ['bb3', 2],
        ];
    }

    #[DataProvider('semitoneCases')]
    public function testSemitones(string $token, int $expected): void
    {
        $this->assertSame($expected, Interval::parse($token)->semitones());
    }

    /** @return array<string,array{string,string}> */
    public static function nameCases(): array
    {
        return [
            'root' => ['1', 'Root'], 'b2' => ['b2', 'minor 2nd'], '2' => ['2', 'major 2nd'],
            'b3' => ['b3', 'minor 3rd'], '3' => ['3', 'major 3rd'], '4' => ['4', 'perfect 4th'],
            '#4' => ['#4', 'augmented 4th'], 'b5' => ['b5', 'diminished 5th'], '5' => ['5', 'perfect 5th'],
            '#5' => ['#5', 'augmented 5th'], 'b6' => ['b6', 'minor 6th'], '6' => ['6', 'major 6th'],
            'bb7' => ['bb7', 'diminished 7th'], 'b7' => ['b7', 'minor 7th'], '7' => ['7', 'major 7th'],
            'b9' => ['b9', 'minor 9th'], '9' => ['9', 'major 9th'], '#9' => ['#9', 'augmented 9th'],
            '11' => ['11', 'perfect 11th'], '#11' => ['#11', 'augmented 11th'],
            'b13' => ['b13', 'minor 13th'], '13' => ['13', 'major 13th'], '8' => ['8', 'perfect 8th'],
            '12' => ['12', 'perfect 12th'], '10' => ['10', 'major 10th'],
            'doubly diminished 4th' => ['bb4', 'doubly diminished 4th'],
            'doubly augmented 4th' => ['##4', 'doubly augmented 4th'],
            'doubly augmented 3rd' => ['##3', 'doubly augmented 3rd'],
            'diminished 3rd' => ['bb3', 'diminished 3rd'],
        ];
    }

    #[DataProvider('nameCases')]
    public function testNames(string $token, string $expected): void
    {
        $this->assertSame($expected, Interval::parse($token)->name());
    }

    public function testOrdinalsHandleTheTeens(): void
    {
        $this->assertSame('1st', Interval::ordinal(1));
        $this->assertSame('2nd', Interval::ordinal(2));
        $this->assertSame('3rd', Interval::ordinal(3));
        $this->assertSame('11th', Interval::ordinal(11));
        $this->assertSame('12th', Interval::ordinal(12));
        $this->assertSame('13th', Interval::ordinal(13));
    }

    public function testTokenRoundTrips(): void
    {
        foreach (['1', 'b3', '#11', 'bb7', '13', '##4'] as $t) {
            $this->assertSame($t, Interval::parse($t)->token());
        }
    }

    /** @return array<string,array{string}> */
    public static function invalidTokens(): array
    {
        return [
            'empty' => [''], 'zero' => ['0'], 'fourteen' => ['14'], 'letter' => ['x'],
            'accidental only' => ['b'], 'three sharps' => ['###3'], 'accidental after' => ['3b'],
            'leading space' => [' 3'], 'trailing space' => ['3 '], 'leading zero' => ['01'],
            'trailing newline' => ["3\n"], 'minus' => ['-3'], 'decimal' => ['3.5'], 'flat flat flat' => ['bbb7'],
        ];
    }

    #[DataProvider('invalidTokens')]
    public function testInvalidTokensThrow(string $token): void
    {
        $this->expectException(InvalidArgumentException::class);
        Interval::parse($token);
    }
}
