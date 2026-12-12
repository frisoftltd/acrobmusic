<?php

declare(strict_types=1);

namespace Tests;

use App\Modules\Progressions\ProgressionsService;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeProgressionsRepository;

final class ProgressionsServiceTest extends TestCase
{
    /** @param array<string,mixed> $query @return array<string,mixed> */
    private function page(array $query = []): array
    {
        return (new ProgressionsService(FakeProgressionsRepository::fromSeed()))->page($query);
    }

    /** @param array<string,mixed> $page @return array<string,mixed> */
    private function data(array $page): array
    {
        return json_decode($page['json'], true, 512, JSON_THROW_ON_ERROR);
    }

    public function testDefaultsToAMajorIiVIInC(): void
    {
        $p = $this->page();
        $this->assertSame(['p' => 'major-ii-v-i', 'key' => 'C', 'scale' => 'major', 'near' => 2], $p['selected']);
        $this->assertSame('Major ii-V-I', $p['name']);
        $this->assertSame('C major', $p['keyName']);
        $this->assertSame(['Dm7', 'G7', 'Cmaj7'], array_column($p['chords'], 'display'));
        $this->assertSame(['ii', 'V', 'I'], array_column($p['chords'], 'roman'));
        $this->assertSame('D F A C', $p['chords'][0]['notesDisplay']);
        $this->assertSame('/fretboard?root=D&shape=chord%3Am7', $p['chords'][0]['fretboard']);
        $this->assertSame('4 bars', $p['length']);
        $this->assertNull($p['suggest']);
        $this->assertCount(15, array_merge(...array_values($p['progressions'])));
    }

    public function testAMinorProgressionInAnotherKeyIsSpelledCorrectly(): void
    {
        $p = $this->page(['p' => 'minor-ii-v-i', 'key' => 'F#']);
        $this->assertSame('F♯ minor', $p['keyName']);
        $this->assertSame(['G♯m7♭5', 'C♯7(♭9)', 'F♯m6'], array_column($p['chords'], 'display'));
        $this->assertSame(['G♯ B D F♯', 'C♯ E♯ G♯ B D', 'F♯ A C♯ D♯'], array_column($p['chords'], 'notesDisplay'));
        $this->assertSame('aeolian', $p['selected']['scale']);
    }

    public function testAnAwkwardKeySuggestsItsEnharmonicTwin(): void
    {
        $p = $this->page(['p' => 'minor-ii-v-i', 'key' => 'Gb']);
        $this->assertSame('F#', $p['suggest']);
        $this->assertSame('F♯', $p['suggestLabel']);
        $this->assertNull($this->page(['p' => 'minor-ii-v-i', 'key' => 'F#'])['suggest']);
    }

    public function testARootOutsideTheSeventeenLinksByItsPlainName(): void
    {
        // In C# major the iii chord is E#m7: the fretboard offers F, so the link uses F.
        $p = $this->page(['p' => 'iii-vi-ii-v', 'key' => 'C#']);
        $this->assertSame('E♯m7', $p['chords'][0]['display']);
        $this->assertSame('/fretboard?root=F&shape=chord%3Am7', $p['chords'][0]['fretboard']);
    }

    public function testChordsInTheKey(): void
    {
        $p = $this->page(['key' => 'A', 'scale' => 'harmonic_minor']);
        $this->assertSame('A Harmonic minor', $p['scaleName']);
        $this->assertSame(['Am', 'Bdim', 'Caug', 'Dm', 'E', 'F', 'G♯dim'], array_map(static fn (array $d): string => $d['triad']['symbol'], $p['diatonic']));
        $this->assertSame(['Am(maj7)', 'Bm7♭5', 'Cmaj7(♯5)', 'Dm7', 'E7', 'Fmaj7', 'G♯dim7'], array_map(static fn (array $d): string => $d['seventh']['symbol'], $p['diatonic']));
        $this->assertSame(['i', 'ii', '♭III', 'iv', 'V', '♭VI', 'vii'], array_map(static fn (array $d): string => $d['seventh']['roman'], $p['diatonic']));
        $this->assertSame('/fretboard?root=G%23&shape=chord%3Adim7', $p['diatonic'][6]['seventh']['href']);
    }

    public function testModalVampsDefaultToTheirMode(): void
    {
        $this->assertSame('dorian', $this->page(['p' => 'dorian-vamp'])['selected']['scale']);
        $this->assertSame('A Dorian', $this->page(['p' => 'dorian-vamp'])['keyName']);
        $this->assertSame('mixolydian', $this->page(['p' => 'mixolydian-vamp'])['selected']['scale']);
        $this->assertSame('mixolydian', $this->page(['p' => 'blues-12-bar'])['selected']['scale']);
    }

    public function testInvalidQueryValuesFallBackToDefaults(): void
    {
        $p = $this->page(['p' => 'nope', 'key' => 'H', 'scale' => 'lydian', 'near' => '7']);
        $this->assertSame(['p' => 'major-ii-v-i', 'key' => 'C', 'scale' => 'major', 'near' => 2], $p['selected']);
        $this->assertSame(8, $this->page(['near' => '8'])['selected']['near']);
    }

    public function testTheScriptGetsOnlyTheVoicingsItNeeds(): void
    {
        $d = $this->data($this->page(['p' => 'blues-12-bar', 'key' => 'E']));
        $this->assertSame([40, 45, 50, 55, 59, 64], $d['tuning']);
        $this->assertSame(['7'], array_values(array_unique(array_column($d['voicings'], 'chord'))));
        $this->assertSame(['root' => 'E', 'q' => '7', 'formula' => '1 3 5 b7', 'symbol' => 'E7', 'roman' => 'I', 'beats' => 16], $d['chords'][0]);
    }

    public function testEveryProgressionRendersInEveryKey(): void
    {
        foreach (FakeProgressionsRepository::fromSeed()->progressions as $prog) {
            foreach (\App\Theory\Pitch::ROOTS as $key) {
                $p = $this->page(['p' => $prog['code'], 'key' => $key]);
                $this->assertNull($p['error'], "{$prog['code']} in {$key}");
                $this->assertNotSame([], $this->data($p)['voicings'], "{$prog['code']} in {$key}");
            }
        }
    }
}
