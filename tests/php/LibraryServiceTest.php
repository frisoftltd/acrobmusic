<?php

declare(strict_types=1);

namespace Tests;

use App\Modules\Library\LibraryService;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeLibraryRepository;
use Tests\Support\SeedReader;
use UnexpectedValueException;

final class LibraryServiceTest extends TestCase
{
    private function repo(): FakeLibraryRepository
    {
        $repo = new FakeLibraryRepository();
        $repo->pillars = [
            ['id' => 2, 'code' => 'soloing', 'name' => 'Melodic soloing', 'priority' => 1],
            ['id' => 5, 'code' => 'styles', 'name' => 'Musical styles', 'priority' => 6],
        ];
        return $repo;
    }

    private function service(FakeLibraryRepository $repo): LibraryService
    {
        return new LibraryService($repo);
    }

    private function skill(int $id, string $code, string $kind, int $sort, int $pillar = 2, string $name = ''): array
    {
        return ['id' => $id, 'code' => $code, 'name' => $name ?: $code, 'kind' => $kind, 'pillar_id' => $pillar, 'sort_order' => $sort];
    }

    public function testUnknownCodesGiveNull(): void
    {
        $svc = $this->service($this->repo());
        $this->assertNull($svc->pillarPage(1, 'nope'));
        $this->assertNull($svc->skillPage(1, 'nope'));
    }

    public function testPillarPageGroupsKindsInTheSpecifiedOrderAndSortsWithinAGroup(): void
    {
        $repo = $this->repo();
        // Deliberately shuffled kinds and sort orders
        $repo->skills = [
            $this->skill(1, 'style-a', 'style', 1),
            $this->skill(2, 'ear-a', 'ear', 1),
            $this->skill(3, 'scale-b', 'scale', 20),
            $this->skill(4, 'scale-a', 'scale', 10),
            $this->skill(5, 'solo-b', 'improvisation', 20),
            $this->skill(6, 'solo-a', 'improvisation', 10),
            $this->skill(7, 'tech-a', 'technique', 5),
            $this->skill(8, 'arp-a', 'arpeggio', 500),
            $this->skill(9, 'chord-a', 'chord', 10),
            $this->skill(10, 'prog-a', 'progression', 900),
            $this->skill(11, 'mode-a', 'mode', 10),
            $this->skill(12, 'fret-a', 'fretboard', 10),
        ];
        $page = $this->service($repo)->pillarPage(1, 'soloing');

        $this->assertSame(
            ['improvisation', 'technique', 'chord', 'arpeggio', 'progression', 'scale', 'mode', 'fretboard', 'ear', 'style'],
            array_column($page['groups'], 'kind')
        );
        $this->assertSame(
            ['Improvisation', 'Technique', 'Chords', 'Arpeggios', 'Progressions', 'Scales', 'Modes', 'Fretboard', 'Ear training', 'Styles'],
            array_column($page['groups'], 'heading')
        );
        $byKind = array_column($page['groups'], 'skills', 'kind');
        $this->assertSame(['solo-a', 'solo-b'], array_column($byKind['improvisation'], 'code'));
        $this->assertSame(['scale-a', 'scale-b'], array_column($byKind['scale'], 'code'));
        $this->assertNull($page['emptyMessage']);
    }

    public function testOnlyKindsWithSkillsAreShown(): void
    {
        $repo = $this->repo();
        $repo->skills = [$this->skill(1, 'solo-a', 'improvisation', 1), $this->skill(2, 'ear-a', 'ear', 1)];
        $page = $this->service($repo)->pillarPage(1, 'soloing');
        $this->assertSame(['improvisation', 'ear'], array_column($page['groups'], 'kind'));
    }

    public function testPillarWithoutSkillsShowsItsEmptyMessageAndAZeroRing(): void
    {
        $page = $this->service($this->repo())->pillarPage(1, 'styles');
        $this->assertSame(
            'No skills are defined for this pillar yet. Style tracks arrive with the lesson engine (build step 6).',
            $page['emptyMessage']
        );
        $this->assertSame([], $page['groups']);
        $this->assertSame(0, $page['skillTotal']);
        $this->assertSame(0, $page['ringPercent']);
    }

