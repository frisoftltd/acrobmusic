<?php

declare(strict_types=1);

namespace Tests;

use App\Theory\Harmony;
use App\Theory\Pitch;
use App\Theory\Positions;
use App\Theory\Speller;
use App\Theory\Voicing;
use PHPUnit\Framework\TestCase;
use Tests\Support\SeedReader;

/**
 * Step 5: the PHP twin of positions.js, voicing.js and harmony.js against the same hand-checked
 * answers (tests/fixtures/theory/positions.json), and every seeded voicing against its formula.
 */
final class PositionsFixturesTest extends TestCase
{
    /** @var array<string,mixed> */
    private static array $fx;

    public static function setUpBeforeClass(): void
    {
        self::$fx = json_decode((string) file_get_contents(dirname(__DIR__) . '/fixtures/theory/positions.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return int[] */
    private static function tuning(string $code): array
    {
        return self::$fx['tunings'][$code];
    }

    /** @param array<int,array{string:int,fret:int}> $cells */
    private static function cellString(array $cells): string
    {
        $by = [];
        foreach ($cells as $c) {
            $by[$c['string']][] = $c['fret'];
        }
        $out = [];
        foreach ([6, 5, 4, 3, 2, 1] as $s) {
            $f = $by[$s] ?? [];
            sort($f);
            $out[] = $s . ':' . implode(',', $f);
        }
        return implode(' ', $out);
    }

    /** @return array<string,mixed> */
    private static function voicingRow(string $chord, string $code): array
    {
        foreach (SeedReader::voicings() as $v) {
            if ($v['chord'] === $chord && $v['code'] === $code) {
                return $v;
            }
        }
        throw new \RuntimeException("No voicing {$chord} {$code}");
    }

    public function testStandardSpacing(): void
    {
        foreach (self::$fx['standardSpacing'] as [$code, $want]) {
            $this->assertSame($want, Positions::hasStandardSpacing(self::tuning($code)), $code);
        }
        $this->assertSame([], Positions::forShape(self::tuning('drop-d'), 'A', '1 b3 4 5 b7', 'scale'));
    }

    public function testCagedWindows(): void
    {
        foreach (self::$fx['cagedWindows'] as [$root, $want]) {
            $got = array_map(static fn (array $w): string => "{$w['shape']} {$w['from']}-{$w['to']}", Positions::cagedWindows(self::tuning('standard'), $root));
            $this->assertSame($want, implode(', ', $got), $root);
        }
    }

    public function testHandCheckedPositions(): void
    {
        foreach (self::$fx['positions'] as [$tuning, $root, $formula, $kind, $id, $label, $cells]) {
            $found = null;
            foreach (Positions::forShape(self::tuning($tuning), $root, $formula, $kind) as $p) {
                if ($p['id'] === $id) {
                    $found = $p;
                }
            }
            $this->assertNotNull($found, "{$root} {$formula} {$id}");
            $this->assertSame($label, $found['label']);
            $this->assertSame($cells, self::cellString($found['cells']), "{$tuning} {$root} {$formula} {$id}");
        }
        foreach (self::$fx['positionIds'] as [$root, $formula, $kind, $ids]) {
            $this->assertSame($ids, implode(' ', array_column(Positions::forShape(self::tuning('standard'), $root, $formula, $kind), 'id')));
        }
    }

    /** JS and PHP must agree on every position of every seeded shape in every root. */
    public function testEveryPositionHoldsEveryNoteOfTheShape(): void
    {
        $shapes = [];
        foreach (SeedReader::chordTypes() as $c) {
            $shapes[] = ['chord', $c['formula']];
        }
        foreach (SeedReader::scaleTypes() as $s) {
            $shapes[] = ['scale', $s['formula']];
        }
        foreach ($shapes as [$kind, $formula]) {
            foreach (Pitch::ROOTS as $root) {
                $pcs = array_unique(array_column(Speller::spell($root, $formula), 'pc'));
                sort($pcs);
                foreach (Positions::forShape(self::tuning('standard'), $root, $formula, $kind) as $p) {
                    $got = array_values(array_unique(array_map(static fn (array $c): int => Pitch::mod12($c['midi']), $p['cells'])));
                    sort($got);
                    $this->assertSame(array_values($pcs), $got, "{$root} {$formula} {$p['id']}");
                }
            }
        }
    }

    public function testEverySeededVoicingIsCorrectAndPlayable(): void
    {
        $types = SeedReader::chordTypes();
        $rows = SeedReader::voicings();
        $this->assertGreaterThanOrEqual(100, count($rows));
        $covered = [];
        foreach ($rows as $row) {
            $t = $types[$row['chord']] ?? null;
            $this->assertNotNull($t, "unknown chord {$row['chord']}");
            $covered[$row['chord']] = true;
            $v = Voicing::fromRow($row);
            $this->assertSame([], $v->check($t['formula'], $t['essential'], self::tuning('standard')), "{$row['chord']} {$row['code']}");
            foreach (Pitch::ROOTS as $root) {
                $frets = $v->rootFrets($root, self::tuning('standard'), 15);
                if ($row['is_movable'] === 1) {
                    $this->assertNotSame([], $frets, "{$row['chord']} {$row['code']} in {$root}");
                }
                foreach ($frets as $r) {
                    $v->place($root, $t['formula'], self::tuning('standard'), $r);
                }
            }
        }
        $this->assertCount(count($types), $covered, 'every chord type has a voicing');
    }

    public function testHandCheckedVoicingPlacements(): void
    {
        $types = SeedReader::chordTypes();
        $std = self::tuning('standard');
        foreach (self::$fx['voicingPlacements'] as [$chord, $code, $root, $want]) {
            $v = Voicing::fromRow(self::voicingRow($chord, $code));
            $placed = $v->place($root, $types[$chord]['formula'], $std, $v->rootFrets($root, $std, 15)[0]);
            $this->assertSame($want, implode(' ', array_map(static fn (?array $s): string => $s === null ? 'x' : (string) $s['fret'], $placed)), "{$root} {$chord} {$code}");
        }
        foreach (self::$fx['rootFrets'] as [$chord, $code, $root, $maxFret, $want]) {
            $this->assertSame($want, Voicing::fromRow(self::voicingRow($chord, $code))->rootFrets($root, $std, $maxFret), "{$root} {$chord} {$code}");
        }
    }

    public function testTheCheckerRejectsWrongVoicings(): void
    {
        foreach (self::$fx['badVoicings'] as [$why, , $formula, $essential, $row, $message]) {
            $errors = Voicing::fromRow($row)->check($formula, $essential, self::tuning('standard'));
            $hit = array_filter($errors, static fn (string $e): bool => str_contains($e, $message));
            $this->assertNotEmpty($hit, "{$why}: " . implode('; ', $errors));
        }
    }

    public function testDiatonicChords(): void
    {
        $types = array_values(SeedReader::chordTypes());
        foreach (self::$fx['diatonic'] as [$key, $formula, $size, $symbols, $romans]) {
            $chords = Harmony::diatonicChords($key, $formula, $size, $types);
            $this->assertSame($symbols, implode(' ', array_column($chords, 'symbol')), "{$key} {$formula}");
            $this->assertSame($romans, implode(' ', array_column($chords, 'roman')), "{$key} {$formula}");
        }
    }

    public function testProgressionsInAKey(): void
    {
        $types = SeedReader::chordTypes();
        $progs = SeedReader::progressions();
        foreach (self::$fx['progressions'] as [$code, $key, $symbols, $romans]) {
            $chords = Harmony::realize($key, $progs[$code]['steps'], $types);
            $this->assertSame($symbols, implode(' ', array_column($chords, 'symbol')), "{$code} in {$key}");
            $this->assertSame($romans, implode(' ', array_column($chords, 'roman')), "{$code} in {$key}");
        }
        foreach (self::$fx['progressionNotes'] as [$code, $key, $notes, $doubles]) {
            $chords = Harmony::realize($key, $progs[$code]['steps'], $types);
            $this->assertSame($notes, implode(' | ', array_map(static fn (array $c): string => implode(' ', $c['notes']), $chords)));
            $this->assertSame($doubles, Harmony::doubleCount($key, $progs[$code]['steps'], $types));
        }
        foreach ($progs as $p) {
            foreach (Pitch::ROOTS as $key) {
                $this->assertLessThan(PHP_INT_MAX, Harmony::doubleCount($key, $p['steps'], $types), "{$p['code']} in {$key}");
            }
        }
    }
}
