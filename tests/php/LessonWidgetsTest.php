<?php

declare(strict_types=1);

namespace Tests;

use App\Modules\Lessons\Widgets;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\SeedCatalog;

/** Lesson widgets: every answer here is checked by hand on a guitar in standard tuning. */
final class LessonWidgetsTest extends TestCase
{
    /** @param array<string,string> $a @return array<string,mixed> */
    private static function build(string $name, array $a): array
    {
        return Widgets::build($name, $a, SeedCatalog::get());
    }

    /** @param array<string,mixed> $m @return string[] "string/fret=note(token)" */
    private static function cells(array $m): array
    {
        return array_map(static fn (array $c): string => "{$c['string']}/{$c['fret']}={$c['note']}({$c['token']})", $m['cells']);
    }

    public function testPentatonicPositionOne(): void
    {
        $m = self::build('fretboard', ['root' => 'A', 'scale' => 'minor_pentatonic', 'position' => 'pent-1']);
        $this->assertSame([
            '6/5=A(1)', '6/8=C(b3)', '5/5=D(4)', '5/7=E(5)', '4/5=G(b7)', '4/7=A(1)',
            '3/5=C(b3)', '3/7=D(4)', '2/5=E(5)', '2/8=G(b7)', '1/5=A(1)', '1/8=C(b3)',
        ], self::cells($m));
        $this->assertSame('A minor pentatonic', $m['title']);
        $this->assertSame('Position 1, frets 5 to 8', $m['detail']);
        $this->assertSame('/fretboard?root=A&shape=scale%3Aminor_pentatonic&position=pent-1', $m['href']);
        $this->assertSame(12, $m['maxFret']);
    }

    public function testToneFilterAndFretWindow(): void
    {
        $m = self::build('fretboard', ['root' => 'A', 'scale' => 'minor_pentatonic', 'position' => 'pent-1', 'tones' => '1 b3 4', 'labels' => 'notes']);
        $this->assertSame(['6/5=A(1)', '6/8=C(b3)', '5/5=D(4)', '4/7=A(1)', '3/5=C(b3)', '3/7=D(4)', '1/5=A(1)', '1/8=C(b3)'], self::cells($m));
        $this->assertSame('A (1), C (♭3), D (4)', $m['summary']);

        $m = self::build('fretboard', ['root' => 'A', 'chord' => '7', 'frets' => '4-8']);
        $this->assertSame(['1/5=A(1)', '2/5=E(5)', '2/8=G(b7)', '3/6=C#(3)', '4/5=G(b7)', '4/7=A(1)', '5/4=C#(3)', '5/7=E(5)', '6/5=A(1)'], self::cells($m));
        $this->assertSame('A7 (Dominant 7)', $m['title']);

        $m = self::build('fretboard', ['root' => 'G', 'chord' => '7', 'tones' => '3 b7', 'frets' => '1-8']);
        $this->assertSame(['1/1=F(b7)', '1/7=B(3)', '2/6=F(b7)', '3/4=B(3)', '4/3=F(b7)', '5/2=B(3)', '5/8=F(b7)', '6/1=F(b7)', '6/7=B(3)'], self::cells($m));
    }

    public function testChordDiagram(): void
    {
        $m = self::build('chord', ['root' => 'D', 'chord' => 'm7', 'voicing' => 'shell-root5']);
        $this->assertSame(5, $m['rootFret']);
        $this->assertSame('Dm7, Shell 1-b3-b7, root on string 5: frets x 5 3 5 x x (low string first)', $m['summary']);
        $m = self::build('chord', ['root' => 'D', 'chord' => '9', 'voicing' => 'root5']);
        $this->assertStringContainsString('frets x 5 4 5 5 5', $m['summary']);
        $m = self::build('chord', ['root' => 'A', 'chord' => '7', 'voicing' => 'caged-e', 'fret' => '5']);
        $this->assertStringContainsString('frets 5 7 5 6 5 5', $m['summary']);
    }