    public function testRingAndLevelsOnThePillarPage(): void
    {
        $repo = $this->repo();
        $repo->skills = [$this->skill(1, 'a', 'improvisation', 1), $this->skill(2, 'b', 'improvisation', 2)];
        $repo->levels = ['a' => 4, 'b' => 2];
        $page = $this->service($repo)->pillarPage(1, 'soloing');
        $this->assertSame(75, $page['ringPercent']);
        $this->assertSame(2, $page['skillTotal']);
        $this->assertSame('Practising', $page['groups'][0]['skills'][1]['levelLabel']);
    }

    public function testSkillLinksAreRawUrlEncoded(): void
    {
        $this->assertSame('/skills/chord-7%235', LibraryService::skillHref('chord-7#5'));
        $this->assertSame('/skills/chord-maj7%2311', LibraryService::skillHref('chord-maj7#11'));
        $this->assertSame('/pillars/scales_modes', LibraryService::pillarHref('scales_modes'));
    }

    public function testFormulaChipsAppearForChordsAndScalesOnly(): void
    {
        $repo = FakeLibraryRepository::fromSeed();
        $repo->skills[] = ['id' => 999, 'code' => 'solo-x', 'name' => 'Phrasing', 'kind' => 'improvisation', 'pillar_id' => 1, 'sort_order' => 1];
        $page = $this->service($repo)->pillarPage(1, 'harmony');
        $byKind = array_column($page['groups'], 'skills', 'kind');
        $maj7 = array_values(array_filter($byKind['chord'], static fn (array $s): bool => $s['code'] === 'chord-maj7'))[0];
        $this->assertSame(['1', '3', '5', '7'], array_column($maj7['chips'], 'token'));
        $this->assertSame(['root', 'third', 'fifth', 'seventh'], array_column($maj7['chips'], 'role'));
        $this->assertSame([], $byKind['improvisation'][0]['chips']);

        $scales = array_column($this->service($repo)->pillarPage(1, 'scales_modes')['groups'], 'skills', 'kind');
        $this->assertNotSame([], $scales['scale'][0]['chips']);
    }

