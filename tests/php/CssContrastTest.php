<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Reads the colours from public/assets/css/app.css and checks WCAG contrast, so a later edit
 * that breaks readability fails the build. Text needs 4.5:1; graphics and control borders need 3:1.
 */
final class CssContrastTest extends TestCase
{
    /** @var array<string,string> */
    private static array $vars = [];

    public static function setUpBeforeClass(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/css/app.css');
        $start = (int) strpos($css, ':root');
        $root = substr($css, $start, (int) strpos($css, '}', $start) - $start);
        preg_match_all('/--([a-z0-9-]+):\s*([^;]+);/', $root, $m, PREG_SET_ORDER);
        foreach ($m as $r) {
            self::$vars[$r[1]] = trim($r[2]);
        }
    }

    /** @return array{0:float,1:float,2:float} */
    private static function rgb(string $name): array
    {
        $v = self::$vars[$name] ?? throw new \RuntimeException("CSS variable --{$name} not found");
        if (preg_match('/^#([0-9a-f]{6})$/i', $v, $h) === 1) {
            return [hexdec(substr($h[1], 0, 2)), hexdec(substr($h[1], 2, 2)), hexdec(substr($h[1], 4, 2))];
        }
        throw new \RuntimeException("--{$name} is not a plain #rrggbb colour: {$v}");
    }

    /** A colour with alpha laid over a background. @return array{0:float,1:float,2:float} */
    private static function blend(string $overlayVar, string $baseVar): array
    {
        $v = self::$vars[$overlayVar];
        preg_match('/rgba\(\s*(\d+),\s*(\d+),\s*(\d+),\s*([0-9.]+)\s*\)/', $v, $m);
        $base = self::rgb($baseVar);
        $a = (float) $m[4];
        return [
            (int) $m[1] * $a + $base[0] * (1 - $a),
            (int) $m[2] * $a + $base[1] * (1 - $a),
            (int) $m[3] * $a + $base[2] * (1 - $a),
        ];
    }