    public function testPhraseLabelsEachNoteAgainstItsChord(): void
    {
        $m = self::build('phrase', ['root' => 'A', 'scale' => 'mixolydian', 'chords' => 'A7:4 D7:4',
            'notes' => '3/7:0.5 3/5*:0.5 3/6:1 2/5:0.5 3/6:0.5 3/7:0.5 4/7:0.5 | 4/5:0.5 4/3*:0.5 4/4:1 4/7:1 3/5:1']);
        $got = array_map(static fn (array $e): string => "{$e['note']}:{$e['token']}:{$e['fn']}", $m['events']);
        $this->assertSame([
            'D:11:scale', 'C:b3:chromatic', 'C#:3:chord', 'E:5:chord', 'C#:3:chord', 'D:11:scale', 'A:1:chord',
            'G:11:scale', 'F:b3:chromatic', 'F#:3:chord', 'A:5:chord', 'C:b7:chord',
        ], $got);
        $this->assertSame(8.0, $m['totalBeats']);
        $this->assertSame(['A7', 'D7'], array_column($m['chords'], 'symbol'));
    }

    public function testPhraseTechniquesAndBends(): void
    {
        $m = self::build('phrase', ['root' => 'A', 'scale' => 'minor_pentatonic', 'chords' => 'A7:4',
            'notes' => 'r:1 3/7b9:1 1/5:0.5 s1/8:0.5 p1/5:1~']);
        $notes = array_values(array_filter($m['events'], static fn (array $e): bool => $e['kind'] === 'note'));
        $this->assertSame(64, $notes[0]['midi'], 'D bent a whole step sounds E4');
        $this->assertSame(62, $notes[0]['fromMidi']);
        $this->assertSame('E', $notes[0]['note']);
        $this->assertSame(['s', 'p'], [$notes[2]['tech'], $notes[3]['tech']]);
        $this->assertTrue($notes[3]['vibrato']);
    }

    public function testDoubleStopsAreLabelledNoteByNote(): void
    {
        // Sixths on strings 3 and 1 over A7: C# (3) under A (1); then the A octave on strings 4 and 2.
        $m = self::build('phrase', ['root' => 'A', 'scale' => 'mixolydian', 'chords' => 'A7:4',
            'notes' => '3/6+1/5:2 4/7+2/10:2']);
        $got = array_map(static fn (array $e): array => array_map(static fn (array $n): string => "{$n['string']}/{$n['fret']}={$n['note']}({$n['token']})", $e['notes']), $m['events']);
        $this->assertSame([['1/5=A(1)', '3/6=C#(3)'], ['2/10=A(1)', '4/7=A(1)']], $got);
        $this->assertSame([69, 61], array_column($m['events'][0]['notes'], 'midi'));
        $this->assertSame(57, $m['events'][1]['notes'][1]['midi']);
    }

    public function testDeadNotesPalmMutesAndAlternatePicking(): void
    {
        $m = self::build('phrase', ['root' => 'A', 'scale' => 'minor_pentatonic', 'picking' => 'alternate',
            'notes' => '6/5m:0.5 6/x:0.5 6/8:0.5 h6/9*:0.5 5/5:2']);
        $e = $m['events'];
        $this->assertTrue($e[0]['palmMute']);
        $this->assertTrue($e[1]['dead']);
        $this->assertNull($e[1]['midi']);
        // The hammer-on is not picked, so the stroke after it continues the alternation.
        $this->assertSame(['down', 'up', 'down', null, 'up'], array_column($e, 'pick'));
        $this->assertSame('C#', $e[3]['note'], 'the chromatic fret 9 leads up to D, so it is C#');
    }

    public function testEconomyPickingKeepsDirectionAcrossStrings(): void
    {
        $m = self::build('phrase', ['root' => 'A', 'scale' => 'dorian', 'picking' => 'economy',
            'notes' => '6/5:0.25 6/7:0.25 6/8:0.25 5/5:0.25 5/7:0.25 5/9:0.25 4/5:0.25 4/7:0.25 | 4/7:0.25 4/5:0.25 5/9:0.25 5/7:0.25 5/5:0.25 6/8:0.25 6/7:0.25 6/5:0.25']);
        $picks = implode('', array_map(static fn (array $e): string => $e['pick'][0], $m['events']));
        // Up: D U D, then D U D on string 5 (the sweep), then D U on string 4.
        // Down: D U on string 4, U D U on string 5, U D U on string 6.
        $this->assertSame('dud' . 'dud' . 'du' . 'du' . 'udu' . 'udu', $picks);
    }

    public function testPreBendAndRelease(): void
    {
        $m = self::build('phrase', ['root' => 'A', 'scale' => 'minor_pentatonic', 'chords' => 'A7:4',
            'notes' => '3/7pb9r:2 2/8b10r:2']);
        [$a, $b] = $m['events'];
        $this->assertTrue($a['prebend'] && $a['release'] && $b['release'] && !$b['prebend']);
        $this->assertSame(['E', 'D'], [$a['notes'][0]['note'], $a['notes'][0]['releaseNote']]);
        $this->assertSame(['A', 'G'], [$b['notes'][0]['note'], $b['notes'][0]['releaseNote']]);
        $this->assertSame([64, 62], [$a['midi'], $a['fromMidi']]);
    }

