<?php

declare(strict_types=1);

namespace Tests;

use App\Modules\Lessons\LessonFile;
use PHPUnit\Framework\TestCase;
use Tests\Support\SeedCatalog;

final class LessonFileTest extends TestCase
{
    private const TRACKS = ['t' => ['code' => 't']];

    private static function file(string $front = '', ?array $sections = null): string
    {
        $sections ??= [
            'Concept' => 'Idea.',
            'Theory' => 'Facts.',
            'Fretboard' => '[[fretboard root=A scale=minor_pentatonic position=pent-1]]',
            'Practical exercise' => 'Do it.',
            'Musical application' => 'Use it.',
            'Backing track' => '[[backing progression=blues-12-bar key=A]]',
            'Challenge' => 'Prove it.',
            'Self-assessment' => "- [ ] I can one.\n- [ ] I can two.\n- [ ] I can three.",
        ];
        $body = '';
        foreach ($sections as $h => $b) {
            $body .= "## {$h}\n\n{$b}\n\n";
        }
        $meta = "slug: test-lesson\ntitle: Test lesson\ntrack: t\nlevel: 2\nteaches: solo-phrasing\npractises: solo-rhythm\n" . $front;
        return "---\n{$meta}---\n\n{$body}";
    }

    /** @return array<string,mixed> */
    private static function parse(string $src): array
    {
        return LessonFile::parse($src, SeedCatalog::get(), self::TRACKS);
    }

    public function testACompleteLessonIsPublishable(): void
    {
        $r = self::parse(self::file());
        $this->assertSame([], $r['errors']);
        $this->assertSame([], $r['draftReasons']);
        $this->assertSame(2, $r['widgets']);
        $this->assertSame(array_keys(LessonFile::SECTIONS), array_keys($r['sections']));
        $this->assertSame('test-lesson', $r['meta']['slug']);
        $this->assertSame(['solo-phrasing'], $r['meta']['teaches']);
        $this->assertSame(20, $r['meta']['minutes']);
    }

    public function testMissingOrThinSectionsMakeADraft(): void
    {
        $s = [
            'Concept' => 'Idea.', 'Theory' => '', 'Fretboard' => 'No diagram here.', 'Practical exercise' => 'x',
            'Musical application' => 'x', 'Backing track' => 'Play along.', 'Self-assessment' => '- [ ] Only one.',
        ];
        $r = self::parse(self::file('', $s));
        $this->assertSame([], $r['errors']);
        $this->assertSame([
            'Empty section: Theory',
            'Missing section: Challenge',
            'The Fretboard section needs a [[fretboard]] or [[chord]] diagram',
            'The Backing track section needs a [[backing]] track',
            'The Self-assessment section needs at least 3 "- [ ] I can ..." statements',
        ], $r['draftReasons']);
        $this->assertSame(['Marked status: draft'], self::parse(self::file("status: draft\n"))['draftReasons']);
    }

    public function testErrorsStopTheImport(): void
    {
        $r = self::parse(self::file("teaches: no-such-skill\nlevel: 9\nflavour: x\n"));
        $this->assertContains('teaches: unknown skill "no-such-skill"', $r['errors']);
        $this->assertContains('level must be 1 to 6', $r['errors']);
        $this->assertContains('Unknown front matter key "flavour"; the keys are: slug, title, track, level, minutes, order, summary, teaches, practises, requires, status', $r['errors']);

        $src = str_replace('## Theory', '## Theroy', self::file());
        $this->assertStringStartsWith('Unknown section "## Theroy"', self::parse($src)['errors'][0]);

        $src = str_replace(['## Concept', '## Theory'], ['## TMP', '## Concept'], self::file());
        $src = str_replace('## TMP', '## Theory', $src);
        $this->assertStringStartsWith('Section "Concept" is out of order', self::parse($src)['errors'][0]);

        $src = str_replace('position=pent-1', 'position=pent-9', self::file());
        $this->assertStringStartsWith('Fretboard: [[fretboard]] position="pent-9" does not exist here', self::parse($src)['errors'][0]);

        $this->assertSame(['The file must start with front matter between two "---" lines'], self::parse("## Concept\n\nx")['errors']);
        $this->assertContains('track "nope" is not in content/tracks.json', self::parse(str_replace('track: t', 'track: nope', self::file()))['errors']);
    }

    public function testWindowsLineEndingsAndABomAreFine(): void
    {
        $r = self::parse("\u{FEFF}" . str_replace("\n", "\r\n", self::file()));
        $this->assertSame([], $r['errors']);
        $this->assertSame([], $r['draftReasons']);
    }
}
