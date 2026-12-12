<?php

declare(strict_types=1);

namespace App\Theory;

use InvalidArgumentException;

/** A space-separated list of interval tokens, e.g. "1 b3 5 b7 9". */
final class Formula
{
    /** @return Interval[] */
    public static function parse(string $formula): array
    {
        $tokens = preg_split('/\s+/', trim($formula), -1, PREG_SPLIT_NO_EMPTY);
        if ($tokens === false || $tokens === []) {
            throw new InvalidArgumentException('Empty formula');
        }
        return array_map(static fn (string $t): Interval => Interval::parse($t), $tokens);
    }

    /**
     * Chips for display: token, interval name, semitones and tone role of every tone.
     *
     * @return array<int,array{token:string,name:string,semitones:int,role:string,roleLabel:string}>
     */
    public static function describe(string $formula): array
    {
        $intervals = self::parse($formula);
        $out = [];
        foreach ($intervals as $i) {
            $role = ToneRole::for($i, $intervals);
            $out[] = [
                'token' => $i->token(),
                'name' => $i->name(),
                'semitones' => $i->semitones(),
                'role' => $role->value,
                'roleLabel' => $role->label(),
            ];
        }
        return $out;
    }
}