    public function testSwingFeelAndEarQuiz(): void
    {
        $m = self::build('phrase', ['root' => 'A', 'scale' => 'mixolydian', 'chords' => 'A7:2', 'feel' => 'swing',
            'notes' => '5/0:0.5 5/4:0.5 5/7:1']);
        $this->assertTrue($m['swing']);
        $this->assertFalse($m['quiz']);
        $this->assertStringContainsString('swing feel', $m['detail']);

        $q = self::build('phrase', ['root' => 'A', 'scale' => 'major', 'quiz' => 'yes', 'notes' => '5/0:1 5/4:1 r:2']);
        $this->assertTrue($q['quiz']);
        $this->assertSame('Ear quiz', $q['title']);
        $this->assertSame('C#', $q['events'][1]['note'], 'the answer is still worked out, only hidden on the page');
    }

    /** @return array<string,array{0:array<string,string>,1:string}> */
    public static function badPhrases(): array
    {
        $base = ['root' => 'A', 'scale' => 'minor_pentatonic', 'chords' => 'A7:4'];
        return [
            'outside note' => [$base + ['notes' => '3/6:1 3/7:3'], 'C#'],   // C# is in A7, so this one is fine: see below
            'not in scale or chord' => [$base + ['notes' => '3/8:1 3/7:3'], 'is not in A minor pentatonic or A7'],
            'marked chromatic but diatonic' => [$base + ['notes' => '3/7*:4'], 'is marked * (chromatic) but it is in'],
            'beats do not match' => [$base + ['notes' => '3/7:3'], 'The notes last 3 beats but the chords last 4'],
            'hammer-on down' => [$base + ['notes' => '3/7:2 h3/5:2'], 'hammer-ons go up'],
            'legato across strings' => [$base + ['notes' => '3/7:2 h2/8:2'], 'must stay on the string'],
            'bad bend' => [$base + ['notes' => '3/7b12:4'], 'a bend goes up 1 to 3 frets'],
            'odd beat' => [$base + ['notes' => '3/7:0.3 3/7:3.7'], 'multiple of 0.25'],
            'two notes on one string' => [$base + ['notes' => '3/7+3/9:4'], 'two notes on the same string'],
            'legato double stop' => [$base + ['notes' => '3/5:2 h3/7+2/8:2'], 'for single notes'],
            'legato from a dead note' => [$base + ['notes' => '3/x:2 h3/7:2'], 'single note before it'],
            'release outside the scale' => [$base + ['notes' => '3/8pb9r:4'], '(released)'],
            'flags on a rest' => [$base + ['notes' => 'r:2~ 3/7:2'], 'a rest takes no'],
            'bad picking' => [$base + ['notes' => '3/7:4', 'picking' => 'sweep'], 'picking= must be one of'],
            'chromatic double stop all inside' => [$base + ['notes' => '3/7+2/5*:4'], 'marked * (chromatic) but all are in'],
            'bad feel' => [$base + ['notes' => '3/7:4', 'feel' => 'shuffle'], 'feel= must be straight or swing'],
            'bad quiz' => [$base + ['notes' => '3/7:4', 'quiz' => 'maybe'], 'quiz= must be yes or no'],
            'unknown chord symbol' => [['root' => 'A', 'scale' => 'major', 'chords' => 'Amaj99:4', 'notes' => 'r:4'], 'no chord type is written "maj99"'],
        ];
    }

    /** @param array<string,string> $a */
    #[DataProvider('badPhrases')]
    public function testBadPhrasesAreRefused(array $a, string $message): void
    {
        if ($message === 'C#') {
            $m = self::build('phrase', $a);   // a chord tone outside the scale is allowed
            $this->assertSame('C#', $m['events'][0]['note']);
            return;
        }
        try {
            self::build('phrase', $a);
            $this->fail('expected an error');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }
    }

