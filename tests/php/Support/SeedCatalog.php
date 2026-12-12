<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Lessons\Catalog;

/** The lesson widget catalog built from database/seed_reference.sql and migration 003, without a database. */
final class SeedCatalog
{
    private static ?Catalog $catalog = null;

    public static function get(): Catalog
    {
        if (self::$catalog !== null) {
            return self::$catalog;
        }
        $chords = [];
        foreach (SeedReader::chordTypes() as $c) {
            $chords[$c['code']] = ['code' => $c['code'], 'name' => $c['name'], 'symbol' => $c['symbol'], 'formula' => $c['formula'], 'essential_tones' => $c['essential']];
        }
        $scales = [];
        foreach (SeedReader::scaleTypes() as $s) {
            $scales[$s['code']] = ['code' => $s['code'], 'name' => $s['name'], 'formula' => $s['formula']];
        }
        $progressions = [];
        foreach (SeedReader::progressions() as $p) {
            $progressions[$p['code']] = ['code' => $p['code'], 'name' => $p['name'], 'tonality' => $p['tonality'], 'steps' => $p['steps']];
        }
        $voicings = [];
        foreach (SeedReader::voicings() as $v) {
            $voicings[(string) $v['chord']][(string) $v['code']] = $v;
        }
        return self::$catalog = new Catalog($chords, $scales, $progressions, $voicings, SeedReader::skills());
    }
}