    /** @param array{0:float,1:float,2:float} $c */
    private static function luminance(array $c): float
    {
        $lin = array_map(static function (float $v): float {
            $v /= 255;
            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, $c);
        return 0.2126 * $lin[0] + 0.7152 * $lin[1] + 0.0722 * $lin[2];
    }

    /** @param array{0:float,1:float,2:float} $a @param array{0:float,1:float,2:float} $b */
    private static function ratio(array $a, array $b): float
    {
        [$hi, $lo] = [max(self::luminance($a), self::luminance($b)), min(self::luminance($a), self::luminance($b))];
        return ($hi + 0.05) / ($lo + 0.05);
    }

    /** @return array<string,array{string,string,float}> */
    public static function textPairs(): array
    {
        $pairs = [];
        foreach (['text', 'muted', 'accent'] as $fg) {
            foreach (['bg', 'surface', 'surface-2'] as $bg) {
                $pairs["{$fg} on {$bg}"] = [$fg, $bg, 4.5];
            }
        }
        $pairs['button text on accent'] = ['accent-text', 'accent', 4.5];
        $pairs['alert text on alert background'] = ['alert-text', 'alert-bg', 4.5];
        $pairs['hero tile text'] = ['text', 'bg', 4.5];
        return $pairs;
    }

    #[DataProvider("textPairs")]
    public function testTextContrast(string $fg, string $bg, float $min): void
    {
        $this->assertGreaterThanOrEqual($min, self::ratio(self::rgb($fg), self::rgb($bg)), "--{$fg} on --{$bg}");
    }

    public function testTextOnTheTintedHighlightsStaysReadable(): void
    {
        // The accent-soft tint sits on the raised surface (current ladder step, badges).
        $tint = self::blend('accent-soft', 'surface-2');
        foreach (['text', 'muted', 'accent'] as $fg) {
            $this->assertGreaterThanOrEqual(4.5, self::ratio(self::rgb($fg), $tint), "--{$fg} on the accent tint");
        }
    }

    public function testTextOnTheHeroGradientStartColour(): void
    {
        // The hero gradient starts at #2b1f17, the lightest background text sits on.
        $heroStart = [0x2b, 0x1f, 0x17];
        $this->assertGreaterThanOrEqual(4.5, self::ratio(self::rgb('text'), $heroStart));
        $this->assertGreaterThanOrEqual(4.5, self::ratio(self::rgb('muted'), $heroStart));
    }

    public function testLevelColoursAreVisibleGraphics(): void
    {
        foreach (['lv0', 'lv1', 'lv2', 'lv3', 'lv4'] as $lv) {
            foreach (['surface', 'surface-2'] as $bg) {
                $this->assertGreaterThanOrEqual(3.0, self::ratio(self::rgb($lv), self::rgb($bg)), "--{$lv} on --{$bg}");
            }
        }
    }

    public function testLevelColoursClimbInBrightness(): void
    {
        $lum = array_map(static fn (string $n): float => self::luminance(self::rgb($n)), ['lv0', 'lv1', 'lv2', 'lv3', 'lv4']);
        $sorted = $lum;
        sort($sorted);
        $this->assertSame($sorted, $lum, 'the ramp goes from muted grey up to bright brass');
    }

    public function testToneRoleColoursAreVisibleOnTheChipBackground(): void
    {
        foreach (['root', 'third', 'fifth', 'seventh', 'sixth', 'extension', 'suspension', 'colour', 'chromatic'] as $role) {
            foreach (['surface', 'surface-2'] as $bg) {
                $this->assertGreaterThanOrEqual(3.0, self::ratio(self::rgb('role-' . $role), self::rgb($bg)), "--role-{$role} on --{$bg}");
            }
        }
    }

    public function testTabIntervalLabelsAreReadableText(): void
    {
        // Lesson phrase tabs write each note's interval in its role colour, as small text on --surface-2.
        foreach (['root', 'third', 'fifth', 'seventh', 'sixth', 'extension', 'suspension', 'colour', 'chromatic'] as $role) {
            $this->assertGreaterThanOrEqual(4.5, self::ratio(self::rgb('role-' . $role), self::rgb('surface-2')), "tab label --role-{$role}");
        }
        $this->assertGreaterThanOrEqual(4.5, self::ratio(self::rgb('muted'), self::rgb('surface-2')), 'tab note names and counts');
    }

    public function testFormControlBordersAreVisible(): void
    {
        foreach (['bg', 'surface', 'surface-2'] as $bg) {
            $this->assertGreaterThanOrEqual(3.0, self::ratio(self::rgb('field'), self::rgb($bg)), "--field on --{$bg}");
        }
    }

    public function testTheStylesheetAvoidsExternalResources(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/css/app.css');
        $this->assertStringNotContainsString('@import', $css);
        $this->assertStringNotContainsString('http://', $css);
        $this->assertStringNotContainsString('https://', $css);
        $this->assertStringNotContainsString('url(', $css, 'the CSP only allows same-origin resources; none are needed');
        $this->assertStringContainsString('prefers-reduced-motion', $css);
    }

    public function testFretboardNoteLabelsAreReadable(): void
    {
        // Solid markers carry dark text on the role colour; rings and plain markers carry light text on dark fills.
        foreach (['root', 'third', 'fifth', 'seventh', 'sixth', 'extension', 'suspension', 'colour', 'chromatic'] as $role) {
            $this->assertGreaterThanOrEqual(4.5, self::ratio(self::rgb('accent-text'), self::rgb('role-' . $role)), "label on --role-{$role}");
        }
        $this->assertGreaterThanOrEqual(4.5, self::ratio(self::rgb('accent-text'), self::rgb('accent')), 'label on a found note');
        $this->assertGreaterThanOrEqual(4.5, self::ratio(self::rgb('text'), self::rgb('surface-2')), 'label on a plain note');
        $this->assertGreaterThanOrEqual(4.5, self::ratio(self::rgb('text'), self::rgb('bg')), 'label inside a ring');
    }

    public function testFretboardGraphicsStandOutFromTheWood(): void
    {
        foreach (['root', 'third', 'fifth', 'seventh', 'sixth', 'extension', 'suspension', 'colour', 'chromatic'] as $role) {
            $this->assertGreaterThanOrEqual(3.0, self::ratio(self::rgb('role-' . $role), self::rgb('fb-wood')), "--role-{$role} on the wood");
        }
        foreach (['fb-fret', 'fb-string', 'fb-miss', 'accent', 'field'] as $name) {
            $this->assertGreaterThanOrEqual(3.0, self::ratio(self::rgb($name), self::rgb('fb-wood')), "--{$name} on the wood");
        }
        $this->assertGreaterThanOrEqual(4.5, self::ratio(self::rgb('muted'), self::rgb('surface')), 'string names and fret numbers');
    }
}

