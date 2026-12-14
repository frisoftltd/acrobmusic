<?php

declare(strict_types=1);

namespace Tests;

use App\Modules\Lessons\Markdown;
use App\Modules\Lessons\Widgets;
use App\Modules\Tutor\LocalCoach;
use App\Modules\Tutor\TutorService;
use App\Modules\Tutor\UsageGuard;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeTutorRepository;
use Tests\Support\SeedCatalog;
use Tests\Support\SeedTutor;

final class LocalCoachTest extends TestCase
{
    private const USER = ['id' => 7, 'display_name' => 'Alex', 'timezone' => 'Africa/Kigali'];
    private FakeTutorRepository $repo;
    private TutorService $s;
    private DateTimeImmutable $now;
    private ?int $conv = null;

    protected function setUp(): void
    {
        require_once dirname(__DIR__, 2) . '/src/Core/functions.php';
        $this->repo = new FakeTutorRepository();
        $this->s = new TutorService($this->repo, new LocalCoach(SeedCatalog::get()), new UsageGuard($this->repo, 20.0, 2_000_000), LocalCoach::MODEL, 'medium', SeedTutor::theory());
        $this->now = new DateTimeImmutable('2026-12-13 08:00:00', new DateTimeZone('UTC'));
    }

    private function ask(string $q): string
    {
        if ($this->conv === null) {
            $id = $this->s->start(self::USER, $q);
            $this->assertIsInt($id);
            $this->conv = $id;
        } else {
            $this->assertNull($this->s->send(self::USER, $this->conv, $q));
        }
        $this->assertSame(['state' => 'done'], $this->s->run(self::USER, $this->conv, $this->now));
        $msgs = $this->repo->messages($this->conv);
        $last = $msgs[count($msgs) - 1];
        $this->assertSame('assistant', $last['role']);
        $text = implode("\n", array_column(array_filter($last['content'], static fn (array $b): bool => $b['type'] === 'text'), 'text'));
        // Every widget in an answer must pass the same check the page uses to draw it.
        foreach (explode("\n", $text) as $line) {
            if (preg_match(Markdown::WIDGET_LINE, trim($line), $m) === 1) {
                Widgets::build($m[1], Markdown::attributes($m[2]), SeedCatalog::get());
            }
        }
        return $text;
    }

    public function testSpellsAChordFromTheTheoryEngine(): void
    {
        $a = $this->ask('What notes are in F#m7b5?');
        $this->assertStringContainsString('**F#m7b5** (F# half-diminished 7) is **F# A C E**', $a);
        $this->assertStringContainsString('Guide tones: **A** and **E**', $a);
        $this->assertStringContainsString('**F# Locrian** (F# G A B C D E)', $a);
        $this->assertStringContainsString('[[fretboard root=F# chord=m7b5]]', $a);
        $this->assertSame([], $this->repo->usage, 'nothing is billed');
    }

    public function testAFollowUpInAnotherKeyKeepsTheSpellingRight(): void
    {
        $this->ask('What notes are in F#m7b5?');
        $this->assertStringContainsString('is **Bb Db Fb Ab**', $this->ask('and in Bb?'));
    }

    public function testScaleChoicesOverAChord(): void
    {
        $a = $this->ask('What should I play over G7?');
        $this->assertStringContainsString('Scales for soloing over it, best first:', $a);
        $this->assertStringContainsString('- **G Mixolydian** (G A B C D E F)', $a);
        $this->assertStringContainsString('[[fretboard root=G scale=mixolydian]]', $a);
    }

    public function testComparesTwoModes(): void
    {
        $a = $this->ask('When should I use Dorian and when Aeolian over a minor chord?');
        $this->assertStringContainsString('| A Dorian | A B C D E F# G | 1 2 b3 4 5 6 b7 |', $a);
        $this->assertStringContainsString('A Dorian has **6** where A Natural minor (Aeolian) has **b6**', $a);
    }

    public function testNamesNotes(): void
    {
        $this->assertStringContainsString('C E G Bb is **C7**.', $this->ask('What chord is C E G Bb?'));
    }

