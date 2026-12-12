<?php

declare(strict_types=1);

namespace Tests;

use App\Modules\Practice\Backing;
use App\Modules\Practice\Drills;
use App\Modules\Practice\EarQuiz;
use App\Modules\Practice\Planner;
use App\Modules\Practice\PracticeService;
use App\Modules\Practice\WeekPlan;
use App\Theory\Pitch;
use PHPUnit\Framework\TestCase;
use Tests\Support\SeedCandidates;
use Tests\Support\SeedReader;

/** What the planner chooses, and that every drill and backing it can produce is real and spells correctly. */
final class PracticePlannerTest extends TestCase
{
    private const PILLARS = ['soloing', 'harmony', 'scales_modes', 'fretboard', 'ear', 'styles'];
    private const TODAY = '2026-12-14';

    /** @return array<string,array<string,mixed>> */
    private static function chordTypes(): array
    {
        $out = [];
        foreach (SeedReader::chordTypes() as $c) {
            $out[$c['code']] = ['code' => $c['code'], 'symbol' => $c['symbol'], 'formula' => $c['formula']];
        }
        return $out;
    }

    /** @param array<int,array<string,mixed>> $skills */
    private static function week(array $skills, int $mask = WeekPlan::DEFAULT_MASK): array
    {
        $layout = WeekPlan::layout($mask, self::PILLARS);
        return Planner::day($skills, $layout[0], self::TODAY, [], SeedCandidates::progressions());
    }

    public function testAFreshDayHasFourTimedBlocksInEverySession(): void
    {
        $day = self::week(SeedCandidates::all());
        $this->assertSame([1, 2, 3], array_keys($day));
        foreach ($day as $slot => $s) {
            $this->assertSame(['warmup', 'main', 'apply', 'review'], array_column($s['items'], 'block'), "session {$slot}");
            $this->assertSame(30, array_sum(array_column($s['items'], 'minutes')));
            $this->assertSame([1, 2, 3, 4], array_column($s['items'], 'position'));
            foreach ($s['items'] as $it) {
                $this->assertNotSame('', $it['reason']);
                $this->assertNotEmpty($it['steps']);
                $this->assertLessThanOrEqual(255, mb_strlen($it['reason']));
            }
        }
        $this->assertSame('technique', $day[1]['items'][0]['category']);
        $this->assertSame('soloing', $day[1]['focus']);
        $this->assertSame('improvisation', $day[1]['items'][2]['category']);
        $this->assertNotNull($day[1]['items'][2]['backing'], 'apply always has a backing track');
        $this->assertSame('ear-intervals', $day[1]['items'][3]['skill_code'], 'odd sessions review with an ear quiz');
    }

    public function testNoSkillTwiceInADayExceptQuizzes(): void
    {
        $day = self::week(SeedCandidates::all());
        $codes = [];
        foreach ($day as $s) {
            foreach ($s['items'] as $it) {
                if ($it['quiz'] === null && $it['block'] !== 'apply') {
                    $codes[] = $it['skill_code'];
                }
            }
        }
        $this->assertSame($codes, array_values(array_unique($codes)));
    }

    public function testCurriculumOrderStartsWithTheBasics(): void
    {
        $day = self::week(SeedCandidates::all());
        $this->assertSame('tech-slides', $day[1]['items'][0]['skill_code']);
        $this->assertSame('solo-phrasing', $day[1]['items'][1]['skill_code']);
        $this->assertSame('chord-maj', $day[2]['items'][1]['skill_code']);
        $this->assertSame('fb-note-names', $day[3]['items'][1]['skill_code']);
    }

    public function testASkillUnderwayIsCarriedOnUntilPractising(): void
    {
        $skills = SeedCandidates::all(['chord-m7b5' => ['practice_count' => 1, 'practice_days' => 1, 'last_practised' => '2026-12-11']]);
        $main = self::week($skills)[2]['items'][1];
        $this->assertSame('chord-m7b5', $main['skill_code']);
        $this->assertStringContainsString('1 of 3 practice items, on 1 of 2 different days', $main['reason']);
        $this->assertSame('minor-ii-v-i', $main['backing']['progression'], 'a progression that uses the chord');
    }

    public function testLessonsComeFirstAndAreStartedInTheMainBlock(): void
    {
        $lesson = ['slug' => 'three-note-melodies', 'title' => 'Three notes, real melodies', 'status' => null, 'role' => 'teaches', 'order' => 2000010,
            'backing' => ['progression' => 'dorian-vamp', 'key' => 'A', 'tempo' => 80]];
        $skills = SeedCandidates::all(['impro-level-1' => ['lesson' => $lesson]]);
        $s1 = self::week($skills)[1]['items'];
        $this->assertSame('impro-level-1', $s1[1]['skill_code']);
        $this->assertSame('Start the lesson: Three notes, real melodies', $s1[1]['title']);
        $this->assertSame('three-note-melodies', $s1[1]['lesson_slug']);
        $this->assertSame('A', $s1[1]['backing']['key'], 'the lesson\'s own backing');
        $this->assertSame('impro-level-1', $s1[2]['skill_code'], 'apply uses the same skill over the same track');

        $lesson['status'] = 'completed';
        $skills = SeedCandidates::all(['impro-level-1' => ['lesson' => $lesson, 'level' => 1]]);
        $main = self::week($skills)[1]['items'][1];
        $this->assertSame('Three notes, real melodies: practical exercise', $main['title']);
        $this->assertStringContainsString('Introduced by its lesson', $main['reason']);
    }