    /** @return array<string,array{0:string,1:array<string,string>,2:string}> */
    public static function badWidgets(): array
    {
        return [
            'unknown widget' => ['tab', [], 'Unknown widget'],
            'unknown attribute' => ['fretboard', ['root' => 'A', 'scale' => 'major', 'colour' => 'red'], 'does not take colour'],
            'bad root' => ['fretboard', ['root' => 'H', 'scale' => 'major'], 'root="H"'],
            'chord and scale' => ['fretboard', ['root' => 'A', 'scale' => 'major', 'chord' => '7'], 'exactly one of'],
            'missing position' => ['fretboard', ['root' => 'A', 'scale' => 'major', 'position' => 'pent-1'], 'choose one of caged-'],
            'tone not in formula' => ['fretboard', ['root' => 'A', 'scale' => 'minor_pentatonic', 'tones' => '1 3'], '3 not in the formula'],
            'unknown voicing' => ['chord', ['root' => 'A', 'chord' => 'm7', 'voicing' => 'nope'], 'No voicing "nope"'],
            'open shape wrong root' => ['chord', ['root' => 'B', 'chord' => 'maj', 'voicing' => 'open-C'], 'cannot be played with root B'],
            'unknown progression' => ['backing', ['progression' => 'nope', 'key' => 'A'], 'Unknown progression'],
            'tempo out of range' => ['backing', ['progression' => 'i-iv-v', 'key' => 'A', 'tempo' => '400'], 'tempo="400"'],
        ];
    }

    /** @param array<string,string> $a */
    #[DataProvider('badWidgets')]
    public function testBadWidgetsAreRefused(string $name, array $a, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        self::build($name, $a);
    }

    public function testApproachNoteSpelling(): void
    {
        // White keys keep their natural names; black keys are named after the note they lead to.
        $this->assertSame('C', Widgets::approachSpelling(0, ['note' => 'C#', 'midi' => 61], null));
        $this->assertSame('G#', Widgets::approachSpelling(8, ['note' => 'A', 'midi' => 69], null));
        $this->assertSame('Ab', Widgets::approachSpelling(8, ['note' => 'G', 'midi' => 67], null));
        $this->assertSame('Db', Widgets::approachSpelling(1, ['note' => 'C', 'midi' => 60], null));
        $this->assertSame('C#', Widgets::approachSpelling(1, ['note' => 'D', 'midi' => 62], null));
        // Not next to the next note: use the previous one, else the direction of the line.
        $this->assertSame('Eb', Widgets::approachSpelling(3, ['note' => 'G', 'midi' => 55], ['note' => 'D', 'midi' => 62]));
        $this->assertSame('F#', Widgets::approachSpelling(6, ['note' => 'A', 'midi' => 69], ['note' => 'D', 'midi' => 62]));
    }

    public function testIntervalNamesAndTensions(): void
    {
        $this->assertSame('3', Widgets::intervalToken('A', 'C#'));
        $this->assertSame('b7', Widgets::intervalToken('D', 'C'));
        $this->assertSame('4', Widgets::intervalToken('A', 'D'));
        $this->assertSame('#4', Widgets::intervalToken('C', 'F#'));
        $this->assertSame('b3', Widgets::intervalToken('E', 'G'));
        $this->assertSame('11', Widgets::asTension('4'));
        $this->assertSame('b9', Widgets::asTension('b2'));
        $this->assertSame('13', Widgets::asTension('6'));
        $this->assertSame('b3', Widgets::asTension('b3'));
    }

    public function testBackingSpellsTheProgressionAndAPlayableComp(): void
    {
        $m = self::build('backing', ['progression' => 'blues-12-bar', 'key' => 'A', 'tempo' => '90']);
        $this->assertSame('12-bar blues in A', $m['title']);
        $this->assertSame(['A7', 'D7', 'A7', 'E7', 'D7', 'A7', 'E7'], array_column($m['chords'], 'symbol'));
        $this->assertSame([16, 8, 8, 4, 4, 4, 4], array_column($m['chords'], 'beats'));
        $this->assertSame('A C♯ E G', $m['chords'][0]['notes']);
        $this->assertSame(90, $m['tempo']);
        // A7: bass A2 (45); upper C#4 E4 G4 above A3.
        $this->assertSame(['bass' => 45, 'upper' => [61, 64, 67]], $m['chords'][0]['tones']);
        // D9 drops the 5th: bass D3 (50); F#4 C5 E4 above D4.
        $this->assertSame(['bass' => 50, 'upper' => [64, 66, 72]], Widgets::comp('D', '1 3 5 b7 9'));
        $m = self::build('backing', ['progression' => 'major-ii-v-i', 'key' => 'Bb']);
        $this->assertSame(['Cm7', 'F7', 'B♭maj7'], array_column($m['chords'], 'symbol'));
        $this->assertSame(['ii', 'V', 'I'], array_column($m['chords'], 'roman'));
    }
}
