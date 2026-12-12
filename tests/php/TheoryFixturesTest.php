<?php

declare(strict_types=1);

namespace Tests;

use App\Theory\Formula;
use App\Theory\FretPositions;
use App\Theory\Pitch;
use App\Theory\Speller;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Tests\Support\SeedReader;

/**
 * The PHP twin of the JavaScript theory engine, checked against the same hand-checked answers
 * (tests/fixtures/theory/fretboard.json) that tests/js/*.test.mjs use.
 */
final class TheoryFixturesTest extends TestCase
{
    /** @var array<string,mixed> */
    private static array $fx;

    public static function setUpBeforeClass(): void
    {
        self::$fx = json_decode((string) file_get_contents(dirname(__DIR__) . '/fixtures/theory/fretboard.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    public function testRootsMatch(): void
    {
        $this->assertSame(self::$fx['roots'], Pitch::ROOTS);
    }

    public function testHandCheckedSpellingsAndSuggestions(): void
    {
        foreach (self::$fx['spelling'] as [$root, $formula, $notes, $suggest]) {
            $this->assertSame($notes, implode(' ', Speller::notes($root, $formula)), "{$root} {$formula}");
            $this->assertSame($suggest, Speller::enharmonicSuggestion($root, $formula), "suggestion for {$root} {$formula}");
        }
    }

    public function testEverySeedFormulaSpellsInEveryRootWithTheRightPitchAndLetter(): void
    {
        $formulas = array_merge(array_column(SeedReader::chordTypes(), 'formula'), array_column(SeedReader::scaleTypes(), 'formula'));
        $this->assertCount(61, $formulas);
        foreach ($formulas as $formula) {
            $intervals = Formula::parse($formula);
            foreach (Pitch::ROOTS as $root) {
                $r = Pitch::parse($root);
                foreach (Speller::spell($root, $formula) as $i => $t) {
                    $n = Pitch::parse($t['note']);
                    $this->assertSame(Pitch::mod12($r['pc'] + $intervals[$i]->semitones()), $n['pc'], "{$root} {$formula} {$t['token']}");
                    $this->assertSame(($r['letter'] + ($intervals[$i]->degree - 1) % 7) % 7, $n['letter'], "{$root} {$formula} {$t['token']} letter");
                }
            }
        }
    }

    public function testOctaveNamesAndFrequencies(): void
    {
        foreach (self::$fx['octaveNames'] as [$midi, $note, $want]) {
            $this->assertSame($want, Pitch::octaveName($midi, $note));
        }
        foreach (self::$fx['frequencies'] as [$midi, $hz]) {
            $this->assertEqualsWithDelta($hz, Pitch::frequency($midi), 0.001, "MIDI {$midi}");
        }
        $this->expectException(InvalidArgumentException::class);
        Pitch::octaveName(61, 'C');
    }

    public function testFretPitches(): void
    {
        foreach (self::$fx['fretNotes'] as [$tuning, $string, $fret, $midi, $sharp, $flat]) {
            $m = FretPositions::midi(self::$fx['tunings'][$tuning], $string, $fret);
            $this->assertSame($midi, $m, "{$tuning} string {$string} fret {$fret}");
            $this->assertSame($sharp, Pitch::pcName($m, false));
            $this->assertSame($flat, Pitch::pcName($m, true));
        }
    }

    public function testEveryPositionOfAChordOrScale(): void
    {
        foreach (self::$fx['grids'] as $g) {
            $cells = FretPositions::positions(self::$fx['tunings'][$g['tuning']], $g['maxFret'], $g['root'], $g['formula']);
            $got = array_map(static fn (array $c): string => "{$c['string']}/{$c['fret']} {$c['octaveName']} {$c['token']}", $cells);
            $this->assertSame($g['cells'], $got, "{$g['root']} {$g['formula']}");
        }
    }

    public function testSeedTuningsParse(): void
    {
        foreach (SeedReader::tunings() as $t) {
            $this->assertCount(6, FretPositions::parseTuning($t['strings']), $t['code']);
        }
        $this->assertSame([40, 45, 50, 55, 59, 64], FretPositions::parseTuning('40 45 50 55 59 64'));
    }

    public function testBadTuningsAndNotesAreRejected(): void
    {
        foreach (['', '40 45', '40 45 50 55 59 999', '40 45 x 55 59 64'] as $bad) {
            try {
                FretPositions::parseTuning($bad);
                $this->fail("accepted \"{$bad}\"");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        foreach (['H', 'c', 'C###', 'Cb#', ''] as $bad) {
            try {
                Pitch::parse($bad);
                $this->fail("accepted \"{$bad}\"");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testDisplayNames(): void
    {
        $this->assertSame('F♯♯', Pitch::display('F##'));
        $this->assertSame('B♭3', Pitch::display('Bb3'));
        $this->assertSame('♭3', Pitch::display('b3'));
        $this->assertSame('m7♭5', Pitch::display('m7b5'));
        $this->assertSame('Major blues', Pitch::display('Major blues'));
        $this->assertSame('Dorian ♭2', Pitch::display('Dorian b2'));
        $this->assertSame('Super Locrian ♭♭7', Pitch::display('Super Locrian bb7'));
        $this->assertSame('7(♯9)', Pitch::display('7(#9)'));
    }
}
