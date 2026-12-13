<?php

declare(strict_types=1);

namespace Tests;

use App\Modules\Tutor\CoachParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\SeedCatalog;

final class CoachParserTest extends TestCase
{
    /** @return array<string,array{0:string,1:string,2:array<int,array{0:string,1:array<string,mixed>}>}> */
    public static function questions(): array
    {
        return [
            'chord in a question' => ['What notes are in Dm7?', 'chord', [['chord_notes', ['root' => 'D', 'chord' => 'm7']]]],
            'altered chord' => ['Spell G7(b9)', 'chord', [['chord_notes', ['root' => 'G', 'chord' => '7b9']]]],
            'alias' => ['C-7', 'chord', [['chord_notes', ['root' => 'C', 'chord' => 'm7']]]],
            'spoken quality' => ['F# half diminished', 'chord', [['chord_notes', ['root' => 'F#', 'chord' => 'm7b5']]]],
            'spoken dominant' => ['G dominant seventh', 'chord', [['chord_notes', ['root' => 'G', 'chord' => '7']]]],
            'what to play over' => ['What scale should I play over Bbmaj7?', 'solo', [['chord_notes', ['root' => 'Bb', 'chord' => 'maj7']]]],
            'key is not the chord' => ['What should I play over Am7 in C?', 'solo', [['chord_notes', ['root' => 'A', 'chord' => 'm7']]]],
            'mode' => ['A dorian', 'scale', [['scale_notes', ['root' => 'A', 'scale' => 'dorian']]]],
            'scale with words' => ['Show me the E minor pentatonic', 'scale', [['scale_notes', ['root' => 'E', 'scale' => 'minor_pentatonic']]]],
            'root after' => ['the phrygian dominant scale from E', 'scale', [['scale_notes', ['root' => 'E', 'scale' => 'phrygian_dominant']]]],
            'blues scale' => ['blues scale in A', 'scale', [['scale_notes', ['root' => 'A', 'scale' => 'minor_blues']]]],
            'major scale' => ['C major scale', 'scale', [['scale_notes', ['root' => 'C', 'scale' => 'major']]]],
            'a key alone' => ['What notes are in E minor?', 'scale', [['scale_notes', ['root' => 'E', 'scale' => 'aeolian']]]],
            'key of' => ['notes in the key of Eb', 'scale', [['scale_notes', ['root' => 'Eb', 'scale' => 'major']]]],
            'compare' => ['When should I use Dorian and when Aeolian over a minor chord?', 'compare', [['scale_notes', ['root' => 'A', 'scale' => 'dorian']], ['scale_notes', ['root' => 'A', 'scale' => 'aeolian']]]],
            'identify' => ['What chord is C E G Bb?', 'identify', [['identify_chord', ['notes' => ['C', 'E', 'G', 'Bb']]]]],
            'bare notes' => ['C E G B', 'identify', [['identify_chord', ['notes' => ['C', 'E', 'G', 'B']]]]],
            'bass note' => ['Name the chord F A C Eb with A in the bass', 'identify', [['identify_chord', ['notes' => ['F', 'A', 'C', 'Eb'], 'bass' => 'A']]]],
            'named progression' => ['How do I target guide tones over a ii-V-I in Bb?', 'progression', [['analyze_progression', ['key' => 'Bb', 'tonality' => 'major', 'progression' => 'major-ii-v-i']]]],
            'minor ii-V-i' => ['minor ii-V-i in D', 'progression', [['analyze_progression', ['key' => 'D', 'tonality' => 'minor', 'progression' => 'minor-ii-v-i']]]],
            'blues' => ['Give me ideas for a slow 12-bar blues in A.', 'progression', [['analyze_progression', ['key' => 'A', 'tonality' => 'major', 'progression' => 'blues-12-bar']]]],
            'minor blues is not the scale' => ['Which scale over a minor blues in A?', 'progression', [['analyze_progression', ['key' => 'A', 'tonality' => 'minor', 'progression' => 'blues-minor']]]],
            'written progression' => ['Dm7-G7-Cmaj7 in C', 'progression', [['analyze_progression', ['key' => 'C', 'tonality' => 'major', 'chords' => ['Dm7', 'G7', 'Cmaj7']]]]],
            'triads' => ['C Am F G in C', 'progression', [['analyze_progression', ['key' => 'C', 'tonality' => 'major', 'chords' => ['C', 'Am', 'F', 'G']]]]],
            'key guessed from the first chord' => ['Am F C G', 'progression', [['analyze_progression', ['key' => 'A', 'tonality' => 'minor', 'chords' => ['Am', 'F', 'C', 'G']]]]],
            'progress' => ['How am I doing?', 'progress', [['practice_analysis', []], ['learner_profile', []]]],
            'not the chord Am' => ['Am I improving?', 'progress', [['practice_analysis', []], ['learner_profile', []]]],
            'advice' => ['What should I work on in my next practice session, given where I am?', 'advice', [['practice_analysis', []], ['learner_profile', []]]],
            'recent' => ['How did my last session go?', 'recent', [['recent_practice', ['limit' => 3]]]],
            'lessons' => ['Is there a lesson on bends?', 'lessons', [['find_lessons', []]]],
            'anything else' => ['What is a guide tone?', 'other', [['find_lessons', []]]],
            'thanks' => ['thanks!', 'thanks', []],
        ];
    }

    /** @param array<int,array{0:string,1:array<string,mixed>}> $calls */
    #[DataProvider('questions')]
    public function testReadsTheQuestion(string $q, string $intent, array $calls): void
    {
        $r = (new CoachParser(SeedCatalog::get()))->read($q);
        $this->assertSame($intent, $r['intent']);
        $this->assertSame($calls, array_map(static fn (array $c): array => [$c['name'], $c['input']], $r['calls']));
    }

    public function testAFollowUpMovesTheLastQuestionToAnotherKey(): void
    {
        $p = new CoachParser(SeedCatalog::get());
        $prev = [['name' => 'analyze_progression', 'input' => ['key' => 'C', 'tonality' => 'major', 'chords' => ['Dm7', 'G7', 'Cmaj7']]]];
        $r = $p->read('and in Bb?', $prev);
        $this->assertSame('transpose', $r['intent']);
        $this->assertSame(['key' => 'Bb', 'tonality' => 'major', 'chords' => ['Cm7', 'F7', 'Bbmaj7']], $r['calls'][0]['input']);
        $r = $p->read('what about F#?', [['name' => 'chord_notes', 'input' => ['root' => 'D', 'chord' => 'm7']]]);
        $this->assertSame([['name' => 'chord_notes', 'input' => ['root' => 'F#', 'chord' => 'm7']]], $r['calls']);
        $this->assertSame('other', $p->read('and in Bb?')['intent'], 'nothing to move without an earlier question');
    }

    public function testNotesExplainAGuessedKey(): void
    {
        $r = (new CoachParser(SeedCatalog::get()))->read('Analyse Dm7 G7 Cmaj7');
        $this->assertSame('C', $r['calls'][0]['input']['key']);
        $this->assertSame('major', $r['calls'][0]['input']['tonality']);
        $this->assertStringContainsString('which its dominant resolves to', $r['notes'][0]);
        $r = (new CoachParser(SeedCatalog::get()))->read('Am F C G');
        $this->assertStringContainsString('key of the first chord', $r['notes'][0]);
    }
}