    public function testNamesAreEscapedWhenRendered(): void
    {
        $repo = $this->repo();
        $repo->skills = [$this->skill(1, 'solo-a', 'improvisation', 1, 2, '<script>alert(1)</script>')];
        $page = $this->service($repo)->pillarPage(1, 'soloing');
        $html = (new \App\Core\View(dirname(__DIR__, 2) . '/templates'))->render('library/pillar', ['p' => $page]);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function testChordPage(): void
    {
        $repo = FakeLibraryRepository::fromSeed();
        $m7 = array_values(array_filter($repo->chordTypes, static fn (array $c): bool => $c['code'] === 'm7'))[0];
        $dorianId = array_values(array_filter($repo->scaleTypes, static fn (array $s): bool => $s['code'] === 'dorian'))[0]['id'];
        $repo->scaleOptions[$m7['id']] = [
            ['code' => 'dorian', 'name' => 'Dorian', 'preference' => 1, 'context' => 'ii chord in a major key'],
            ['code' => 'aeolian', 'name' => 'Natural minor', 'preference' => 2, 'context' => 'vi chord'],
        ];
        $page = $this->service($repo)->skillPage(1, 'chord-m7');
        $d = $page['detail'];

        $this->assertSame('chord', $d['type']);
        $this->assertSame('m7', $d['symbol']);
        $this->assertSame(['1', 'b3', '5', 'b7'], array_column($d['chips'], 'token'));
        $this->assertSame(['Root', 'minor 3rd', 'perfect 5th', 'minor 7th'], array_column($d['chips'], 'name'));
        $this->assertSame([0, 3, 7, 10], array_column($d['chips'], 'semitones'));
        $this->assertSame([false, true, false, true], array_column($d['chips'], 'essential'));
        $this->assertSame('/skills/scale-dorian', $d['scales'][0]['href']);
        $this->assertTrue($d['scales'][0]['firstChoice']);
        $this->assertFalse($d['scales'][1]['firstChoice']);
        $this->assertSame('Chord', $page['skill']['kindLabel']);
        $this->assertSame(LibraryService::NO_LESSONS, $page['lessonsMessage']);
        $this->assertSame(5, count($page['ladder']));
        $this->assertGreaterThan(0, $dorianId);
    }

    public function testMajorChordHasNoSymbolButIsStillDisplayable(): void
    {
        $page = $this->service(FakeLibraryRepository::fromSeed())->skillPage(1, 'chord-maj');
        $this->assertSame('', $page['detail']['symbol']);
        $html = (new \App\Core\View(dirname(__DIR__, 2) . '/templates'))->render('library/skill', ['k' => $page]);
        $this->assertStringContainsString('none (a plain major chord is written as its root alone)', $html);
    }

    public function testModePageLinksToItsParentAndSiblings(): void
    {
        $page = $this->service(FakeLibraryRepository::fromSeed())->skillPage(1, 'scale-dorian');
        $d = $page['detail'];

        $this->assertSame('scale', $d['type']);
        $this->assertSame(2, $d['mode']['degree']);
        $this->assertSame('Major (Ionian)', $d['mode']['parentName']);
        $this->assertSame('/skills/scale-major', $d['mode']['parentHref']);
        $this->assertSame('Other modes of Major (Ionian)', $d['modesHeading']);
        $degrees = array_column($d['modes'], 'degree');
        $this->assertSame([1, 3, 4, 5, 6, 7], $degrees, 'every other mode of the parent, in degree order, without Dorian itself');
        $this->assertNotContains('Dorian', array_column($d['modes'], 'name'));
        $this->assertSame('W H W W W H W', implode(' ', $d['steps']));
    }

    public function testParentScaleListsItsModes(): void
    {
        $d = $this->service(FakeLibraryRepository::fromSeed())->skillPage(1, 'scale-major')['detail'];
        $this->assertNull($d['mode']);
        $this->assertSame('Modes of this scale', $d['modesHeading']);
        $this->assertContains('Dorian', array_column($d['modes'], 'name'));
        $this->assertSame('/skills/scale-dorian', $d['modes'][0]['href']);
    }

    public function testScaleWithNoModesHasNoModesSection(): void
    {
        $d = $this->service(FakeLibraryRepository::fromSeed())->skillPage(1, 'scale-major_pentatonic')['detail'];
        $this->assertNull($d['mode']);
        $this->assertNull($d['modesHeading']);
        $this->assertSame('W W W+H W W+H', implode(' ', $d['steps']));
    }

    public function testScaleListsTheChordsItFits(): void
    {
        $repo = FakeLibraryRepository::fromSeed();
        $lydian = array_values(array_filter($repo->scaleTypes, static fn (array $s): bool => $s['code'] === 'lydian'))[0];
        $repo->chordOptions[$lydian['id']] = [
            ['code' => 'maj7', 'name' => 'Major 7', 'symbol' => 'maj7', 'preference' => 1, 'context' => 'IV chord'],
            ['code' => 'maj', 'name' => 'Major triad', 'symbol' => '', 'preference' => 3, 'context' => 'IV triad'],
        ];
        $d = $this->service($repo)->skillPage(1, 'scale-lydian')['detail'];
        $this->assertSame('/skills/chord-maj7', $d['chords'][0]['href']);
        $this->assertTrue($d['chords'][0]['firstChoice']);
        $this->assertSame('maj', $d['chords'][1]['symbol']);
    }

    public function testProgressionPageTimeline(): void
    {
        $page = $this->service(FakeLibraryRepository::fromSeed())->skillPage(1, 'prog-minor-ii-v-i');
        $d = $page['detail'];

        $this->assertSame('progression', $d['type']);
        $this->assertSame(['ii', 'V', 'i'], array_column($d['timeline'], 'roman'));
        $this->assertSame(['m7b5', '7(b9)', 'm6'], array_column($d['timeline'], 'symbol'));
        $this->assertSame(['beats-4', 'beats-4', 'beats-8'], array_column($d['timeline'], 'class'));
        $this->assertSame('/skills/chord-m7b5', $d['timeline'][0]['href']);
        $this->assertSame('4 bars', $d['length']);
        $this->assertSame('4/4', $d['meter']);
    }

    public function testMajorChordInATimelineIsLabelledMaj(): void
    {
        $page = $this->service(FakeLibraryRepository::fromSeed())->skillPage(1, 'prog-i-iv-v');
        $this->assertContains('maj', array_column($page['detail']['timeline'], 'symbol'));
    }

    public function testTwelveBarBluesIsTwelveBars(): void
    {
        $d = $this->service(FakeLibraryRepository::fromSeed())->skillPage(1, 'prog-blues-12-bar')['detail'];
        $this->assertSame('12 bars', $d['length']);
    }

    public function testNon44MeterShowsBeatsInstead(): void
    {
        $repo = FakeLibraryRepository::fromSeed();
        $id = array_key_first($repo->progressions);
        $repo->progressions[$id]['meter'] = '3/4';
        $code = $repo->progressions[$id]['code'];
        $d = $this->service($repo)->skillPage(1, 'prog-' . $code)['detail'];
        $this->assertMatchesRegularExpression('/^\d+ beats$/', $d['length']);
    }

    public function testUnsupportedBeatCountThrowsAClearException(): void
    {
        $repo = FakeLibraryRepository::fromSeed();
        $id = array_key_first($repo->progressions);
        $code = $repo->progressions[$id]['code'];
        $repo->progressions[$id]['steps'] = json_encode([['deg' => '1', 'q' => 'maj', 'beats' => 3]]);
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('has 3 beats; the timeline supports 2, 4, 8 and 16');
        $this->service($repo)->skillPage(1, 'prog-' . $code);
    }

    public function testConceptSkillShowsTheNoteAndOnlyTheCommonPart(): void
    {
        $repo = $this->repo();
        $repo->skills = [$this->skill(1, 'solo-phrasing', 'improvisation', 1, 2, 'Melodic phrasing')];
        $repo->levels = ['solo-phrasing' => 3];
        $page = $this->service($repo)->skillPage(1, 'solo-phrasing');

        $this->assertSame('concept', $page['detail']['type']);
        $this->assertSame(LibraryService::CONCEPT_NOTE, $page['detail']['note']);
        $this->assertSame('Proficient', $page['skill']['levelLabel']);
        $this->assertSame(['done', 'done', 'done', 'current', 'todo'], array_column($page['ladder'], 'state'));
        $this->assertSame('/pillars/soloing', $page['pillar']['href']);
    }

    public function testPublishedLessonsAreListedWithoutLinks(): void
    {
        $repo = $this->repo();
        $repo->skills = [$this->skill(7, 'solo-a', 'improvisation', 1)];
        $repo->lessons[7] = [['title' => 'Phrasing basics', 'summary' => null, 'role' => 'teaches']];
        $page = $this->service($repo)->skillPage(1, 'solo-a');
        $this->assertNull($page['lessonsMessage']);
        $this->assertSame('Phrasing basics', $page['lessons'][0]['title']);
        $this->assertSame('Teaches this skill', $page['lessons'][0]['role']);
    }

    public function testContextAndNamesAreEscapedOnTheSkillPage(): void
    {
        $repo = FakeLibraryRepository::fromSeed();
        $m7 = array_values(array_filter($repo->chordTypes, static fn (array $c): bool => $c['code'] === 'm7'))[0];
        $repo->scaleOptions[$m7['id']] = [
            ['code' => 'dorian', 'name' => 'Dorian <b>', 'preference' => 1, 'context' => '<img src=x onerror=alert(1)>'],
        ];
        $page = $this->service($repo)->skillPage(1, 'chord-m7');
        $html = (new \App\Core\View(dirname(__DIR__, 2) . '/templates'))->render('library/skill', ['k' => $page]);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
        $this->assertStringContainsString('Dorian &lt;b&gt;', $html);
    }

    public function testEverySeededChordScaleAndProgressionPageBuildsAndRenders(): void
    {
        $repo = FakeLibraryRepository::fromSeed();
        $svc = $this->service($repo);
        $view = new \App\Core\View(dirname(__DIR__, 2) . '/templates');
        $count = 0;
        foreach ($repo->skills as $s) {
            $page = $svc->skillPage(1, $s['code']);
            $this->assertNotNull($page, $s['code']);
            $html = $view->render('library/skill', ['k' => $page]);
            $this->assertStringContainsString('Mastery ladder', $html, $s['code']);
            $count++;
        }
        $this->assertCount(33 + 28 + 15, $repo->skills);
        $this->assertSame(76, $count);
        $this->assertCount(15, SeedReader::progressions());
    }
}
