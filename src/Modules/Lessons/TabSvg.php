<?php

declare(strict_types=1);

namespace App\Modules\Lessons;

use App\Theory\Pitch;

/**
 * Draws a [[phrase]] as guitar tablature in SVG, on the server: chord names on top, the beat count
 * (1 & 2 & ...), six string lines (string 1 on top), fret numbers spaced by their rhythm, and under
 * each note its interval against the chord (coloured by role) and its note name. Each system holds
 * two bars of 4/4 so it stays readable on a phone. No inline styles (CSP): colours come from classes.
 */
final class TabSvg
{
    public const BEAT = 46;
    public const SYSTEM_BEATS = 8;
    private const LEFT = 26;
    private const PAD = 16;
    private const TOP = 52;
    private const GAP = 14;
    private const MARK_ROW = 14;

    /** Where string 1 sits in the current drawing: lower when palm-mute or pick-stroke rows are shown. */
    private static int $top = self::TOP;

    /** @param array<string,mixed> $m phrase model from Widgets::build */
    public static function render(array $m, string $label): string
    {
        $total = (float) $m['totalBeats'];
        $hasPm = array_filter($m['events'], static fn (array $e): bool => ($e['palmMute'] ?? false)) !== [];
        $hasPick = ($m['picking'] ?? null) !== null;
        self::$top = self::TOP + self::MARK_ROW * ((int) $hasPm + (int) $hasPick);
        $out = '';
        $systems = max(1, (int) ceil($total / self::SYSTEM_BEATS - 1e-9));
        for ($s = 0; $s < $systems; $s++) {
            $from = $s * self::SYSTEM_BEATS;
            $span = min(self::SYSTEM_BEATS, $total - $from);
            $out .= self::system($m, (float) $from, (float) $span, $label . ($systems > 1 ? ', line ' . ($s + 1) . ' of ' . $systems : ''));
        }
        return $out;
    }

    private static function x(float $beat, float $from): float
    {
        return self::LEFT + self::PAD + ($beat - $from) * self::BEAT;
    }

    private static function y(int $string): int
    {
        return self::$top + ($string - 1) * self::GAP;
    }

