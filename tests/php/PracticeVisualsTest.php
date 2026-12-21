<?php

declare(strict_types=1);

namespace Tests;

use App\Modules\Lessons\Widgets;
use App\Modules\Practice\Backing;
use App\Modules\Practice\Drills;
use App\Modules\Practice\Guide;
use App\Modules\Practice\Planner;
use App\Modules\Practice\Visuals;
use PHPUnit\Framework\TestCase;
use Tests\Support\SeedCandidates;
use Tests\Support\SeedCatalog;

/** Tab, fretboard and chord pictures for practice items, and the plain-words guide. */
final class PracticeVisualsTest extends TestCase
{
    /** Skills whose practice is a quiz or work away from the guitar, so they have no picture. */
    private const NO_PICTURE = ['ear-intervals', 'ear-chord-quality', 'ear-transcription'];

    public function testEveryBuiltInDrillHasPicturesThatPassTheTheoryChecksInAllKeys(): void
    {
        $c = SeedCatalog::get();
        $progs = SeedCandidates::progressions();
        $checked = 0;
        foreach (SeedCandidates::all() as $s) {
            foreach (Drills::BLOCKS as $b) {
                $backing = $b === 'apply' ? ['progression' => 'blues-12-bar', 'key' => '{key}', 'tempo' => 80] : null;
                $item = Drills::build($s, $b, $backing);
                if ($item === null) {
                    continue;
                }
                $item['backing'] ??= $b === 'main' ? Planner::backingFor($s, $progs) : null;
                foreach (Backing::KEYS as $key) {
                    $it = [
                        'block' => $b, 'skill_code' => $s['code'], 'kind' => $s['kind'], 'chord_code' => $s['chord']['code'] ?? null,
                        'scale_code' => $s['scale']['code'] ?? null, 'exercise_code' => $item['code'], 'lesson_slug' => null, 'backing' => $item['backing'],
                    ];
                    $tags = Visuals::tags($it, $key, $c);
                    foreach ($tags as [$name, $attrs]) {
                        foreach ($attrs as $k => $v) {
                            $attrs[$k] = str_replace('{key}', $key, $v);
                        }
                        // Throws (and fails the test) if any note is wrong for its scale or chord.
                        Widgets::build($name, $attrs, $c);
                        $checked++;
                    }
                    if (!in_array($s['code'], self::NO_PICTURE, true)) {
                        $this->assertNotSame([], Visuals::forItem($it, $key, $c), "{$s['code']} {$b} in {$key} has no picture");
                    }
                }
            }
        }
        $this->assertGreaterThan(1000, $checked);
    }

    public function testTechniqueTabsAreTheDrillsInTheSteps(): void
    {
        $c = SeedCatalog::get();
        $it = ['block' => 'warmup', 'skill_code' => 'tech-slides', 'kind' => 'technique', 'chord_code' => null, 'scale_code' => null,
            'exercise_code' => 'drill:warmup:tech-slides', 'lesson_slug' => null, 'backing' => null];
        $m = Visuals::forItem($it, 'C', $c);
        $this->assertCount(3, $m);
        $this->assertSame('phrase', $m[0]['type']);
        $hammer = Visuals::forItem(['skill_code' => 'tech-legato'] + $it, 'C', $c);
        $this->assertCount(3, $hammer);
        $bends = Visuals::forItem(['skill_code' => 'tech-bends'] + $it, 'C', $c);
        $this->assertCount(3, $bends);
    }

    public function testOctavesStayLowOnTheNeckInEveryKey(): void
    {
        $c = SeedCatalog::get();
        foreach (Backing::KEYS as $key) {
            $tags = Visuals::tags(['block' => 'warmup', 'skill_code' => 'tech-octaves', 'kind' => 'technique', 'chord_code' => null, 'scale_code' => null,
                'exercise_code' => 'drill:warmup:tech-octaves', 'lesson_slug' => null, 'backing' => null], $key, $c);
            preg_match_all('/\/(\d+)/', $tags[0][1]['notes'], $m);
            $this->assertLessThanOrEqual(20, max(array_map('intval', $m[1])), $key);
        }
    }

    public function testLessonItemsShowTheLessonsExerciseWidgetsButNotItsBacking(): void
    {
        $c = SeedCatalog::get();
        $md = "Play this:\n\n[[phrase root=A scale=minor_pentatonic bpm=80 notes=\"3/7:1 s3/9:3\"]]\n\n[[backing progression=blues-12-bar key=A tempo=90]]\n";
        $it = ['block' => 'warmup', 'skill_code' => 'tech-slides', 'kind' => 'technique', 'chord_code' => null, 'scale_code' => null,
            'exercise_code' => 'lesson:slides:warmup:tech-slides', 'lesson_slug' => 'slides', 'backing' => null];
        $m = Visuals::forItem($it, 'C', $c, $md);
        $this->assertCount(1, $m);
        $this->assertSame('phrase', $m[0]['type']);
    }

    public function testEveryBlockHasAGuideAndTheLogFieldsAreExplained(): void
    {
        foreach (Drills::BLOCKS as $b) {
            $g = Guide::forItem($b, 'tech-bends', 'technique', 'drill:' . $b . ':tech-bends');
            $this->assertNotSame('', $g['how']);
            $this->assertNotNull($g['what']);
            $this->assertNotSame([], $g['mistakes']);
        }
        foreach (['chord', 'arpeggio', 'scale', 'mode', 'progression', 'improvisation', 'fretboard', 'ear', 'style'] as $kind) {
            $this->assertNotNull(Guide::forItem('main', 'x', $kind, 'drill:main:x')['what'], $kind);
        }
        $help = implode(' ', Guide::logHelp('bpm', 80.0));
        $this->assertStringContainsString('Fastest clean tempo', $help);
        $this->assertStringContainsString('Target', $help);
        $this->assertStringContainsString('I already play this well', $help);
        $this->assertStringNotContainsString('Target', implode(' ', Guide::logHelp('checklist', null)));
    }

    public function testALessonIdeaIsItsFirstPlainParagraphAndDescriptionsAreOneSentence(): void
    {
        $md = "[[fretboard root=A scale=minor_pentatonic]]\n\nThree notes are **enough** for a melody. Rhythm does the rest.\n\nSecond paragraph.";
        $html = \App\Modules\Practice\PracticeService::idea($md);
        $this->assertStringContainsString('<strong>enough</strong>', (string) $html);
        $this->assertStringNotContainsString('Second', (string) $html);
        $this->assertNull(\App\Modules\Practice\PracticeService::idea(''));
        $g = Guide::forItem('warmup', 'tech-slides', 'technique', 'drill:warmup:tech-slides');
        $this->assertSame(1, preg_match_all('/[.!?](\s|$)/', (string) $g['short']));
        $this->assertSame('Abc. Def.', Guide::firstSentence('Abc. Def.') . ' Def.');
    }

    public function testTimePerExerciseIsWrittenAsAShortNote(): void
    {
        $this->assertSame('Time per exercise: Ex 1 1:40, Ex 2 1:40, Ex 3 0:05', \App\Modules\Practice\PracticeService::exerciseTimes('100,100,5'));
        $this->assertNull(\App\Modules\Practice\PracticeService::exerciseTimes('100'));
        $this->assertNull(\App\Modules\Practice\PracticeService::exerciseTimes('1,a'));
        $this->assertNull(\App\Modules\Practice\PracticeService::exerciseTimes(null));
    }
}
