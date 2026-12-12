<?php

declare(strict_types=1);

namespace App\Modules\Lessons;

/**
 * The small, safe Markdown subset lessons are written in. Every character of the source is escaped;
 * only the constructs below produce HTML, so a lesson file can never inject markup or scripts.
 *
 * Blocks: "### " and "#### " headings, paragraphs, "- " / "* " lists, "1. " lists, "- [ ] " checklist
 * items (rendered as a plain list here; the self-assessment form reads them separately), "> " quotes,
 * pipe tables with a "---" separator row, and widget lines "[[name key=value ...]]" handed to a callback.
 * Inline: `code`, **bold**, *italic*, [text](/path or https://...).
 */
final class Markdown
{
    /** A widget tag alone on its line. */
    public const WIDGET_LINE = '/^\[\[([a-z]+)((?:\s+[a-z]+=(?:"[^"]*"|[^\s\]"]+))*)\s*\]\]$/D';

    /**
     * @param callable(string,array<string,string>,int):string $widget renders a widget (name, attributes, index in this text)
     */
    public static function render(string $md, ?callable $widget = null): string
    {
        $lines = preg_split('/\R/', str_replace("\t", '    ', $md)) ?: [];
        $html = [];
        $para = [];
        $n = count($lines);
        $widgetIndex = 0;
        $flush = static function () use (&$para, &$html): void {
            if ($para !== []) {
                $html[] = '<p>' . self::inline(implode(' ', $para)) . '</p>';
                $para = [];
            }
        };

        for ($i = 0; $i < $n; $i++) {
            $line = rtrim($lines[$i]);
            $trim = ltrim($line);
            if ($trim === '') {
                $flush();
                continue;
            }
            if (preg_match(self::WIDGET_LINE, $trim, $m) === 1) {
                $flush();
                $html[] = $widget !== null ? $widget($m[1], self::attributes($m[2]), $widgetIndex) : '';
                $widgetIndex++;
                continue;
            }
            if (preg_match('/^(#{3,4})\s+(.+)$/', $trim, $m) === 1) {
                $flush();
                $level = strlen($m[1]);
                $html[] = "<h{$level}>" . self::inline($m[2]) . "</h{$level}>";
                continue;
            }
            if (str_starts_with($trim, '>')) {
                $flush();
                $quote = [];
                while ($i < $n && str_starts_with(ltrim($lines[$i]), '>')) {
                    $quote[] = ltrim(substr(ltrim($lines[$i]), 1));
                    $i++;
                }
                $i--;
                $html[] = '<blockquote>' . self::render(implode("\n", $quote), $widget) . '</blockquote>';
                continue;
            }
            if (str_starts_with($trim, '|') && $i + 1 < $n && preg_match('/^\|?\s*:?-{3,}/', trim($lines[$i + 1])) === 1) {
                $flush();
                $rows = [];
                while ($i < $n && str_starts_with(trim($lines[$i]), '|')) {
                    $rows[] = trim($lines[$i]);
                    $i++;
                }
                $i--;
                $html[] = self::table($rows);
                continue;
            }
            if (preg_match('/^([-*]|\d+\.)\s+/', $trim, $m) === 1) {
                $flush();
                $ordered = $m[1] !== '-' && $m[1] !== '*';
                $items = [];
                while ($i < $n) {
                    $l = rtrim($lines[$i]);
                    $t = ltrim($l);
                    if (preg_match('/^([-*]|\d+\.)\s+(.*)$/', $t, $mm) === 1 && strlen($l) - strlen($t) < 2) {
                        $items[] = $mm[2];
                    } elseif ($t !== '' && $items !== [] && strlen($l) - strlen($t) >= 2) {
                        $items[count($items) - 1] .= ' ' . $t;   // continuation line, indented
                    } else {
                        break;
                    }
                    $i++;
                }
                $i--;
                $tag = $ordered ? 'ol' : 'ul';
                $lis = array_map(static function (string $item): string {
                    if (preg_match('/^\[( |x|X)\]\s+(.*)$/', $item, $c) === 1) {
                        return '<li class="check">' . self::inline($c[2]) . '</li>';
                    }
                    return '<li>' . self::inline($item) . '</li>';
                }, $items);
                $html[] = "<{$tag}>" . implode('', $lis) . "</{$tag}>";
                continue;
            }
            $para[] = $trim;
        }
        $flush();
        return implode("\n", $html);
    }

