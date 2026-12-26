<?php

declare(strict_types=1);

namespace Tests;

use App\Modules\Fretboard\FretboardService;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeFretboardRepository;
use UnexpectedValueException;

final class FretboardServiceTest extends TestCase
{
    /** @param array<string,mixed> $query @return array<string,mixed> */
    private function page(array $query = [], ?FakeFretboardRepository $repo = null): array
    {
        return (new FretboardService($repo ?? FakeFretboardRepository::fromSeed()))->page(7, $query);
    }

    /** @param array<string,mixed> $page @return array<string,mixed> */
    private function data(array $page): array
    {
        return json_decode($page['json'], true, 512, JSON_THROW_ON_ERROR);
    }

    public function testEveryChordAndScaleIsOffered(): void
    {
        $p = $this->page();
        $d = $this->data($p);
        $this->assertCount(61, $d['shapes']);
        $this->assertCount(33, $p['shapeGroups']['Chords']);
        // Scales: the parents (major, melodic minor, harmonic minor), Aeolian, and the 7 non-modal scales.
        $this->assertCount(11, $p['shapeGroups']['Scales']);
        $this->assertCount(17, $p['shapeGroups']['Modes']);
        $this->assertSame(['Chords', 'Scales', 'Modes'], array_keys($p['shapeGroups']));
        $labels = array_column($p['shapeGroups']['Modes'], 'label', 'id');
        $this->assertSame('Dorian ♭2 · minor (mode 2 of Melodic minor)', $labels['scale:dorian_b2']);
        $this->assertSame('Half-diminished 7 (m7♭5)', array_column($p['shapeGroups']['Chords'], 'label', 'id')['chord:m7b5']);
        $this->assertSame('Major triad', array_column($p['shapeGroups']['Chords'], 'label', 'id')['chord:maj']);
    }

    public function testEveryShapeSaysMajorMinorOrNeither(): void
    {
        $by = array_column($this->data($this->page())['shapes'], null, 'id');
        $ids = static fn (string $q): array => array_keys(array_filter($by, static fn (array $s): bool => $s['quality'] === $q));
        $this->assertSame([
            'chord:min', 'chord:madd9', 'chord:m6', 'chord:m7', 'chord:mMaj7', 'chord:m9', 'chord:m11',
            'scale:dorian', 'scale:phrygian', 'scale:aeolian', 'scale:melodic_minor', 'scale:dorian_b2',
            'scale:harmonic_minor', 'scale:dorian_sharp4', 'scale:minor_pentatonic', 'scale:minor_blues',
        ], $ids('minor'));
        $this->assertSame([
            'chord:dim', 'chord:aug', 'chord:sus2', 'chord:sus4', 'chord:m7b5', 'chord:dim7', 'chord:7sus4', 'chord:7#5',
            'chord:maj7#5', 'chord:7b5', 'chord:7alt',
            'scale:locrian', 'scale:lydian_augmented', 'scale:locrian_sharp2', 'scale:altered', 'scale:locrian_sharp6',
            'scale:ionian_sharp5', 'scale:altered_bb7', 'scale:whole_tone', 'scale:dim_half_whole', 'scale:dim_whole_half',
        ], $ids('other'));
        $this->assertCount(61 - 16 - 21, $ids('major'));
        $this->assertSame('Blues scale · minor', $by['scale:minor_blues']['label']);
        $this->assertSame('Major blues', $by['scale:major_blues']['label']);
        $this->assertSame('Augmented', $by['chord:aug']['badge']);
        $this->assertSame('Diminished', $by['chord:m7b5']['badge']);
        $this->assertSame('Altered', $by['chord:7alt']['badge']);
        $this->assertSame('Neither major nor minor', $by['chord:sus4']['badge']);
    }

    public function testSwitchingMajorAndMinorLandsOnAShapeOfThatQuality(): void
    {
        $by = array_column($this->data($this->page())['shapes'], null, 'id');
        foreach ($by as $id => $s) {
            $this->assertSame(['major', 'minor', 'other'], array_keys($s['swap']), $id);
            $this->assertSame($id, $s['swap'][$s['quality']], "{$id} keeps itself");
            foreach ($s['swap'] as $quality => $target) {
                $this->assertSame($quality, $by[$target]['quality'], "{$id} to {$quality}");
                $this->assertSame($s['kind'], $by[$target]['kind'], "{$id} stays a {$s['kind']}");
            }
        }
        $this->assertSame('scale:major_blues', $by['scale:minor_blues']['swap']['major']);
        $this->assertSame('scale:minor_pentatonic', $by['scale:major_pentatonic']['swap']['minor']);
        $this->assertSame('scale:mixolydian', $by['scale:dorian']['swap']['major']);
        $this->assertSame('chord:m7', $by['chord:7']['swap']['minor']);
        $this->assertSame('scale:major', $by['scale:harmonic_minor']['swap']['major']);
    }

