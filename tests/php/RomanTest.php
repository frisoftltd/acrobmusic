<?php

declare(strict_types=1);

namespace Tests;

use App\Theory\Roman;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Tests\Support\SeedReader;

final class RomanTest extends TestCase
{
    /** @return string[] numerals of a seeded progression, derived from the seed's chord formulas */
    private function numerals(string $progressionCode): array
    {
        $chords = SeedReader::chordTypes();
        $progression = SeedReader::progressions()[$progressionCode] ?? null;
        $this->assertNotNull($progression, "seed progression {$progressionCode}");
        return array_map(
            static fn (array $s): string => Roman::numeral($s['deg'], $chords[$s['q']]['formula']),
            $progression['steps']
        );
    }

    public function testMajorTwoFiveOne(): void
    {
        $this->assertSame(['ii', 'V', 'I'], $this->numerals('major-ii-v-i'));
    }

    public function testMinorTwoFiveOneUsesLowercaseForM7b5AndM6(): void
    {
        $this->assertSame(['ii', 'V', 'i'], $this->numerals('minor-ii-v-i'));
    }

    public function testFlatTwoSubstitute(): void
    {
        $this->assertSame(['ii', '♭II', 'I'], $this->numerals('ii-subv-i'));
    }

    public function testAndalusianCadence(): void
    {
        $this->assertSame(['i', '♭VII', '♭VI', 'V'], $this->numerals('andalusian'));
    }

    public function testTwelveBarBluesAddsUpToTwelveBars(): void
    {
        $steps = SeedReader::progressions()['blues-12-bar']['steps'];
        $this->assertSame(12, array_sum(array_column($steps, 'beats')) / 4);
    }

    public function testQualityRules(): void
    {
        $this->assertSame('vii', Roman::numeral('7', '1 b3 b5 bb7'));      // dim7: b3, no 3
        $this->assertSame('ii', Roman::numeral('2', '1 b3 b5 b7'));        // m7b5
        $this->assertSame('V', Roman::numeral('5', '1 3 5 b7'));
        $this->assertSame('IV', Roman::numeral('4', '1 4 5'));             // sus chords stay uppercase
        $this->assertSame('III', Roman::numeral('3', '1 3 #5'));           // augmented has a 3
        $this->assertSame('vi', Roman::numeral('6', '1 b3 5 b7'));
    }

    public function testAccidentalsComeBeforeTheNumeral(): void
    {
        $this->assertSame('♭VII', Roman::numeral('b7', '1 3 5'));
        $this->assertSame('♭vii', Roman::numeral('b7', '1 b3 5'));
        $this->assertSame('♯iv', Roman::numeral('#4', '1 b3 b5 bb7'));
        $this->assertSame('♭II', Roman::numeral('b2', '1 3 5 b7'));
    }

    public function testEveryDegreeFromOneToSeven(): void
    {
        $got = array_map(static fn (int $d): string => Roman::numeral((string) $d, '1 3 5'), range(1, 7));
        $this->assertSame(['I', 'II', 'III', 'IV', 'V', 'VI', 'VII'], $got);
    }

    public function testRootsAboveTheSeventhAreRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Roman::numeral('9', '1 3 5');
    }

    public function testBadTokenIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Roman::numeral('x', '1 3 5');
    }
}