    /** Checklist items ("- [ ] text") in a section, in order, as raw Markdown text. @return string[] */
    public static function checklist(string $md): array
    {
        preg_match_all('/^[ \t]*[-*][ \t]+\[[ xX]\][ \t]+(.+)$/m', $md, $m);
        return array_map('trim', $m[1]);
    }

    /** The section text without its checklist items. */
    public static function withoutChecklist(string $md): string
    {
        return (string) preg_replace('/^[ \t]*[-*][ \t]+\[[ xX]\][ \t]+.+$\R?/m', '', $md);
    }

    /** Every widget tag in a text, in order. @return array<int,array{name:string,attrs:array<string,string>}> */
    public static function widgets(string $md): array
    {
        $out = [];
        foreach (preg_split('/\R/', $md) ?: [] as $line) {
            if (preg_match(self::WIDGET_LINE, trim($line), $m) === 1) {
                $out[] = ['name' => $m[1], 'attrs' => self::attributes($m[2])];
            }
        }
        return $out;
    }

    /** Lines that look like a widget tag but do not parse. @return string[] */
    public static function brokenWidgets(string $md): array
    {
        $out = [];
        foreach (preg_split('/\R/', $md) ?: [] as $line) {
            $t = trim($line);
            if (str_contains($t, '[[') && preg_match(self::WIDGET_LINE, $t) !== 1) {
                $out[] = $t;
            }
        }
        return $out;
    }

    /** @return array<string,string> */
    public static function attributes(string $src): array
    {
        preg_match_all('/([a-z]+)=("([^"]*)"|[^\s\]"]+)/', $src, $m, PREG_SET_ORDER);
        $out = [];
        foreach ($m as $a) {
            $out[$a[1]] = str_starts_with($a[2], '"') ? $a[3] : $a[2];
        }
        return $out;
    }

    public static function inline(string $text): string
    {
        $s = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        // Code spans first, kept away from the other rules.
        $codes = [];
        $s = (string) preg_replace_callback('/`([^`]+)`/', static function (array $m) use (&$codes): string {
            $codes[] = '<code>' . $m[1] . '</code>';
            return "\x00" . (count($codes) - 1) . "\x00";
        }, $s);
        $s = (string) preg_replace_callback(
            '/\[([^\]]+)\]\(((?:\/|https:\/\/)[^)\s]*)\)/',
            static function (array $m): string {
                $external = str_starts_with($m[2], 'https://');
                return '<a href="' . $m[2] . '"' . ($external ? ' rel="noopener noreferrer"' : '') . '>' . $m[1] . '</a>';
            },
            $s
        );
        $s = (string) preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $s);
        $s = (string) preg_replace('/(?<![\w*])\*(?!\s)(.+?)(?<!\s)\*(?![\w*])/', '<em>$1</em>', $s);
        return (string) preg_replace_callback("/\x00(\d+)\x00/", static fn (array $m): string => $codes[(int) $m[1]], $s);
    }

    /** @param string[] $rows */
    private static function table(array $rows): string
    {
        $cells = static fn (string $row): array => array_map('trim', explode('|', trim($row, '| ')));
        $head = $cells($rows[0]);
        $out = '<div class="table-wrap"><table><thead><tr>';
        foreach ($head as $h) {
            $out .= '<th scope="col">' . self::inline($h) . '</th>';
        }
        $out .= '</tr></thead><tbody>';
        foreach (array_slice($rows, 2) as $row) {
            $out .= '<tr>';
            foreach ($cells($row) as $c) {
                $out .= '<td>' . self::inline($c) . '</td>';
            }
            $out .= '</tr>';
        }
        return $out . '</tbody></table></div>';
    }
}