    public function testAnalysesAProgressionAndExplainsTheIdea(): void
    {
        $a = $this->ask('How do I target guide tones over a ii-V-I in Bb?');
        $this->assertStringContainsString('| Cm7 | ii | C Eb G Bb | Eb Bb | C Dorian |', $a);
        $this->assertStringContainsString('| F7 | V | F A C Eb | A Eb | F Mixolydian |', $a);
        $this->assertStringContainsString('[[backing progression=major-ii-v-i key=Bb tempo=80]]', $a);
        $this->assertStringContainsString('**Guide tones.** The guide tones of a chord are its 3rd and 7th.', $a);
        $f = $this->ask('and in F?');
        $this->assertStringContainsString('| Gm7 | ii | G Bb D F |', $f);
    }

    public function testFindsLessons(): void
    {
        $this->repo->lessons = [
            ['slug' => 'bends-in-tune', 'title' => 'Bends in tune', 'summary' => 'Bend to an exact pitch.', 'level' => 2, 'pillar' => 'soloing', 'track' => 'Lead technique', 'status' => null, 'completed_at' => null, 'teaches' => 'tech-bends'],
            ['slug' => 'three-note-melodies', 'title' => 'Three notes, real melodies', 'summary' => 'Melodies from three notes.', 'level' => 1, 'pillar' => 'soloing', 'track' => 'T', 'status' => null, 'completed_at' => null, 'teaches' => ''],
        ];
        $a = $this->ask('Is there a lesson on bends?');
        $this->assertStringContainsString('**Bends.**', $a);
        $this->assertStringContainsString('[Bends in tune](/lessons/bends-in-tune)', $a);
        $this->assertStringNotContainsString('three-note-melodies', $a);
    }

    public function testAnswersHowToPractiseWithTheLearnersOwnData(): void
    {
        $this->repo->plan = ['days_mask' => 0b0010101, 'sessions_per_day' => 3, 'session_minutes' => 30];
        $this->repo->sessions[] = ['session_date' => '2026-12-07', 'slot' => 1, 'status' => 'done', 'focus' => 'soloing', 'key_root' => 'C', 'actual_minutes' => 30];
        $a = $this->ask('what to do to be efficient with my practice');
        $this->assertStringContainsString('### Getting more from each practice session', $a);
        $this->assertStringContainsString('**One clear goal per block.**', $a);
        $this->assertStringContainsString('### In your practice', $a);
        $this->assertStringContainsString('Your plan: 3 days a week (Monday, Wednesday and Friday), 3 sessions of 30 minutes.', $a);
        $this->assertStringNotContainsString("I am the app's built-in coach", $a);
    }

    public function testExplainsWhatItCanDoWhenItCannotRead(): void
    {
        $this->assertStringContainsString("I am the app's built-in coach.", $this->ask('Tell me a joke'));
    }

    public function testAnalysesProgressFromTheLearnersData(): void
    {
        $this->repo->plan = ['days_mask' => 0b0010101, 'sessions_per_day' => 3, 'session_minutes' => 30];
        foreach (['2026-12-07', '2026-12-09', '2026-12-11'] as $d) {
            $this->repo->sessions[] = ['session_date' => $d, 'slot' => 1, 'status' => 'done', 'focus' => 'soloing', 'key_root' => 'C', 'actual_minutes' => 30];
        }
        $this->repo->items = [
            ['session_date' => '2026-12-07', 'item_code' => 'b', 'title' => 'Bends in time', 'skill_code' => 'tech-bends', 'skill_name' => 'Bends', 'pillar' => 'soloing', 'measure' => 'bpm', 'target_value' => 80.0, 'result_value' => 70.0, 'completed' => true],
            ['session_date' => '2026-12-11', 'item_code' => 'b', 'title' => 'Bends in time', 'skill_code' => 'tech-bends', 'skill_name' => 'Bends', 'pillar' => 'soloing', 'measure' => 'bpm', 'target_value' => 80.0, 'result_value' => 76.0, 'completed' => true],
        ];
        $a = $this->ask('How am I doing?');
        $this->assertStringContainsString('### Your last four weeks', $a);
        $this->assertStringContainsString('Sessions finished: **3** of 9 your plan asked for so far (33%)', $a);
        $this->assertStringContainsString('| Bends in time | 2 | 70 BPM | 76 BPM | 76 BPM | 80 BPM | rising |', $a);
        $this->assertStringContainsString('**Bends in time**: best 76 BPM, target 80 BPM (rising).', $a);
        $this->assertSame([], $this->repo->usage);
    }
}
