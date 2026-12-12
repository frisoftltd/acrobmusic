<?php

declare(strict_types=1);

namespace App\Theory;

use InvalidArgumentException;

/**
 * Spells a chord or scale from a root and a formula. Twin of public/assets/js/theory/speller.js.
 * Letter = root letter + (degree - 1); the accidental makes the pitch match. Db maj7 = Db F Ab C.
 */
final class Speller
{
    /**
     * @return array<int,array{token:string,note:string,pc:int,semitones:int,name:string,role:string,roleLabel:string}>
     */
    public static function spell(string $root, string $formula): array
    {
        $r = Pitch::parse($root);
        $intervals = Formula::parse($formula);
        $out = [];
        foreach ($intervals as $iv) {
            $letter = ($r['letter'] + ($iv->degree - 1) % 7) % 7;
            $pc = Pitch::mod12($r['pc'] + $iv->semitones());
            $acc = Pitch::mod12($pc - Pitch::naturalPc($letter));
            if ($acc > 6) {
                $acc -= 12;
            }
            if ($acc < -2 || $acc > 2) {
                throw new InvalidArgumentException("{$root} {$iv->token()} needs a triple accidental");
            }
            $role = ToneRole::for($iv, $intervals);
            $out[] = [
                'token' => $iv->token(),
                'note' => Pitch::name($letter, $acc),
                'pc' => $pc,
                'semitones' => $iv->semitones(),
                'name' => $iv->name(),
                'role' => $role->value,
                'roleLabel' => $role->label(),
            ];
        }
        return $out;
    }

    /** Spelled note names only, e.g. ["E", "G#", "B", "D", "F##"]. @return string[] */
    public static function notes(string $root, string $formula): array
    {
        return array_column(self::spell($root, $formula), 'note');
    }

    /**
     * The enharmonic root to suggest, or null. Only when this spelling has a double sharp or double flat
     * and the other spelling of the root needs strictly fewer (Gb dim7 -> F#, D# major -> Eb; C dim7 -> null).
     */
    public static function enharmonicSuggestion(string $root, string $formula): ?string
    {
        $other = Pitch::ENHARMONIC[$root] ?? null;
        if ($other === null) {
            return null;
        }
        $mine = self::doubles($root, $formula);
        return $mine > 0 && self::doubles($other, $formula) < $mine ? $other : null;
    }

    private static function doubles(string $root, string $formula): int
    {
        $n = 0;
        foreach (self::notes($root, $formula) as $note) {
            if (abs(Pitch::parse($note)['accidental']) === 2) {
                $n++;
            }
        }
        return $n;
    }
}