    public function testReviewsDueComeFirstInTheReviewBlock(): void
    {
        $skills = SeedCandidates::all(['chord-maj7' => ['level' => 4, 'next_review_at' => '2026-12-01', 'last_practised' => '2026-11-01']]);
        $review = self::week($skills)[1]['items'][3];
        $this->assertSame('chord-maj7', $review['skill_code']);
        $this->assertStringStartsWith('Review due', $review['reason']);
    }

    public function testHarmonyAlternatesChordsAndProgressions(): void
    {
        $skills = SeedCandidates::all();
        $layout = WeekPlan::layout(WeekPlan::DEFAULT_MASK, self::PILLARS);
        $a = Planner::day($skills, $layout[0], self::TODAY, ['harmony' => 0], SeedCandidates::progressions());
        $b = Planner::day($skills, $layout[0], self::TODAY, ['harmony' => 1], SeedCandidates::progressions());
        $this->assertStringStartsWith('chord-', $a[2]['items'][1]['skill_code']);
        $this->assertStringStartsWith('prog-', $b[2]['items'][1]['skill_code']);
    }

    public function testStylesFallBackToStyleProgressionsUntilStyleLessonsExist(): void
    {
        $friday = WeekPlan::layout(WeekPlan::DEFAULT_MASK, self::PILLARS)[4];
        $this->assertSame('styles', $friday[3]);
        $main = Planner::day(SeedCandidates::all(), $friday, self::TODAY, [], SeedCandidates::progressions())[3]['items'][1];
        $this->assertStringStartsWith('prog-', $main['skill_code']);
        $this->assertStringStartsWith('Style practice on a ', $main['reason']);
        $this->assertStringContainsString(' groove: ', $main['title']);

        $style = ['id' => 999, 'code' => 'style-latin', 'name' => 'Latin', 'kind' => 'style', 'pillar' => 'styles', 'sort_order' => 1,
            'level' => 0, 'next_review_at' => null, 'practice_count' => 0, 'practice_days' => 0, 'last_practised' => null,
            'chord' => null, 'scale' => null, 'progression' => null,
            'lesson' => ['slug' => 'salsa', 'title' => 'Salsa montuno', 'status' => null, 'role' => 'teaches', 'order' => 6000010, 'backing' => null]];
        $main = Planner::day([...SeedCandidates::all(), $style], $friday, self::TODAY, [], SeedCandidates::progressions())[3]['items'][1];
        $this->assertSame('style-latin', $main['skill_code'], 'a style lesson takes over');
    }

    public function testNewSkillsWithoutContentAreNeverScheduled(): void
    {
        $new = ['id' => 998, 'code' => 'tech-muting', 'name' => 'Muting', 'kind' => 'technique', 'pillar' => 'soloing', 'sort_order' => 0,
            'level' => 0, 'next_review_at' => null, 'practice_count' => 5, 'practice_days' => 1, 'last_practised' => null,
            'chord' => null, 'scale' => null, 'progression' => null, 'lesson' => null];
        $this->assertNull(Drills::build($new, 'warmup'));
        $day = self::week([...SeedCandidates::all(), $new]);
        foreach ($day as $s) {
            $this->assertNotContains('tech-muting', array_column($s['items'], 'skill_code'));
        }
        // Once its lesson is published it is warmed up from the lesson.
        $new['lesson'] = ['slug' => 'muting-dead-notes', 'title' => 'Muting and dead notes', 'status' => null, 'role' => 'teaches', 'order' => 2000100, 'backing' => null];
        $item = Drills::build($new, 'warmup');
        $this->assertSame('muting-dead-notes', $item['lesson_slug']);
        $this->assertSame('tech-muting', self::week([...SeedCandidates::all(), $new])[1]['items'][0]['skill_code']);
    }

    public function testEverySeededSkillButOneHasSomethingToPractise(): void
    {
        $missing = [];
        foreach (SeedCandidates::all() as $s) {
            $block = $s['kind'] === 'technique' ? 'warmup' : 'main';
            if (Drills::build($s, $block) === null) {
                $missing[] = $s['code'];
            }
        }
        // Skills with no built-in drill must be taught by a lesson in content/, so the planner reaches them through it.
        $taught = [];
        foreach (glob(dirname(__DIR__, 2) . '/content/*/*.md') ?: [] as $file) {
            if (preg_match('/^teaches:\s*(.+)$/m', (string) file_get_contents($file), $m) === 1) {
                foreach (preg_split('/\s*,\s*/', trim($m[1])) ?: [] as $code) {
                    $taught[$code] = true;
                }
            }
        }
        // Style skills without a lesson are covered by the style-progression fallback (see the styles test).
        $orphans = array_values(array_filter($missing, static fn (string $c): bool => !isset($taught[$c]) && !str_starts_with($c, 'style-')));
        $this->assertSame(['ear-progressions'], $orphans, 'only progressions by ear waits for its lesson');
    }

