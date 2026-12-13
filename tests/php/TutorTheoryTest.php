<?php

declare(strict_types=1);

namespace Tests;

use App\Modules\Tutor\ChordSymbol;
use App\Modules\Tutor\TheoryTools;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\SeedCatalog;
use Tests\Support\SeedTutor;

/** The tutor's theory tools give hand-checked answers on the seeded reference data. */
final class TutorTheoryTest extends TestCase
{
    private TheoryTools $t;

    protected function setUp(): void
    {
        $this->t = SeedTutor::theory();
    }

    /** @return array<string,array{string,string,string}> */
    public static function symbols(): array
    {
        return [
            'major triad' => ['C', 'C', 'maj'],
            'minor triad' => ['Am', 'A', 'min'],
            'minor seventh' => ['Dm7', 'D', 'm7'],
            'dash minor' => ['C-7', 'C', 'm7'],
            'half-diminished sign' => ['Bø', 'B', 'm7b5'],
            'half-diminished spelled' => ['F#m7b5', 'F#', 'm7b5'],
            'flat nine without brackets' => ['G7b9', 'G', '7b9'],
            'flat nine with brackets' => ['G7(b9)', 'G', '7b9'],
            'flat root' => ['Bbmaj7', 'Bb', 'maj7'],
            'triangle' => ['EbΔ7', 'Eb', 'maj7'],
            'unicode accidentals' => ['B♭7', 'Bb', '7'],
            'minor major seventh' => ['Ebm(maj7)', 'Eb', 'mMaj7'],
            'major seven sharp eleven' => ['Dbmaj7#11', 'Db', 'maj7#11'],
            'altered' => ['A7alt', 'A', '7alt'],
            'diminished seventh' => ['Co7', 'C', 'dim7'],
            'sus' => ['Dsus', 'D', 'sus4'],
            'thirteen' => ['G13', 'G', '13'],
        ];
    }

    #[DataProvider('symbols')]
    public function testReadsChordSymbols(string $symbol, string $root, string $code): void
    {
        $r = ChordSymbol::parse($symbol, SeedCatalog::get());
        $this->assertSame([$root, $code], [$r['root'], $r['code']]);
    }

