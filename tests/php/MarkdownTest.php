<?php

declare(strict_types=1);

namespace Tests;

use App\Modules\Lessons\Markdown;
use PHPUnit\Framework\TestCase;

final class MarkdownTest extends TestCase
{
    public function testEscapesEverythingItDoesNotKnow(): void
    {
        $html = Markdown::render("<script>alert(1)</script>\n\n<b onclick=x>hi</b> & \"q\"");
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('<b ', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringContainsString('&amp; &quot;q&quot;', $html);
    }

    public function testInlineFormatting(): void
    {
        $this->assertSame('<strong>bold</strong> and <em>it</em> and <code>a*b*c</code>', Markdown::inline('**bold** and *it* and `a*b*c`'));
        $this->assertSame('<a href="/fretboard?root=A">open</a>', Markdown::inline('[open](/fretboard?root=A)'));
        $this->assertSame('<a href="https://example.org/x" rel="noopener noreferrer">ext</a>', Markdown::inline('[ext](https://example.org/x)'));
        // Unsafe link targets stay as text.
        $this->assertSame('[x](javascript:alert(1))', Markdown::inline('[x](javascript:alert(1))'));
        $this->assertSame('[x](http://insecure.example)', Markdown::inline('[x](http://insecure.example)'));
        // A lone asterisk in music text is not emphasis.
        $this->assertSame('5 * 3 and 2*', Markdown::inline('5 * 3 and 2*'));
    }

    public function testBlocks(): void
    {
        $md = "### Heading\n\nA paragraph\nwrapped.\n\n- one\n- two\n  continued\n\n1. first\n2. second\n\n> quoted\n\n| A | B |\n| --- | --- |\n| 1 | **2** |";
        $html = Markdown::render($md);
        $this->assertStringContainsString('<h3>Heading</h3>', $html);
        $this->assertStringContainsString('<p>A paragraph wrapped.</p>', $html);
        $this->assertStringContainsString('<ul><li>one</li><li>two continued</li></ul>', $html);
        $this->assertStringContainsString('<ol><li>first</li><li>second</li></ol>', $html);
        $this->assertStringContainsString('<blockquote><p>quoted</p></blockquote>', $html);
        $this->assertStringContainsString('<th scope="col">A</th>', $html);
        $this->assertStringContainsString('<td><strong>2</strong></td>', $html);
    }

    public function testWidgetsGoToTheCallbackInOrder(): void
    {
        $md = "Text\n[[fretboard root=A scale=major caption=\"Two words\"]]\nMore\n\n[[backing progression=i-iv-v key=G]]";
        $seen = [];
        $html = Markdown::render($md, function (string $name, array $attrs, int $i) use (&$seen): string {
            $seen[] = [$name, $attrs, $i];
            return "<W{$i}>";
        });
        $this->assertSame([
            ['fretboard', ['root' => 'A', 'scale' => 'major', 'caption' => 'Two words'], 0],
            ['backing', ['progression' => 'i-iv-v', 'key' => 'G'], 1],
        ], $seen);
        $this->assertStringContainsString("<p>Text</p>\n<W0>\n<p>More</p>\n<W1>", $html);
        $this->assertCount(2, Markdown::widgets($md));
        $this->assertSame([], Markdown::brokenWidgets($md));
        $this->assertSame(['[[fretboard root=A'], Markdown::brokenWidgets("[[fretboard root=A\nx"));
    }

    public function testChecklist(): void
    {
        $md = "Intro.\n\n- [ ] I can do one.\n- [x] I can do **two**.\n- not a check";
        $this->assertSame(['I can do one.', 'I can do **two**.'], Markdown::checklist($md));
        $this->assertSame("Intro.\n\n- not a check", Markdown::withoutChecklist($md));
        $this->assertStringContainsString('<li class="check">I can do one.</li>', Markdown::render($md));
    }
}
