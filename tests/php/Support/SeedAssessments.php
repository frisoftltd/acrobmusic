<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Assessments\Reference;

/** The test reference data and every seeded skill (with kind and theory codes), read from the seed files. */
final class SeedAssessments
{
    public static function reference(): Reference
    {
        $chords = [];
        foreach (SeedReader::chordTypes() as $c) {
            $chords[$c['code']] = ['code' => $c['code'], 'name' => $c['name'], 'symbol' => $c['symbol'], 'family' => $c['family'], 'formula' => $c['formula']];
        }
        $byId = [];
        foreach (SeedReader::scaleTypes() as $s) {
            $byId[$s['id']] = $s['code'];
        }
        $scales = [];
        foreach (SeedReader::scaleTypes() as $s) {
            $scales[$s['code']] = [
                'code' => $s['code'], 'name' => $s['name'], 'family' => $s['family'], 'formula' => $s['formula'],
                'parent' => $s['parent'] === null ? null : $byId[$s['parent']], 'modeDegree' => $s['modeDegree'], 'isMode' => $s['isMode'],
            ];
        }
        $progressions = [];
        foreach (SeedReader::progressions() as $p) {
            $progressions[$p['code']] = ['code' => $p['code'], 'name' => $p['name'], 'tonality' => $p['tonality'], 'steps' => $p['steps']];
        }
        return new Reference($chords, $scales, $progressions);
    }

    /**
     * Every seeded skill in the shape the assessments module uses.
     *
     * @return array<string,array{code:string,name:string,kind:string,pillar:string,chord_code:?string,scale_code:?string,progression_code:?string}>
     */
    public static function skills(): array
    {
        $scales = SeedReader::scaleTypes();
        $out = [];
        foreach (SeedReader::skills() as $code => $s) {
            $chord = $scale = $prog = null;
            if (str_starts_with($code, 'chord-')) {
                $kind = 'chord';
                $chord = substr($code, 6);
            } elseif (str_starts_with($code, 'arp-')) {
                $kind = 'arpeggio';
                $chord = substr($code, 4);
            } elseif (str_starts_with($code, 'scale-')) {
                $scale = substr($code, 6);
                $sc = $scales[$scale];
                $kind = in_array($scale, ['major', 'aeolian'], true) || !$sc['isMode'] || $sc['modeDegree'] === 1 ? 'scale' : 'mode';
            } elseif (str_starts_with($code, 'prog-')) {
                $kind = 'progression';
                $prog = substr($code, 5);
            } else {
                $kind = match (true) {
                    str_starts_with($code, 'fb-') => 'fretboard',
                    str_starts_with($code, 'ear-') => 'ear',
                    str_starts_with($code, 'tech-') => 'technique',
                    str_starts_with($code, 'style-') => 'style',
                    default => 'improvisation',
                };
            }
            $out[$code] = [
                'code' => $code, 'name' => $s['name'], 'kind' => $kind, 'pillar' => $s['pillar'],
                'chord_code' => $chord, 'scale_code' => $scale, 'progression_code' => $prog,
            ];
        }
        return $out;
    }
}