    public function testTheBluesScaleIsNamedAsMinorOnThePage(): void
    {
        $p = $this->page(['root' => 'B', 'shape' => 'scale:minor_blues']);
        $this->assertSame('minor', $p['quality']['value']);
        $this->assertSame('Minor', $p['quality']['badge']);
        $this->assertNull($this->page(['shape' => ''])['quality']);
    }

    public function testTuningsArriveAsMidiNumbersStandardFirst(): void
    {
        $d = $this->data($this->page());
        $this->assertSame('standard', $d['tunings'][0]['code']);
        $this->assertSame([40, 45, 50, 55, 59, 64], $d['tunings'][0]['strings']);
        $this->assertCount(5, $d['tunings']);
    }

    public function testDefaultsWithNoQuery(): void
    {
        $p = $this->page();
        $d = $this->data($p);
        $this->assertSame(['root' => null, 'shape' => null, 'tuning' => null, 'drill' => false, 'position' => null], $d['initial']);
        $this->assertSame(['root' => 'A', 'shape' => 'scale:minor_pentatonic', 'tuning' => 'standard'], $d['defaults']);
        $this->assertSame('A Minor pentatonic', $p['title']);
        $this->assertSame(['A · 1 root', 'C · ♭3 third', 'D · 4 colour tone', 'E · 5 fifth', 'G · ♭7 seventh'], array_column($p['legend'], 'text'));
    }

    public function testAValidQueryIsUsedAndSpelledOnTheServer(): void
    {
        $p = $this->page(['root' => 'E', 'shape' => 'chord:7#9', 'tuning' => 'drop-d']);
        $d = $this->data($p);
        $this->assertSame(['root' => 'E', 'shape' => 'chord:7#9', 'tuning' => 'drop-d', 'drill' => false, 'position' => null], $d['initial']);
        $this->assertSame('E7(♯9) · Dominant 7 sharp 9', $p['title']);
        $this->assertSame('E · 1 root', $p['legend'][0]['text']);
        $this->assertSame('F♯♯ · ♯9 extension', $p['legend'][4]['text']);
        $this->assertNull($p['suggest']);
    }

    public function testAnAwkwardKeySuggestsItsEnharmonic(): void
    {
        $p = $this->page(['root' => 'D#', 'shape' => 'scale:major']);
        $this->assertSame('E♭', $p['suggest']);
        $this->assertSame('D♯ Major (Ionian)', $p['title']);
    }

    public function testInvalidQueryValuesAreIgnored(): void
    {
        $d = $this->data($this->page(['root' => 'H', 'shape' => 'chord:nope', 'tuning' => ['x'], 'drill' => 'yes', 'position' => 'caged-X;drop']));
        $this->assertSame(['root' => null, 'shape' => null, 'tuning' => null, 'drill' => false, 'position' => null], $d['initial']);
        $d = $this->data($this->page(['shape' => '', 'drill' => '1']));
        $this->assertSame('', $d['initial']['shape'], 'empty shape = every note');
        $this->assertTrue($d['initial']['drill']);
    }

    public function testJsonCannotBreakOutOfTheScriptElement(): void
    {
        $repo = FakeFretboardRepository::fromSeed();
        $repo->tunings[0]['name'] = '</script><script>alert(1)</script>';
        $json = $this->page([], $repo)['json'];
        $this->assertStringNotContainsString('</script>', $json);
        $this->assertStringNotContainsString('<', $json);
        $this->assertSame('</script><script>alert(1)</script>', $this->data(['json' => $json])['tunings'][0]['name']);
    }

    public function testABadFormulaFailsLoudly(): void
    {
        $repo = FakeFretboardRepository::fromSeed();
        $repo->chords[] = ['code' => 'bad', 'name' => 'Bad', 'symbol' => 'x', 'family' => 'triad', 'formula' => '1 3 15'];
        $this->expectException(\InvalidArgumentException::class);
        $this->page([], $repo);
    }

