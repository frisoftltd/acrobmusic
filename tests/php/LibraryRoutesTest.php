<?php

declare(strict_types=1);

namespace Tests;

use App\Core\App;
use App\Core\ArraySession;
use App\Core\Config;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Core\Services;
use App\Modules\Dashboard\DashboardModule;
use App\Modules\Library\LibraryModule;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeDashboardRepository;
use Tests\Support\FakeLibraryRepository;
use Tests\Support\FakeUserStore;

final class LibraryRoutesTest extends TestCase
{
    private ArraySession $session;
    private FakeLibraryRepository $library;
    private FakeDashboardRepository $dashboard;

    protected function setUp(): void
    {
        $this->session = new ArraySession();
        $this->library = FakeLibraryRepository::fromSeed();
        $this->library->pillars[] = ['id' => 5, 'code' => 'styles', 'name' => 'Musical styles', 'priority' => 6];
        $this->dashboard = new FakeDashboardRepository();
        $this->dashboard->pillars = [
            ['id' => 1, 'code' => 'harmony', 'name' => 'Advanced chords and harmony', 'priority' => 2],
            ['id' => 5, 'code' => 'styles', 'name' => 'Musical styles', 'priority' => 6],
        ];
    }

    private function app(): App
    {
        $store = new FakeUserStore();
        $store->addUser(7, 'alex@example.com', 'correct horse battery', 'Alex');
        $config = new Config(['APP_ENV' => 'production']);
        $services = new Services($config, new Db($config), $this->session, $store, dirname(__DIR__, 2) . '/templates');
        return new App($config, $services, [
            new DashboardModule($this->dashboard, $this->library),
            new LibraryModule($this->library),
        ]);
    }

    private function get(App $app, string $uri): Response
    {
        return $app->handle(new Request('GET', $uri));
    }

    public function testBothPagesRedirectToLoginWithoutASession(): void
    {
        $app = $this->app();
        foreach (['/pillars/harmony', '/skills/chord-maj', '/pillars/nope', '/skills/nope'] as $uri) {
            $res = $this->get($app, $uri);
            $this->assertSame(303, $res->status, $uri);
            $this->assertSame('/login', $res->headers['Location'], $uri);
        }
    }

    public function testUnknownPillarAndSkillGiveAStyled404(): void
    {
        $this->session->set('uid', 7);
        $app = $this->app();
        foreach (['/pillars/nope', '/skills/nope', '/skills/' . rawurlencode('chord-7#99')] as $uri) {
            $res = $this->get($app, $uri);
            $this->assertSame(404, $res->status, $uri);
            $this->assertStringContainsString('<title>Not found', $res->body);
            $this->assertStringContainsString('class="topbar"', $res->body, 'styled with the normal layout');
            $this->assertStringContainsString('Back to the dashboard', $res->body);
            $this->assertArrayHasKey('Content-Security-Policy', $res->headers);
        }
    }

    public function testASkillCodeContainingAHashRoundTrips(): void
    {
        $this->session->set('uid', 7);
        $app = $this->app();

        // The pillar page links to it with the # encoded...
        $pillar = $this->get($app, '/pillars/harmony');
        $this->assertSame(200, $pillar->status);
        $this->assertStringContainsString('href="/skills/chord-7%235"', $pillar->body);
        $this->assertStringContainsString('href="/skills/chord-maj7%2311"', $pillar->body);

        // ...and following that link finds the skill.
        $skill = $this->get($app, '/skills/chord-7%235');
        $this->assertSame(200, $skill->status);
        preg_match_all('/<span class="tone-token">([^<]+)<\/span>/', $skill->body, $m);
        $this->assertSame(['1', '3', '#5', 'b7'], $m[1], 'the formula of 7#5 as rendered chips');
        $this->assertStringContainsString('augmented 5th', $skill->body);
        $this->assertSame(200, $this->get($app, '/skills/' . rawurlencode('chord-maj7#11'))->status);
    }

    public function testPillarPageRendersGroupsWithAnchors(): void
    {
        $this->session->set('uid', 7);
        $res = $this->get($this->app(), '/pillars/harmony');
        $this->assertSame(200, $res->status);
        $this->assertStringContainsString('id="chord"', $res->body);
        $this->assertStringContainsString('id="progression"', $res->body);
        $this->assertStringContainsString('Priority 2', $res->body);
        $this->assertStringContainsString('aria-label="Mastery 0 percent"', $res->body);
        $this->assertSame(1, preg_match('/id="chord".*id="progression"/s', $res->body), 'chords come before progressions');
    }

    public function testPillarWithoutSkillsRendersItsEmptyMessage(): void
    {
        $this->session->set('uid', 7);
        $res = $this->get($this->app(), '/pillars/styles');
        $this->assertSame(200, $res->status);
        $this->assertStringContainsString('No skills are defined for this pillar yet. Style skills arrive with the style tracks.', $res->body);
        $this->assertStringContainsString('aria-label="Mastery 0 percent"', $res->body);
    }