    public function testRefusesWhatItCannotRead(): void
    {
        foreach (['C/E', 'H7', 'C5', 'Cmaj23', ''] as $bad) {
            try {
                ChordSymbol::parse($bad, SeedCatalog::get());
                $this->fail("{$bad} should be refused");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testSpellsChords(): void
    {
        $r = $this->t->chordNotes('D', 'm7');
        $this->assertSame('Dm7', $r['chord']);
        $this->assertSame(['D', 'F', 'A', 'C'], array_column($r['tones'], 'note'));
        $this->assertSame(['1', 'b3', '5', 'b7'], array_column($r['tones'], 'interval'));
        $this->assertSame(['F', 'C'], $r['guide_tones']);
        $this->assertSame('D Dorian', $r['scale_choices'][0]['scale']);
        $this->assertSame('D E F G A B C', $r['scale_choices'][0]['notes']);

        $this->assertSame(['Db', 'F', 'Ab', 'C'], array_column($this->t->chordNotes('Db', 'maj7')['tones'], 'note'));
        $this->assertSame(['E', 'G#', 'B', 'D', 'F'], array_column($this->t->chordNotes('E', '7(b9)')['tones'], 'note'));
        $this->assertSame(['B', 'D', 'F', 'Ab'], array_column($this->t->chordNotes('B', 'dim7')['tones'], 'note'));
        $this->assertSame(['G', 'B', 'D', 'F', 'A', 'E'], array_column($this->t->chordNotes('G', '13')['tones'], 'note'));
        $this->assertSame(['F#', 'A', 'C', 'E'], array_column($this->t->chordNotes('F♯', 'm7b5')['tones'], 'note'));
        $this->assertSame(['C', 'E', 'G'], array_column($this->t->chordNotes('C', '')['tones'], 'note'));
    }

    public function testSuggestsTheSimplerSpellingOfAnAwkwardRoot(): void
    {
        $r = $this->t->chordNotes('D#', 'maj');
        $this->assertSame(['D#', 'F##', 'A#'], array_column($r['tones'], 'note'));
        $this->assertStringStartsWith('Eb ', $r['simpler_spelling']);
    }

    public function testListsTheStoredShapesOfAChordType(): void
    {
        $shapes = $this->t->chordNotes('A', 'm7')['stored_shapes'];
        $this->assertNotEmpty($shapes);
        $this->assertArrayHasKey('caged-e', $shapes);
    }

    public function testSpellsScalesAndModes(): void
    {
        $r = $this->t->scaleNotes('E', 'dorian');
        $this->assertSame(['E', 'F#', 'G', 'A', 'B', 'C#', 'D'], $r['notes']);
        $this->assertSame('W H W W W H W', $r['steps']);
        $this->assertSame(['i Em7', 'ii F#m7', '♭III Gmaj7', 'IV A7', 'v Bm7', 'vi C#m7b5', '♭VII Dmaj7'], $r['diatonic_sevenths']);

        $this->assertSame(['Bb', 'C', 'D', 'Eb', 'F', 'G', 'A'], $this->t->scaleNotes('Bb', 'major')['notes']);
        $this->assertSame(['A', 'C', 'D', 'E', 'G'], $this->t->scaleNotes('A', 'minor_pentatonic')['notes']);
        $this->assertSame(['G', 'Ab', 'A#', 'B', 'Db', 'Eb', 'F'], $this->t->scaleNotes('G', 'altered')['notes']);
        $this->assertSame(['A', 'B', 'C', 'D', 'E', 'F', 'G#'], $this->t->scaleNotes('A', 'Harmonic minor')['notes']);
    }

    public function testNamesTheParentScaleOfAMode(): void
    {
        $this->assertStringStartsWith('Mode 2 of D Major', SeedTutor::theoryWithModes()->scaleNotes('E', 'dorian')['mode_of']);
        $this->assertStringStartsWith('Mode 5 of C Major', SeedTutor::theoryWithModes()->scaleNotes('G', 'mixolydian')['mode_of']);
        $this->assertStringStartsWith('Mode 7 of Ab Melodic minor', SeedTutor::theoryWithModes()->scaleNotes('G', 'altered')['mode_of']);
    }

    public function testIdentifiesChords(): void
    {
        $r = $this->t->identifyChord(['A', 'C', 'E', 'F']);
        $this->assertSame(['Fmaj7'], array_column($r['exact_matches'], 'chord'));
        $this->assertContains('Dm9', array_column($r['contained_in'], 'chord'));

        $r = $this->t->identifyChord(['E', 'G', 'C'], 'E');
        $this->assertSame('C/E', $r['exact_matches'][0]['with_bass']);

        // B F A: no exact chord; Bm7b5 without its 3rd and Dm6 without its root, among others.
        $r = $this->t->identifyChord(['B', 'F', 'A']);
        $this->assertSame([], $r['exact_matches']);
        $names = array_column($r['contained_in'], 'chord');
        $this->assertContains('Bm7b5', $names);
        $this->assertContains('Dm6', $names);
        $this->assertNotContains('C#7(#5)', $names, 'a match that needs other spellings (E#, G##) is left out');
    }

    public function testAnalysesAProgressionFromSymbols(): void
    {
        $r = $this->t->analyzeProgression('Bb', 'major', ['Cm7', 'F7', 'Bbmaj7', 'G7(b9)']);
        $this->assertSame(['ii', 'V', 'I', 'VI'], array_column($r['chords'], 'roman'));
        $this->assertSame([[], [], [], ['B (3)', 'Ab (b9)']], array_column($r['chords'], 'notes_outside_key'));
        $this->assertSame(['Eb', 'Bb'], $r['chords'][0]['guide_tones']);
        $this->assertSame('C Dorian', $r['chords'][0]['scale_choices'][0]['scale']);
    }

    public function testAnalysesACuratedProgressionInAMinorKey(): void
    {
        $r = $this->t->analyzeProgression('A', 'minor', [], 'minor-ii-v-i');
        $this->assertSame(['Bm7b5', 'E7(b9)', 'Am6'], array_column($r['chords'], 'chord'));
        $this->assertSame(['ii', 'V', 'i'], array_column($r['chords'], 'roman'));
        $this->assertSame(['G# (3)'], $r['chords'][1]['notes_outside_key']);
        $this->assertSame('A Natural minor (Aeolian): A B C D E F G', $r['key_scale']);
    }

    public function testDegreeTokens(): void
    {
        $this->assertSame('b7', TheoryTools::degreeToken('C', 'Bb'));
        $this->assertSame('#4', TheoryTools::degreeToken('C', 'F#'));
        $this->assertSame('b2', TheoryTools::degreeToken('C', 'Db'));
        $this->assertSame('b3', TheoryTools::degreeToken('A', 'C'));
        $this->assertSame('5', TheoryTools::degreeToken('Eb', 'Bb'));
        $this->assertSame('b6', TheoryTools::degreeToken('E', 'C'));
    }

    public function testRefusesBadInput(): void
    {
        foreach ([
            fn () => $this->t->chordNotes('H', 'm7'),
            fn () => $this->t->chordNotes('C', 'm23'),
            fn () => $this->t->scaleNotes('C', 'klingon'),
            fn () => $this->t->identifyChord(['C']),
            fn () => $this->t->analyzeProgression('C', 'dorian', ['Dm7']),
            fn () => $this->t->analyzeProgression('C', 'major', [], 'no-such-progression'),
            fn () => $this->t->analyzeProgression('C', 'major', ['C/E']),
        ] as $call) {
            try {
                $call();
                $this->fail('should be refused');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
