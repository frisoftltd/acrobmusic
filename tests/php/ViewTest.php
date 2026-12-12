<?php

declare(strict_types=1);

namespace Tests;

use App\Core\View;
use App\Modules\Dashboard\DashboardService;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeDashboardRepository;

final class ViewTest extends TestCase
{
    private function view(): View
    {
        return new View(dirname(__DIR__, 2) . '/templates');
    }

    public function testEscapeHelperEscapesQuotesAndTags(): void
    {
        $this->view();
        $this->assertSame('&lt;b&gt; &quot;x&quot; &#039;y&#039; &amp;', e('<b> "x" \'y\' &'));
    }

    public function testDisplayNameIsEscapedOnTheDashboard(): void
    {
        $repo = new FakeDashboardRepository();
        $repo->pillars = [['id' => 1, 'code' => 'p', 'name' => 'Pillar <i>one</i>', 'priority' => 1]];
        $name = '<script>alert("x")</script>';
        $model = (new DashboardService($repo, new \Tests\Support\FakeLibraryRepository()))->build(
            ['id' => 1, 'display_name' => $name, 'timezone' => 'Africa/Kigali'],
            new DateTimeImmutable('2026-12-12 10:00:00', new DateTimeZone('UTC'))
        );

        $html = $this->view()->render('dashboard/index', ['d' => $model]);

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('Welcome back, &lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;', $html);
        $this->assertStringNotContainsString('<i>one</i>', $html);
        $this->assertStringContainsString('Pillar &lt;i&gt;one&lt;/i&gt;', $html);
    }

    public function testLayoutWrapsTheContentAndEscapesTheTitle(): void
    {
        $html = $this->view()->render('auth/login', [
            'title' => 'A <b>title</b>',
            'user' => null,
            'nav' => [],
            'currentPath' => '/login',
            'csrfField' => '<input type="hidden" name="_csrf" value="t">',
            'error' => 'Bad <login>',
            'identifier' => '"><x>',
        ], 'layout');

        $this->assertStringContainsString('<title>A &lt;b&gt;title&lt;/b&gt; · Guitar Mastery</title>', $html);
        $this->assertStringContainsString('Bad &lt;login&gt;', $html);
        $this->assertStringContainsString('value="&quot;&gt;&lt;x&gt;"', $html);
        $this->assertStringContainsString('<input type="hidden" name="_csrf" value="t">', $html);
        $this->assertStringNotContainsString('Sign out', $html);
    }

    public function testNavAndSignOutShowOnlyForASignedInUser(): void
    {
        $html = $this->view()->render('auth/login', [
            'title' => 'T',
            'user' => ['id' => 1, 'display_name' => 'A'],
            'nav' => [['label' => 'Dashboard', 'path' => '/dashboard']],
            'currentPath' => '/dashboard',
            'csrfField' => '',
            'error' => null,
            'identifier' => '',
        ], 'layout');

        $this->assertStringContainsString('<a href="/dashboard" aria-current="page">Dashboard</a>', $html);
        $this->assertStringContainsString('Sign out', $html);
    }

    public function testBadTemplateNamesAreRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->view()->render('../config/modules');
    }

    public function testMissingTemplateIsAnError(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->view()->render('does/not/exist');
    }
}