    public function testSkillPagesRenderForEveryKindOfDetail(): void
    {
        $this->session->set('uid', 7);
        $this->library->skills[] = ['id' => 900, 'code' => 'solo-phrasing', 'name' => 'Melodic phrasing', 'kind' => 'improvisation', 'pillar_id' => 1, 'sort_order' => 1];
        $app = $this->app();

        $chord = $this->get($app, '/skills/chord-m7b5');
        $this->assertSame(200, $chord->status);
        $this->assertStringContainsString('Formula', $chord->body);
        $this->assertStringContainsString('essential', $chord->body);
        $this->assertStringContainsString('Scales that fit', $chord->body);

        $mode = $this->get($app, '/skills/scale-dorian');
        $this->assertStringContainsString('Mode 2 of', $mode->body);
        $this->assertStringContainsString('Step pattern', $mode->body);

        $prog = $this->get($app, '/skills/prog-major-ii-v-i');
        $this->assertStringContainsString('class="timeline"', $prog->body);
        $this->assertStringContainsString('beats-8', $prog->body);

        $concept = $this->get($app, '/skills/solo-phrasing');
        $this->assertStringContainsString('Your practice plan schedules this skill when it is due.', $concept->body);
        $this->assertStringContainsString('Mastery ladder', $concept->body);
        $this->assertStringContainsString('No published lesson teaches this skill yet.', $concept->body);
        $this->assertStringContainsString('Self-ratings never lift a skill above level 2.', $concept->body);
    }

    public function testEverySeededSkillPageReturns200ThroughTheRouter(): void
    {
        $this->session->set('uid', 7);
        $app = $this->app();
        foreach ($this->library->skills as $s) {
            $res = $this->get($app, '/skills/' . rawurlencode($s['code']));
            $this->assertSame(200, $res->status, $s['code']);
        }
    }

    public function testNamesFromTheDatabaseAreEscapedInTheRenderedPage(): void
    {
        $this->session->set('uid', 7);
        $this->library->skills[] = ['id' => 901, 'code' => 'solo-x', 'name' => '<script>alert(1)</script>', 'kind' => 'improvisation', 'pillar_id' => 1, 'sort_order' => 1];
        $app = $this->app();
        foreach (['/pillars/harmony', '/skills/solo-x'] as $uri) {
            $res = $this->get($app, $uri);
            $this->assertStringNotContainsString('<script>', $res->body, $uri);
            $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $res->body, $uri);
        }
    }

    public function testSignedInDashboardRendersLinksNextUpAndTheEmptyStates(): void
    {
        $this->session->set('uid', 7);
        $this->dashboard->skillLevelCounts = [['pillar_id' => 1, 'level' => 0, 'n' => 3], ['pillar_id' => 1, 'level' => 4, 'n' => 1]];
        $this->dashboard->reference = ['chord_types' => 33, 'scale_types' => 28, 'progressions' => 15, 'tunings' => 5];
        $res = $this->get($this->app(), '/dashboard');

        $this->assertSame(200, $res->status);
        $this->assertStringContainsString('href="/pillars/harmony"', $res->body);
        $this->assertStringContainsString('href="/pillars/styles"', $res->body);
        $this->assertStringContainsString('Next up in your top pillar', $res->body);
        $this->assertStringContainsString('class="fretmotif" aria-hidden="true"', $res->body);
        $this->assertStringContainsString('No practice logged yet.', $res->body);
        $this->assertStringContainsString('No skills defined for this pillar yet.', $res->body);
        $this->assertStringContainsString('href="/pillars/harmony#chord"', $res->body);
        $this->assertStringContainsString('href="/pillars/scales_modes#scale"', $res->body);
        $this->assertStringContainsString('href="/pillars/harmony#progression"', $res->body);
        $this->assertSame(1, preg_match('/<a href="\/fretboard"><strong class="num">5<\/strong> built-in tunings<\/a>/', $res->body), 'tunings link to the fretboard');
        $this->assertStringContainsString('aria-label="Mastery 25 percent"', $res->body);
        $this->assertStringContainsString('<a href="/dashboard" aria-current="page">Dashboard</a>', $res->body);
        $this->assertStringNotContainsString('style="', $res->body, 'the CSP forbids inline styles');
        $this->assertStringNotContainsString('<script', $res->body);
    }

    public function testNoPageUsesInlineStylesOrScripts(): void
    {
        $this->session->set('uid', 7);
        $app = $this->app();
        foreach (['/dashboard', '/pillars/harmony', '/skills/prog-major-ii-v-i', '/skills/scale-dorian', '/skills/chord-maj7', '/pillars/styles'] as $uri) {
            $body = $this->get($app, $uri)->body;
            $this->assertStringNotContainsString(' style=', $body, $uri);
            $this->assertStringNotContainsString('<script', $body, $uri);
            $this->assertStringNotContainsString(' onclick=', $body, $uri);
        }
    }

    public function testASkillPageListsItsTests(): void
    {
        $this->session->set('uid', 7);
        $this->library->tests[1] = [
            ['code' => 'theory-chord-maj', 'kind' => 'quiz', 'attempts' => 2, 'passes' => 1, 'best' => 90],
            ['code' => 'play-chord-maj', 'kind' => 'performance', 'attempts' => 0, 'passes' => 0, 'best' => null],
        ];
        $res = $this->get($this->app(), '/skills/chord-maj');
        $this->assertSame(200, $res->status);
        $this->assertStringContainsString('<a href="/tests/theory-chord-maj">Theory test</a><span class="badge done">Passed</span>', $res->body);
        $this->assertStringContainsString('<a href="/tests/play-chord-maj">Playing check</a><span class="muted">Not taken yet</span>', $res->body);
    }
}
