<?php

declare(strict_types=1);

namespace Tests\Support;

/** Planner candidates for every seeded skill at level 0, with no lessons, built without a database. */
final class SeedCandidates
{
    /**
     * @param array<string,array<string,mixed>> $override skill code => fields to change
     * @return array<int,array<string,mixed>>
     */
    public static function all(array $override = []): array
    {
        $chords = SeedReader::chordTypes();
        $scales = SeedReader::scaleTypes();
        $progs = SeedReader::progressions();
        $out = [];
        $id = 1;
        foreach (SeedReader::skills() as $code => $s) {
            $kind = match (true) {
                str_starts_with($code, 'chord-') => 'chord',
                str_starts_with($code, 'arp-') => 'arpeggio',
                str_starts_with($code, 'scale-') => 'scale',
                str_starts_with($code, 'prog-') => 'progression',
                str_starts_with($code, 'tech-') => 'technique',
                str_starts_with($code, 'fb-') => 'fretboard',
                str_starts_with($code, 'ear-') => 'ear',
                default => 'improvisation',
            };
            $ref = substr($code, (int) strpos($code, '-') + 1);
            $c = [
                'id' => $id++, 'code' => $code, 'name' => $s['name'], 'kind' => $kind, 'pillar' => $s['pillar'], 'sort_order' => $id,
                'level' => 0, 'next_review_at' => null, 'practice_count' => 0, 'practice_days' => 0, 'last_practised' => null,
                'chord' => in_array($kind, ['chord', 'arpeggio'], true)
                    ? ['code' => $ref, 'symbol' => $chords[$ref]['symbol'], 'formula' => $chords[$ref]['formula']] : null,
                'scale' => $kind === 'scale'
                    ? ['code' => $ref, 'name' => $scales[$ref]['name'], 'formula' => $scales[$ref]['formula'], 'chord' => null] : null,
                'progression' => $kind === 'progression' ? $progs[$ref] : null,
                'lesson' => null,
            ];
            $out[] = array_replace($c, $override[$code] ?? []);
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    public static function progressions(): array
    {
        return array_values(SeedReader::progressions());
    }
}
