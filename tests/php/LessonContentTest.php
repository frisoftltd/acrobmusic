<?php

declare(strict_types=1);

namespace Tests;

use App\Modules\Lessons\LessonFile;
use App\Modules\Lessons\Markdown;
use App\Modules\Lessons\Widgets;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\SeedCatalog;

/**
 * The real lessons in content/: each one must import with no errors and be publishable, against the
 * seeded reference data. This is the same check bin/import-content.php runs on the server.
 */
final class LessonContentTest extends TestCase
{
    /** @return array<string,array<string,mixed>> */
    private static function tracks(): array
    {
        $out = [];
        foreach (json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/content/tracks.json'), true, 8, JSON_THROW_ON_ERROR) as $t) {
            $out[$t['code']] = $t;
        }
        return $out;
    }

    /** @return array<string,array{0:string}> */
    public static function files(): array
    {
        $out = [];
        foreach (glob(dirname(__DIR__, 2) . '/content/*/*.md') ?: [] as $f) {
            if (basename($f) !== 'README.md' && !str_starts_with(basename($f), '_')) {
                $out[basename(dirname($f)) . '/' . basename($f)] = [$f];
            }
        }
        return $out;
    }

    #[DataProvider('files')]
    public function testLessonIsValidAndPublishable(string $file): void
    {
        $r = LessonFile::parse((string) file_get_contents($file), SeedCatalog::get(), self::tracks());
        $this->assertSame([], $r['errors']);
        $this->assertSame([], $r['draftReasons']);
        $this->assertGreaterThanOrEqual(5, count(Markdown::checklist($r['sections']['self_assessment'])));
        $this->assertNotNull($r['meta']['summary']);
    }

    public function testSlugsAreUniqueAndPrerequisitesExist(): void
    {
        $slugs = [];
        $requires = [];
        foreach (self::files() as [$f]) {
            $r = LessonFile::parse((string) file_get_contents($f), SeedCatalog::get(), self::tracks());
            $this->assertArrayNotHasKey($r['meta']['slug'], $slugs, "duplicate slug in {$f}");
            $slugs[$r['meta']['slug']] = true;
            $requires = array_merge($requires, $r['meta']['requires']);
        }
        $this->assertGreaterThanOrEqual(6, count($slugs));
        foreach ($requires as $req) {
            $this->assertArrayHasKey($req, $slugs);
        }
    }

    public function testEveryPhraseFitsItsBarsOf44(): void
    {
        foreach (self::files() as [$f]) {
            foreach (Markdown::widgets((string) file_get_contents($f)) as $w) {
                if ($w['name'] !== 'phrase') {
                    continue;
                }
                $m = Widgets::build('phrase', $w['attrs'], SeedCatalog::get());
                $this->assertEqualsWithDelta(0.0, fmod($m['totalBeats'], 4.0), 1e-9, basename($f) . ': ' . $w['attrs']['notes']);
                // Bar lines written in the source fall on whole bars.
                $at = 0.0;
                foreach (preg_split('/\s+/', trim($w['attrs']['notes'])) as $tok) {
                    if ($tok === '|') {
                        $this->assertEqualsWithDelta(0.0, fmod($at, 4.0), 1e-9, basename($f) . ": bar line at beat {$at} in " . $w['attrs']['notes']);
                        continue;
                    }
                    $at += preg_match('/:(\d+(?:\.\d+)?)/', $tok, $mm) === 1 ? (float) $mm[1] : 1.0;
                }
            }
        }
    }
}