    /** @param array<string,mixed> $m */
    private static function system(array $m, float $from, float $span, string $label): string
    {
        $to = $from + $span;
        $w = (int) ceil(self::LEFT + self::PAD + ceil($span) * self::BEAT + 4);
        $bottom = self::y(6);
        $stack = 1;
        foreach ($m['events'] as $e) {
            if ($e['kind'] === 'note') {
                $stack = max($stack, count(array_filter($e['notes'], static fn (array $n): bool => !$n['dead'])));
            }
        }
        $h = $bottom + 44 + 26 * ($stack - 1);
        $hasPm = self::$top > self::TOP && array_filter($m['events'], static fn (array $e): bool => ($e['palmMute'] ?? false)) !== [];
        $pmY = 40;
        $pickY = $hasPm ? 40 + self::MARK_ROW : 40;
        $f = static fn (float $v): string => rtrim(rtrim(number_format($v, 1, '.', ''), '0'), '.');
        $svg = '<svg class="tab-svg" viewBox="0 0 ' . $w . ' ' . $h . '" width="' . $w . '" height="' . $h . '" role="img" aria-label="' . e($label) . '">';
        $svg .= '<text class="tab-clef" x="4" y="' . (self::y(2) + 4) . '">T</text><text class="tab-clef" x="4" y="' . (self::y(3) + 9) . '">A</text><text class="tab-clef" x="4" y="' . (self::y(5) + 2) . '">B</text>';
        for ($s = 1; $s <= 6; $s++) {
            $svg .= '<line class="tab-line" x1="' . self::LEFT . '" x2="' . ($w - 2) . '" y1="' . self::y($s) . '" y2="' . self::y($s) . '" stroke-width="1"/>';
        }
        // Bar lines at every whole bar of 4/4, and at the end.
        for ($b = (int) (ceil($from / 4) * 4); $b <= $to + 1e-9; $b += 4) {
            $x = $b >= $to - 1e-9 ? $w - 2 : self::x((float) $b, $from) - self::PAD / 2;
            if ($b > $from + 1e-9) {
                $svg .= '<line class="tab-bar" x1="' . $f($x) . '" x2="' . $f($x) . '" y1="' . self::y(1) . '" y2="' . $bottom . '" stroke-width="1.5"/>';
            }
        }
        if (($m['swing'] ?? false) && $from < 1e-9) {
            $svg .= '<text class="tab-count" x="' . ($w - 4) . '" y="12" text-anchor="end">swing</text>';
        }
        // Beat count
        for ($q = $from; $q < $to - 1e-9; $q += 0.5) {
            $isBeat = abs($q - round($q)) < 1e-9;
            $text = $isBeat ? (string) (((int) round($q)) % 4 + 1) : '&';
            $svg .= '<text class="tab-count' . ($isBeat ? '' : ' off') . '" x="' . $f(self::x($q, $from)) . '" y="27" text-anchor="middle">' . $text . '</text>';
        }
        // Chord names
        foreach ($m['chords'] as $c) {
            if ($c['start'] >= $from - 1e-9 && $c['start'] < $to - 1e-9) {
                // Keep the name inside the drawing when a chord arrives late in the line (a push).
                $cx = min(self::x((float) $c['start'], $from) - 6, $w - 4 - 7.5 * mb_strlen((string) $c['symbol']));
                $svg .= '<text class="tab-chord" x="' . $f($cx) . '" y="12">' . e($c['symbol']) . '</text>';
            } elseif ($c['start'] < $from && $c['start'] + $c['beats'] > $from + 1e-9) {
                $svg .= '<text class="tab-chord held" x="' . $f(self::LEFT + 2) . '" y="12">(' . e($c['symbol']) . ')</text>';
            }
        }
        // Notes
        $prev = null;
        foreach ($m['events'] as $i => $e) {
            if ($e['kind'] !== 'note') {
                continue;
            }
            if ($e['start'] < $from - 1e-9 || $e['start'] >= $to - 1e-9) {
                $prev = $e + ['i' => $i];
                continue;
            }
            $x = self::x((float) $e['start'], $from);
            $y = self::y((int) $e['string']);
            $svg .= '<g class="tab-note" data-i="' . $i . '">';
            $svg .= '<rect class="tab-hit" x="' . $f($x - 12) . '" y="' . (self::y(1) - 8) . '" width="24" height="' . ($h - self::y(1) + 4) . '" rx="4"/>';
            if ($e['tech'] !== null && $prev !== null && $prev['start'] >= $from - 1e-9) {
                $px = self::x((float) $prev['start'], $from);
                $mid = ($px + $x) / 2;
                $pf = $prev['release'] || $prev['bend'] === null ? $prev['fret'] : $prev['bend'];
                if ($e['tech'] === 's') {
                    $up = $e['fret'] > $pf;
                    $svg .= '<line class="tab-slide" x1="' . $f($px + 7) . '" y1="' . ($y + ($up ? 3 : -3)) . '" x2="' . $f($x - 7) . '" y2="' . ($y + ($up ? -3 : 3)) . '" stroke-width="1.2"/>';
                } else {
                    $svg .= '<path class="tab-slur" d="M' . $f($px + 2) . ' ' . ($y - 7) . ' Q' . $f($mid) . ' ' . ($y - 12) . ' ' . $f($x - 2) . ' ' . ($y - 7) . '" stroke-width="1.2" fill="none"/>';
                }
                $svg .= '<text class="tab-tech" x="' . $f($mid) . '" y="' . ($y - 15) . '" text-anchor="middle">' . e($e['tech']) . '</text>';
            }
            $row = 0;
            foreach ($e['notes'] as $n) {
                $ny = self::y((int) $n['string']);
                $num = self::fretText($n);
                $svg .= '<text class="tab-num' . ($n['dead'] ? ' dead' : '') . ($e['palmMute'] ? ' pm' : '') . '" x="' . $f($x) . '" y="' . ($ny + 4) . '" text-anchor="middle">' . e($num) . '</text>';
                if ($n['dead']) {
                    continue;
                }
                $svg .= '<text class="tab-tok role-' . e($n['role']) . '" x="' . $f($x) . '" y="' . ($bottom + 20 + 26 * $row) . '" text-anchor="middle">' . e(Pitch::display((string) $n['token'])) . '</text>';
                $svg .= '<text class="tab-note-name" x="' . $f($x) . '" y="' . ($bottom + 35 + 26 * $row) . '" text-anchor="middle">' . e(Pitch::display((string) $n['note'])) . '</text>';
                $row++;
            }
            if ($e['vibrato']) {
                $top = $e['notes'][0];
                $svg .= '<text class="tab-tech" x="' . $f($x + 4 + 3.6 * strlen(self::fretText($top))) . '" y="' . (self::y((int) $top['string']) + 4) . '">~</text>';
            }
            if (($e['pick'] ?? null) !== null) {
                $svg .= $e['pick'] === 'down'
                    ? '<path class="tab-pick" d="M' . $f($x - 4) . ' ' . $pickY . ' V' . ($pickY - 7) . ' H' . $f($x + 4) . ' V' . $pickY . '" stroke-width="1.4" fill="none"/>'
                    : '<path class="tab-pick" d="M' . $f($x - 4) . ' ' . ($pickY - 7) . ' L' . $f($x) . ' ' . $pickY . ' L' . $f($x + 4) . ' ' . ($pickY - 7) . '" stroke-width="1.4" fill="none"/>';
            }
            $svg .= '</g>';
            $prev = $e + ['i' => $i];
        }
        if ($hasPm) {
            $svg .= self::palmMutes($m, $from, $to, $pmY, $f);
        }
        return $svg . '</svg>';
    }

