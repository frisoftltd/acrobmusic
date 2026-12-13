<?php

declare(strict_types=1);

namespace Tests;

use App\Modules\Tutor\Toolbox;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeTutorRepository;
use Tests\Support\SeedTutor;

final class TutorToolboxTest extends TestCase
{
    private const USER = ['id' => 7, 'display_name' => 'Alex', 'timezone' => 'Africa/Kigali'];

    private FakeTutorRepository $repo;
    private Toolbox $tools;
    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->repo = new FakeTutorRepository();
        $this->tools = new Toolbox(SeedTutor::theory(), $this->repo);
        $this->now = new DateTimeImmutable('2026-12-16 08:00:00', new DateTimeZone('UTC')); // a Wednesday
    }

    /** @param array<string,mixed> $input @return array{0:mixed,1:bool} */
    private function call(string $name, array $input = []): array
    {
        [$text, $error] = $this->tools->run($name, $input, self::USER, 3, $this->now);
        return [$error ? $text : json_decode($text, true, 64, JSON_THROW_ON_ERROR), $error];
    }

    public function testLearnerProfile(): void
    {
        $this->repo->skills = [
            ['code' => 'solo-phrasing', 'name' => 'Phrasing', 'kind' => 'improvisation', 'pillar' => 'soloing', 'level' => 2, 'practice_count' => 4, 'last_practised_at' => null, 'next_review_at' => '2026-12-15'],
            ['code' => 'solo-space', 'name' => 'Space', 'kind' => 'improvisation', 'pillar' => 'soloing', 'level' => 0, 'practice_count' => 0, 'last_practised_at' => null, 'next_review_at' => null],
            ['code' => 'chord-m7', 'name' => 'Minor 7', 'kind' => 'chord', 'pillar' => 'harmony', 'level' => 1, 'practice_count' => 0, 'last_practised_at' => null, 'next_review_at' => null],
        ];
        $this->repo->lessons = [
            ['slug' => 'three-note-melodies', 'title' => 'Three notes', 'summary' => null, 'level' => 1, 'pillar' => 'soloing', 'track' => 'T', 'status' => 'completed', 'completed_at' => '2026-12-10', 'teaches' => 'solo-phrasing'],
            ['slug' => 'call-and-response', 'title' => 'Call and response', 'summary' => null, 'level' => 1, 'pillar' => 'soloing', 'track' => 'T', 'status' => 'in_progress', 'completed_at' => null, 'teaches' => ''],
        ];
        $this->repo->plan = ['days_mask' => 0b0010101, 'sessions_per_day' => 3, 'session_minutes' => 30];
        $this->repo->sessions = [
            ['session_date' => '2026-12-14', 'slot' => 1, 'status' => 'done', 'focus' => 'soloing', 'key_root' => 'A', 'actual_minutes' => 30],
            ['session_date' => '2026-12-16', 'slot' => 1, 'status' => 'planned', 'focus' => 'harmony', 'key_root' => 'D', 'actual_minutes' => null],
            ['session_date' => '2026-12-07', 'slot' => 1, 'status' => 'done', 'focus' => 'soloing', 'key_root' => 'E', 'actual_minutes' => 30],
        ];
        [$p, $err] = $this->call('learner_profile');
        $this->assertFalse($err);
        $this->assertSame('Wednesday 16 December 2026', $p['today']);
        $this->assertSame(['Phrasing (solo-phrasing)'], $p['pillars'][0]['Practising']);
        $this->assertSame(1, $p['pillars'][0]['not_started']);
        $this->assertSame(['Minor 7 (chord-m7)'], $p['pillars'][1]['Introduced']);
        $this->assertSame(['Phrasing'], $p['reviews_due']);
        $this->assertSame(1, $p['lessons_completed']);
        $this->assertSame(['Call and response (/lessons/call-and-response)'], $p['lessons_in_progress']);
        $this->assertSame(['Monday', 'Wednesday', 'Friday'], $p['practice_plan']['usual_days']);
        $this->assertSame(1, $p['practice_plan']['this_week_sessions_done'], 'last week does not count');
        $this->assertSame('D', $p['practice_plan']['key_of_the_day']);
    }

    public function testCheckWidgets(): void
    {
        [$r] = $this->call('check_widgets', ['widgets' => [
            '[[fretboard root=A scale=dorian position=3nps-1]]',
            '[[backing progression=blues-12-bar key=A tempo=80]]',
            '[[fretboard root=A scale=klingon]]',
            'not a tag',
            '[[phrase root=A scale=minor_pentatonic chords="Am7:4" bpm=80 notes="3/5:1 3/7:1 2/5:1 2/6:1"]]',
        ]]);
        $this->assertSame([true, true, false, false, false], array_column($r['results'], 'ok'));
        $this->assertStringContainsString('2/6', $r['results'][4]['error'], 'B string fret 6 is F, not in A minor pentatonic or Am7');
    }

    public function testFindLessons(): void
    {
        $this->repo->lessons = [
            ['slug' => 'a', 'title' => 'A', 'summary' => null, 'level' => 1, 'pillar' => 'soloing', 'track' => 'T', 'status' => null, 'completed_at' => null, 'teaches' => 'x'],
            ['slug' => 'b', 'title' => 'B', 'summary' => null, 'level' => 1, 'pillar' => 'harmony', 'track' => 'T', 'status' => null, 'completed_at' => null, 'teaches' => 'y'],
        ];
        [$r] = $this->call('find_lessons', ['pillar' => 'harmony']);
        $this->assertSame(['/lessons/b'], array_column($r['lessons'], 'link'));
        $this->assertSame('not started', $r['lessons'][0]['learner_status']);
    }

    public function testSavesAValidLessonAsADraft(): void
    {
        $file = (string) file_get_contents(dirname(__DIR__, 2) . '/content/soloing/01-three-note-melodies.md');
        $file = str_replace('slug: three-note-melodies', 'slug: tutor-three-notes', $file);
        [$r, $err] = $this->call('save_draft_lesson', ['lesson_file' => $file]);
        $this->assertFalse($err, is_string($r) ? $r : '');
        $this->assertTrue($r['saved']);
        $this->assertSame('/tutor/drafts/1', $r['draft_link']);
        $this->assertGreaterThan(0, $r['widgets_checked']);
        $d = $this->repo->drafts[1];
        $this->assertSame(3, $d['conversationId']);
        $this->assertSame(1, $d['trackId']);
        $this->assertCount(8, $d['sections']);
        $this->assertSame('tutor-three-notes', $d['meta']['slug']);
    }

    public function testRefusesALessonWithAWrongWidgetAndSavesNothing(): void
    {
        $file = (string) file_get_contents(dirname(__DIR__, 2) . '/content/soloing/01-three-note-melodies.md');
        $file = str_replace('## Fretboard', "## Fretboard\n\n[[fretboard root=A scale=no_such_scale]]", $file);
        [$r, $err] = $this->call('save_draft_lesson', ['lesson_file' => $file]);
        $this->assertTrue($err);
        $this->assertStringContainsString('Nothing was saved', $r);
        $this->assertStringContainsString('no_such_scale', $r);
        $this->assertSame([], $this->repo->drafts);

        [$r, $err] = $this->call('save_draft_lesson', ['lesson_file' => "no front matter"]);
        $this->assertTrue($err);
        $this->assertSame([], $this->repo->drafts);
    }

    public function testUnknownToolsAndBadInput(): void
    {
        $this->assertSame(['Unknown tool rm_rf', true], $this->tools->run('rm_rf', [], self::USER, null, $this->now));
        $this->assertTrue($this->tools->run('chord_notes', ['root' => 5], self::USER, null, $this->now)[1]);
        $this->assertTrue($this->tools->run('identify_chord', ['notes' => 'C E G'], self::USER, null, $this->now)[1]);
    }

    public function testDays(): void
    {
        $this->assertSame(['Tuesday', 'Thursday', 'Sunday'], Toolbox::days(0b1001010));
        $this->assertSame([], Toolbox::days(0));
    }
}