    public function testEveryBackingSpellsInEveryKeyOfTheDay(): void
    {
        $types = self::chordTypes();
        $progs = [];
        foreach (SeedCandidates::progressions() as $p) {
            $progs[$p['code']] = $p;
        }
        $specs = [];
        foreach (array_keys($progs) as $code) {
            $specs[] = ['progression' => $code, 'key' => '{key}', 'tempo' => 80];
        }
        foreach (SeedCandidates::all() as $s) {
            $b = Planner::backingFor($s, SeedCandidates::progressions());
            if ($b !== null) {
                $specs[] = $b;
            }
        }
        $this->assertGreaterThan(40, count($specs));
        foreach (Backing::KEYS as $key) {
            foreach ($specs as $spec) {
                $m = Backing::build($spec, $key, $types, $progs);
                $label = json_encode($spec) . " in {$key}";
                $this->assertNotNull($m, $label);
                $this->assertContains($m['key'], Pitch::ROOTS, $label);
                $this->assertSame(Pitch::parse($key)['pc'], Pitch::parse($m['key'])['pc'], $label);
                foreach ($m['chords'] as $c) {
                    $this->assertDoesNotMatchRegularExpression('/(##|bb|♭♭|♯♯|𝄫|𝄪)/u', $c['symbol'], $label . ' spells ' . $c['symbol']);
                    $this->assertGreaterThanOrEqual(40, $c['tones']['bass']);
                }
            }
        }
        // Minor keys read with sharps where that is the usual spelling.
        $this->assertSame('C#', Backing::build(['progression' => 'blues-minor', 'key' => '{key}'], 'Db', $types, $progs)['key']);
        $this->assertSame('Db', Backing::build(['progression' => 'i-iv-v', 'key' => '{key}'], 'Db', $types, $progs)['key']);
        $vamp = Backing::build(['vamp' => 'm7b5', 'key' => '{key}', 'scale_name' => 'Locrian'], 'B', $types, $progs);
        $this->assertSame('Bm7♭5 vamp for B Locrian', $vamp['title']);
    }

    public function testKeysOfTheDayVisitAllTwelve(): void
    {
        $pcs = [];
        for ($i = 0; $i < 12; $i++) {
            $pcs[] = Pitch::parse(Backing::keyOfDay($i))['pc'];
        }
        sort($pcs);
        $this->assertSame(range(0, 11), $pcs);
        $this->assertSame('C', Backing::keyOfDay(12));
        $this->assertSame('F', Backing::keyOfDay(1), 'round the cycle of fourths');
    }

    public function testLessonBackingTagIsRead(): void
    {
        $this->assertSame(
            ['progression' => 'blues-12-bar', 'key' => 'A', 'tempo' => 90],
            Backing::fromLessonSection("Loop it.\n\n[[backing progression=blues-12-bar key=A tempo=90 caption=\"Twelve bars\"]]\n")
        );
        $this->assertNull(Backing::fromLessonSection('No widget here.'));
    }

    public function testKeyPlaceholdersAreFilled(): void
    {
        $this->assertSame('B♭ Dorian', PracticeService::fill('{key} Dorian', 'Bb'));
        $item = Drills::build(SeedCandidates::all()[0], 'main');
        $this->assertSame('/fretboard?root={key}&shape=chord%3Amaj#voicings', $item['links'][0]['href']);
    }

    public function testEarQuizChecksAnswers(): void
    {
        $this->assertSame(['interval', 'interval:P5:asc', true], EarQuiz::check('interval', 'P5', 'P5', 50));
        $this->assertSame(['interval', 'interval:P5:asc', false], EarQuiz::check('interval', 'P5', 'P4', 50));
        $this->assertSame(['chord_quality', 'quality:m7b5', true], EarQuiz::check('chord_quality', 'm7b5', 'm7b5', 48));
        $this->assertNull(EarQuiz::check('interval', 'P9', 'P5', 50));
        $this->assertNull(EarQuiz::check('chord_quality', '7alt', '7alt', 48));
        $this->assertNull(EarQuiz::check('interval', 'P5', 'P5', 10));
        $m = EarQuiz::model('chord_quality', self::chordTypes(), static fn (string $f): array => array_map(
            static fn (\App\Theory\Interval $i): int => $i->semitones(),
            \App\Theory\Formula::parse($f)
        ));
        $byCode = array_column($m['choices'], 'semitones', 'code');
        $this->assertSame([0, 3, 6, 10], $byCode['m7b5']);
        $this->assertSame([0, 4, 8], $byCode['aug']);
        $this->assertCount(12, EarQuiz::model('interval', [], static fn () => [])['choices']);
    }
}
