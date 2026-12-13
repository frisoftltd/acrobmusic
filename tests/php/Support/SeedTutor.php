<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Tutor\TheoryTools;

/** The tutor's theory tools on the seeded reference data, without a database. */
final class SeedTutor
{
    public static function theory(): TheoryTools
    {
        return self::theoryWithModes();
    }

    public static function theoryWithModes(): TheoryTools
    {
        $byId = [];
        foreach (SeedReader::scaleTypes() as $s) {
            $byId[$s['id']] = $s['code'];
        }
        $info = [];
        foreach (SeedReader::scaleTypes() as $s) {
            $info[$s['code']] = ['is_mode' => $s['isMode'], 'parent' => $s['parent'] === null ? null : ($byId[$s['parent']] ?? null), 'mode_degree' => $s['modeDegree']];
        }
        return new TheoryTools(SeedCatalog::get(), SeedReader::chordScaleOptions(), $info);
    }
}