    public function testNoTuningsFailsLoudly(): void
    {
        $repo = FakeFretboardRepository::fromSeed();
        $repo->tunings = [];
        $this->expectException(UnexpectedValueException::class);
        $this->page([], $repo);
    }

    public function testLinksEncodeCodesWithHashes(): void
    {
        $this->assertSame('/fretboard?shape=chord%3A7%235', FretboardService::href('chord', '7#5'));
        $this->assertSame('/fretboard?root=F%23&shape=scale%3Adorian', FretboardService::href('scale', 'dorian', 'F#'));
    }

    public function testAccountSettingsAreMappedAndOutOfRangeValuesFallBack(): void
    {
        $repo = FakeFretboardRepository::fromSeed();
        $repo->settings = ['tuning_code' => 'dadgad', 'fret_count' => 24, 'label_mode' => 'interval', 'left_handed' => 1];
        $p = $this->page([], $repo);
        $this->assertSame(['tuning' => 'dadgad', 'frets' => 24, 'labels' => 'intervals', 'lefty' => true], $this->data($p)['account']);
        $this->assertSame('dadgad', $p['selected']['tuning'], 'the account tuning is the starting tuning');
        $this->assertSame('drop-d', $this->page(['tuning' => 'drop-d'], $repo)['selected']['tuning'], 'a tuning in the link wins');

        $repo->settings = ['tuning_code' => null, 'fret_count' => 19, 'label_mode' => 'note', 'left_handed' => 0];
        $this->assertSame(['tuning' => 'standard', 'frets' => 15, 'labels' => 'notes', 'lefty' => false], $this->data($this->page([], $repo))['account']);
    }

    public function testSavingSettingsValidatesEveryField(): void
    {
        $repo = FakeFretboardRepository::fromSeed();
        $service = new FretboardService($repo);
        $ok = ['tuning' => 'drop-d', 'frets' => '24', 'labels' => 'intervals', 'lefty' => '1'];
        $this->assertNull($service->saveSettings(7, $ok));
        $this->assertSame([[7, 'drop-d', 24, 'interval', true]], $repo->saved);
        $bad = [
            ['tuning' => 'nope'], ['frets' => '13'], ['frets' => '24.0'], ['frets' => ['24']],
            ['labels' => 'none'], ['lefty' => 'yes'], ['lefty' => null],
        ];
        foreach ($bad as $change) {
            $this->assertNotNull($service->saveSettings(7, array_merge($ok, $change)), json_encode($change));
        }
        $this->assertCount(1, $repo->saved, 'nothing invalid was stored');
    }

    public function testAPositionIdIsPassedThroughForTheScript(): void
    {
        $d = $this->data($this->page(['shape' => 'scale:minor_pentatonic', 'position' => 'pent-2']));
        $this->assertSame('pent-2', $d['initial']['position']);
        $this->assertSame('caged-E', $this->data($this->page(['position' => 'caged-E']))['initial']['position']);
    }

    public function testEverySeededVoicingReachesThePage(): void
    {
        $d = $this->data($this->page());
        $this->assertCount(count(\Tests\Support\SeedReader::voicings()), $d['voicings']);
        $first = $d['voicings'][0];
        $this->assertSame(['chord', 'code', 'name', 'tuning', 'system', 'caged', 'inversion', 'root_string', 'is_movable', 'fixed_root', 'frets', 'fingers', 'difficulty'], array_keys($first));
    }

    public function testAWrongVoicingRowIsLeftOutAndNamed(): void
    {
        $repo = FakeFretboardRepository::fromSeed();
        $repo->voicings[] = [
            'chord_code' => 'maj7', 'code' => 'bad', 'name' => 'Bad', 'tuning_code' => 'standard', 'voicing_system' => 'other',
            'caged_shape' => null, 'inversion' => 0, 'root_string' => 5, 'is_movable' => 1, 'fixed_root' => null,
            'frets' => 'x 0 2 0 2 x', 'fingers' => 'x 1 3 1 4 x', 'difficulty' => 1,
        ];
        $d = $this->data($this->page([], $repo));
        $this->assertNotContains('bad', array_column($d['voicings'], 'code'));
        $rejected = [];
        $chords = [];
        foreach ($repo->chords as $c) {
            $chords[$c['code']] = $c;
        }
        FretboardService::checkedVoicings($repo->voicings, $chords, ['standard' => [40, 45, 50, 55, 59, 64]], $rejected);
        $this->assertCount(1, $rejected);
        $this->assertStringStartsWith('maj7 bad: string 3: 10 semitones above the root', $rejected[0]);
    }
}
