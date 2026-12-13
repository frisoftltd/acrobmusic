<?php

declare(strict_types=1);

namespace App\Modules\Lessons;

/**
 * The HTML a widget is drawn into on the lesson page. Everything that can be drawn on the server is
 * (the phrase tab, the backing chord chart, a text summary); the page script adds the fretboard and
 * chord diagram drawings, sound and playback. Controls that need the script start hidden.
 */
final class WidgetHtml
{
    private const TEMPOS = [50, 60, 70, 80, 90, 100, 110, 120, 140, 160];

    /** @param array<string,mixed> $m */
    public static function render(int $n, array $m): string
    {
        $head = '<figcaption><span class="lw-title">' . e($m['title']) . '</span>'
            . ($m['detail'] !== null ? ' <span class="muted small">' . e($m['detail']) . '</span>' : '') . '</figcaption>';
        $caption = $m['caption'] !== null ? '<p class="lw-caption">' . Markdown::inline((string) $m['caption']) . '</p>' : '';
        $open = '<figure class="lw lw-' . e($m['type']) . '" id="w' . $n . '" data-w="' . $n . '">';
        return match ($m['type']) {
            'fretboard' => $open . $head
                . '<div class="lw-scroll"><div class="lw-board" aria-label="' . e($m['title']) . '"></div></div>'
                . '<p class="muted small lw-summary">' . e($m['summary']) . '</p>' . $caption
                . '<p class="small"><a href="' . e($m['href']) . '">Open on the fretboard</a></p></figure>',
            'chord' => $open . $head
                . '<div class="lw-chord-host"></div>'
                . '<p class="muted small lw-summary">' . e($m['summary']) . '</p>' . $caption
                . '<p class="small"><a href="' . e($m['href']) . '">All shapes on the fretboard</a></p></figure>',
            'phrase' => $open . $head
                . '<div class="lw-tab' . (($m['quiz'] ?? false) ? ' lw-quiz' : '') . '">' . TabSvg::render($m, 'Tab: ' . $m['title']) . '</div>'
                . self::controls($n, (int) $m['bpm'], 'Play phrase', true)
                . (($m['quiz'] ?? false) ? '<p class="lw-reveal" hidden><button type="button" class="button secondary lw-show">Show the answer</button></p>' : '')
                . $caption
                . '<details class="small lw-words"><summary>The notes in words</summary><ol>'
                . implode('', array_map(static fn (string $s): string => '<li>' . e($s) . '</li>', TabSvg::describe($m)))
                . '</ol></details></figure>',
            'backing' => $open . $head
                . '<ol class="lw-chart" aria-label="Chords in order">'
                . implode('', array_map(static fn (array $c, int $i): string => '<li class="beats-' . (int) $c['beats'] . '" data-c="' . $i . '">'
                    . '<span class="roman">' . e($c['roman']) . '</span><span class="sym">' . e($c['symbol']) . '</span>'
                    . '<span class="muted small">' . (int) $c['beats'] . ' beats</span></li>', $m['chords'], array_keys($m['chords'])))
                . '</ol>'
                . self::controls($n, (int) $m['tempo'], 'Play backing track', false) . $caption
                . '<p class="small"><a href="' . e($m['href']) . '">Chord shapes for this progression</a></p></figure>',
            default => '',
        };
    }

    private static function controls(int $n, int $tempo, string $play, bool $phrase): string
    {
        $tempos = self::TEMPOS;
        if (!in_array($tempo, $tempos, true)) {
            $tempos[] = $tempo;
            sort($tempos);
        }
        $opts = implode('', array_map(static fn (int $t): string => '<option value="' . $t . '"' . ($t === $tempo ? ' selected' : '') . '>' . $t . ' BPM</option>', $tempos));
        $extra = $phrase
            ? '<label class="lw-check"><input type="checkbox" class="lw-comp" checked> With chords</label>'
                . '<label class="lw-check"><input type="checkbox" class="lw-click"> Click</label>'
                . '<label class="lw-check"><input type="checkbox" class="lw-loop"> Loop</label>'
            : '<label class="lw-check"><input type="checkbox" class="lw-click" checked> Click</label>';
        return '<div class="lw-controls" hidden>'
            . '<button type="button" class="button lw-play">' . e($play) . '</button>'
            . '<button type="button" class="button secondary lw-stop" hidden>Stop</button>'
            . '<label class="lw-tempo">Tempo <select class="lw-bpm" id="w' . $n . '-bpm">' . $opts . '</select></label>' . $extra
            . '<span class="lw-status muted small" role="status"></span></div>';
    }
}
