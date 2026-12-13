<?php

declare(strict_types=1);

namespace App\Modules\Tutor;

use App\Modules\Lessons\Catalog;
use InvalidArgumentException;

/**
 * Reads a chord symbol such as "Dm7", "G7(b9)", "Bbmaj7", "F#m7b5", "C", "Ebm(maj7)" or "A7alt" into a
 * root and one of the chord types in the reference data. Common alternative spellings are accepted
 * ("Cmaj7" = "CΔ7" = "CM7", "Bø" = "Bm7b5", "C-7" = "Cm7", "G7b9" = "G7(b9)"). Anything else is refused,
 * never guessed.
 */
final class ChordSymbol
{
    /** Alternative spellings => the chord type code. Compared after removing spaces and parentheses. */
    private const ALIASES = [
        'M' => 'maj', 'maj' => 'maj', 'major' => 'maj',
        'min' => 'min', '-' => 'min', 'mi' => 'min',
        'o' => 'dim', '°' => 'dim',
        '+' => 'aug',
        'sus' => 'sus4',
        'M7' => 'maj7', 'Maj7' => 'maj7', 'ma7' => 'maj7', 'Δ' => 'maj7', 'Δ7' => 'maj7', 'j7' => 'maj7',
        '-7' => 'm7', 'min7' => 'm7', 'mi7' => 'm7',
        'ø' => 'm7b5', 'ø7' => 'm7b5', '-7b5' => 'm7b5', 'min7b5' => 'm7b5',
        'o7' => 'dim7', '°7' => 'dim7',
        'mM7' => 'mMaj7', 'mmaj7' => 'mMaj7', '-maj7' => 'mMaj7', '-Δ7' => 'mMaj7', 'mΔ7' => 'mMaj7',
        '7sus' => '7sus4',
        '+7' => '7#5', 'aug7' => '7#5', '7+5' => '7#5', '7+' => '7#5',
        'M9' => 'maj9', 'Δ9' => 'maj9', '-9' => 'm9', 'min9' => 'm9',
        'M13' => 'maj13', 'Δ13' => 'maj13', '-11' => 'm11', 'min11' => 'm11',
        'M7#11' => 'maj7#11', 'Δ7#11' => 'maj7#11', 'Δ#11' => 'maj7#11',
        'M7#5' => 'maj7#5', 'Δ7#5' => 'maj7#5', '+M7' => 'maj7#5',
        '-6' => 'm6', 'min6' => 'm6', 'add2' => 'add9', 'madd2' => 'madd9',
        '7-9' => '7b9', '7+9' => '7#9', '7-5' => '7b5', '7+11' => '7#11', 'alt' => '7alt',
    ];

    /** @return array{root:string,code:string,symbol:string,name:string,formula:string,essential_tones:string} */
    public static function parse(string $symbol, Catalog $catalog): array
    {
        $s = str_replace(['♭', '♯', ' '], ['b', '#', ''], trim($symbol));
        if (str_contains($s, '/')) {
            throw new InvalidArgumentException("\"{$symbol}\" is a slash chord; give the chord without the bass note (the bass can be described separately)");
        }
        if (preg_match('/^([A-G](?:bb|b|##|#)?)(.*)$/D', $s, $m) !== 1) {
            throw new InvalidArgumentException("\"{$symbol}\" does not start with a note name A to G");
        }
        $root = $m[1];
        $quality = str_replace(['(', ')', ','], '', $m[2]);
        foreach ($catalog->chords as $code => $c) {
            if (str_replace(['(', ')'], '', (string) $c['symbol']) === $quality || (string) $code === $quality) {
                return ['root' => $root, 'code' => (string) $code] + self::row($c);
            }
        }
        $alias = self::ALIASES[$quality] ?? null;
        if ($alias !== null && isset($catalog->chords[$alias])) {
            return ['root' => $root, 'code' => $alias] + self::row($catalog->chords[$alias]);
        }
        throw new InvalidArgumentException("\"{$symbol}\": the chord quality \"{$m[2]}\" is not one of the chord types in the reference data");
    }

    /**
     * A chord type by code or by the symbol written after the root ("m7", "7(b9)", "" for major).
     *
     * @return array{code:string,symbol:string,name:string,formula:string,essential_tones:string}
     */
    public static function type(string $chord, Catalog $catalog): array
    {
        if (isset($catalog->chords[$chord])) {
            return ['code' => $chord] + self::row($catalog->chords[$chord]);
        }
        $r = self::parse('C' . $chord, $catalog);
        unset($r['root']);
        return $r;
    }

    /**
     * @param array<string,mixed> $c
     * @return array{symbol:string,name:string,formula:string,essential_tones:string}
     */
    private static function row(array $c): array
    {
        return [
            'symbol' => (string) $c['symbol'],
            'name' => (string) $c['name'],
            'formula' => (string) $c['formula'],
            'essential_tones' => (string) ($c['essential_tones'] ?? $c['formula']),
        ];
    }
}