    /** "7", "7b9", "7pb9r", "x". @param array<string,mixed> $n */
    private static function fretText(array $n): string
    {
        if ($n['dead']) {
            return 'x';
        }
        return $n['fret'] . ($n['bend'] !== null ? ($n['prebend'] ? 'pb' : 'b') . $n['bend'] . ($n['release'] ? 'r' : '') : '');
    }

    /**
     * "PM" over each run of palm-muted notes, with a dashed line to the last note of the run.
     *
     * @param array<string,mixed> $m
     */
    private static function palmMutes(array $m, float $from, float $to, int $y, callable $f): string
    {
        $runs = [];
        $run = null;
        foreach ($m['events'] as $e) {
            if ($e['kind'] !== 'note' || $e['start'] < $from - 1e-9 || $e['start'] >= $to - 1e-9) {
                continue;
            }
            if ($e['palmMute']) {
                $run === null ? $run = [$e['start'], $e['start']] : $run[1] = $e['start'];
            } elseif ($run !== null) {
                $runs[] = $run;
                $run = null;
            }
        }
        if ($run !== null) {
            $runs[] = $run;
        }
        $svg = '';
        foreach ($runs as [$a, $b]) {
            $xa = self::x((float) $a, $from);
            $xb = self::x((float) $b, $from);
            $svg .= '<text class="tab-pm" x="' . $f($xa - 8) . '" y="' . $y . '">PM</text>';
            if ($xb - $xa > 20) {
                $svg .= '<line class="tab-pm-line" x1="' . $f($xa + 12) . '" x2="' . $f($xb + 4) . '" y1="' . ($y - 4) . '" y2="' . ($y - 4) . '" stroke-width="1" stroke-dasharray="3 3"/>';
            }
        }
        return $svg;
    }

    /**
     * The phrase in words, for screen readers and anyone who prefers text.
     *
     * @param array<string,mixed> $m
     * @return string[]
     */
    public static function describe(array $m): array
    {
        $out = [];
        $chordAt = static function (float $at) use ($m): ?string {
            $name = null;
            foreach ($m['chords'] as $c) {
                if ($at >= $c['start'] - 1e-9) {
                    $name = $c['symbol'];
                }
            }
            return $name;
        };
        foreach ($m['events'] as $e) {
            $len = self::length((float) $e['beats']);
            if ($e['kind'] === 'rest') {
                $out[] = "Rest, {$len}";
                continue;
            }
            $tech = match ($e['tech']) {
                'h' => 'hammer-on to ', 'p' => 'pull-off to ', 's' => 'slide to ', default => '',
            };
            $chord = $chordAt((float) $e['start']);
            $parts = [];
            foreach ($e['notes'] as $n) {
                if ($n['dead']) {
                    $parts[] = "muted string {$n['string']} (x)";
                    continue;
                }
                $fn = match ($n['fn']) {
                    'chord' => 'chord tone', 'scale' => 'scale tone', default => 'chromatic',
                };
                $bend = '';
                if ($n['bend'] !== null) {
                    $bend = $n['prebend'] ? ", bent up to the pitch of fret {$n['bend']} before picking" : ", bent up to the pitch of fret {$n['bend']}";
                    if ($n['release']) {
                        $bend .= ' and released to ' . Pitch::display((string) ($n['releaseNote'] ?? ''));
                    }
                }
                $parts[] = Pitch::display((string) $n['note']) . ' (' . Pitch::display((string) $n['token']) . ($chord !== null ? ' of ' . $chord : '') . ", {$fn})"
                    . ", string {$n['string']} fret {$n['fret']}" . $bend;
            }
            $lead = count($parts) > 1 ? 'Together: ' . implode('; ', $parts) : $parts[0];
            $out[] = ucfirst($tech . $lead)
                . (($e['palmMute'] ?? false) ? ', palm-muted' : '')
                . ($e['vibrato'] ? ', with vibrato' : '')
                . (($e['pick'] ?? null) !== null ? ', ' . $e['pick'] . 'stroke' : '')
                . ", {$len}";
        }
        return $out;
    }

    private static function length(float $beats): string
    {
        return match (true) {
            abs($beats - 0.25) < 1e-9 => 'a quarter beat',
            abs($beats - 0.5) < 1e-9 => 'half a beat',
            abs($beats - 0.75) < 1e-9 => 'three quarters of a beat',
            abs($beats - 1) < 1e-9 => '1 beat',
            default => rtrim(rtrim(number_format($beats, 2, '.', ''), '0'), '.') . ' beats',
        };
    }
}
