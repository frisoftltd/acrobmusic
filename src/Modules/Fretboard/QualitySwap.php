<?php

declare(strict_types=1);

namespace App\Modules\Fretboard;

/**
 * Which chord or scale to show when the player changes "Major or minor" on the fretboard:
 * the closest partner on the same root (blues scale <-> major blues, Dorian <-> Mixolydian, m7 <-> maj7).
 */
final class QualitySwap
{
    /** Shape id => partner of the opposite quality. */
    private const PARTNERS = [
        'scale:major' => 'scale:aeolian', 'scale:aeolian' => 'scale:major',
        'scale:major_pentatonic' => 'scale:minor_pentatonic', 'scale:minor_pentatonic' => 'scale:major_pentatonic',
        'scale:major_blues' => 'scale:minor_blues', 'scale:minor_blues' => 'scale:major_blues',
        // These pairs differ only in the 3rd.
        'scale:mixolydian' => 'scale:dorian', 'scale:dorian' => 'scale:mixolydian',
        'scale:phrygian' => 'scale:phrygian_dominant', 'scale:phrygian_dominant' => 'scale:phrygian',
        'scale:lydian_dominant' => 'scale:dorian_sharp4', 'scale:dorian_sharp4' => 'scale:lydian_dominant',
        'chord:maj' => 'chord:min', 'chord:min' => 'chord:maj',
        'chord:add9' => 'chord:madd9', 'chord:madd9' => 'chord:add9',
        'chord:6' => 'chord:m6', 'chord:m6' => 'chord:6',
        'chord:maj7' => 'chord:m7', 'chord:m7' => 'chord:maj7',
        'chord:mMaj7' => 'chord:maj7', 'chord:7' => 'chord:m7',
        'chord:maj9' => 'chord:m9', 'chord:m9' => 'chord:maj9', 'chord:9' => 'chord:m9',
        'chord:maj11' => 'chord:m11', 'chord:m11' => 'chord:maj11', 'chord:11' => 'chord:m11',
        'chord:maj7#11' => 'chord:m7', 'chord:7#11' => 'chord:m7', 'chord:7b9' => 'chord:m7', 'chord:7#9' => 'chord:m7',
        'chord:maj13' => 'chord:m9', 'chord:13' => 'chord:m9',
    ];

    /** Used when a shape has no partner: the plainest chord or scale of that quality. */
    private const PLAIN = [
        'chord' => ['major' => 'chord:maj', 'minor' => 'chord:min', 'other' => 'chord:dim'],
        'scale' => ['major' => 'scale:major', 'minor' => 'scale:aeolian', 'other' => 'scale:locrian'],
    ];

    /**
     * @param array<string,string> $qualities shape id => "major", "minor" or "other", in page order
     * @return array<string,string> quality => shape id to switch to (the shape's own quality keeps the shape)
     */
    public static function targets(string $id, array $qualities): array
    {
        $kind = str_starts_with($id, 'chord:') ? 'chord' : 'scale';
        $out = [];
        foreach (['major', 'minor', 'other'] as $quality) {
            if (($qualities[$id] ?? null) === $quality) {
                $out[$quality] = $id;
                continue;
            }
            foreach ([self::PARTNERS[$id] ?? '', self::PLAIN[$kind][$quality]] as $candidate) {
                if (($qualities[$candidate] ?? null) === $quality) {
                    $out[$quality] = $candidate;
                    break;
                }
            }
            $first = array_search($quality, $qualities, true);
            if (!isset($out[$quality]) && $first !== false) {
                $out[$quality] = $first;
            }
        }
        return $out;
    }
}
