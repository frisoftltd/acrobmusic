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
use App\Modules\Fretboard\FretboardModule;
use App\Modules\Library\LibraryModule;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeDashboardRepository;
use Tests\Support\FakeFretboardRepository;
use Tests\Support\FakeLibraryRepository;
use Tests\Support\FakeUserStore;

final class FretboardRoutesTest extends TestCase
{
    private ArraySession $session;
    private FakeFretboardRepository $fretboard;

    protected function setUp(): void
    {
        $this->session = new ArraySession();
        $this->fretboard = FakeFretboardRepository::fromSeed();
    }

    private function app(): App
    {
        $store = new FakeUserStore();
        $store->addUser(7, 'alex@example.com', 'correct horse battery', 'Alex');
        $config = new Config(['APP_ENV' => 'production']);
        $services = new Services($config, new Db($config), $this->session, $store, dirname(__DIR__, 2) . '/templates');
        $library = FakeLibraryRepository::fromSeed();
        $library->skills[] = ['id' => 9001, 'code' => 'fb-note-names', 'name' => 'Note names across the neck', 'kind' => 'fretboard', 'pillar_id' => 1, 'sort_order' => 10];
        $library->skills[] = ['id' => 9002, 'code' => 'fb-octaves', 'name' => 'Octave relationships', 'kind' => 'fretboard', 'pillar_id' => 1, 'sort_order' => 20];
        $library->skills[] = ['id' => 9003, 'code' => 'fb-caged', 'name' => 'CAGED system', 'kind' => 'fretboard', 'pillar_id' => 1, 'sort_order' => 40];
        return new App($config, $services, [
            new DashboardModule(new FakeDashboardRepository(), $library),
            new FretboardModule($this->fretboard),
            new LibraryModule($library),
        ]);
    }

    /** @param array<string,mixed> $query */
    private function get(string $uri, array $query = []): Response
    {
        return $this->app()->handle(new Request('GET', $uri, $query));
    }

    public function testNeedsASignedInUser(): void
    {
        $res = $this->get('/fretboard');
        $this->assertSame(303, $res->status);
        $this->assertSame('/login', $res->headers['Location']);
    }

    public function testThePageRenders(): void
    {
        $this->session->set('uid', 7);
        $res = $this->get('/fretboard', ['root' => 'F#', 'shape' => 'chord:m7b5']);
        $this->assertSame(200, $res->status);
        $b = $res->body;
        $this->assertStringContainsString('<a href="/fretboard" aria-current="page">Fretboard</a>', $b, 'nav entry, marked current');
        $this->assertMatchesRegularExpression('#<script type="module" src="/assets/js/modules/fretboard-page\.js\?v=[0-9a-f]{10}"></script>#', $b);
        $this->assertMatchesRegularExpression('#<link rel="stylesheet" href="/assets/css/app\.css\?v=[0-9a-f]{10}">#', $b);
        $this->assertStringContainsString('<option value="F#" selected>F♯</option>', $b);
        $this->assertStringContainsString('<option value="chord:m7b5" selected>Half-diminished 7 (m7♭5)</option>', $b);
        $this->assertStringContainsString('F♯m7♭5 · Half-diminished 7', $b);
        $this->assertStringContainsString('<li class="chip role-seventh">E · ♭7 seventh</li>', $b);
        $this->assertStringNotContainsString(' style=', $b, 'the CSP forbids inline styles');
        $this->assertSame("default-src 'self'; frame-ancestors 'none'; form-action 'self'", $res->headers['Content-Security-Policy']);

        // The only inline script element is the JSON data block, which browsers never execute.
        preg_match_all('#<script\b([^>]*)>#', $b, $m);
        $this->assertSame([' type="module" src="' . asset('/assets/js/modules/fretboard-page.js') . '"', ' type="application/json" id="fretboard-data"'], $m[1]);
        preg_match('#<script type="application/json" id="fretboard-data">(.*?)</script>#s', $b, $json);
        $data = json_decode($json[1], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('chord:m7b5', $data['initial']['shape']);
    }

    public function testTheNoScriptFormWorksWithAnEmptyShape(): void
    {
        $this->session->set('uid', 7);
        $b = $this->get('/fretboard', ['root' => 'C', 'shape' => ''])->body;
        $this->assertStringContainsString('<option value="" selected>None: show every note</option>', $b);
        $this->assertStringContainsString('<h2 id="fb-shape-title">All notes</h2>', $b);
    }

    public function testChordScaleAndModeSkillPagesLinkToTheFretboard(): void
    {
        $this->session->set('uid', 7);
        $cases = [
            'chord-m7b5' => '/fretboard?shape=chord%3Am7b5',
            'chord-7#5' => '/fretboard?shape=chord%3A7%235',
            'scale-dorian' => '/fretboard?shape=scale%3Adorian',
            'scale-minor_pentatonic' => '/fretboard?shape=scale%3Aminor_pentatonic',
        ];
        foreach ($cases as $code => $href) {
            $b = $this->get('/skills/' . rawurlencode($code))->body;
            $this->assertStringContainsString('<a class="button" href="' . $href . '">See it on the fretboard</a>', $b, $code);
        }
        $prog = $this->get('/skills/prog-major-ii-v-i')->body;
        $this->assertStringNotContainsString('See it on the fretboard', $prog);
        $this->assertStringContainsString('<a class="button" href="/progressions?p=major-ii-v-i">Play it in any key</a>', $prog);
    }

    public function testTheNoteNamesSkillLinksToTheDrill(): void
    {
        $this->session->set('uid', 7);
        $this->assertStringContainsString('<a class="button" href="/fretboard?drill=1">Practise with the Find the note drill</a>', $this->get('/skills/fb-note-names')->body);
        $this->assertStringNotContainsString('drill=1', $this->get('/skills/fb-octaves')->body);
        $this->assertStringContainsString('<a class="button" href="/fretboard?root=C&amp;shape=scale%3Amajor&amp;position=caged-C">Explore the five CAGED shapes on the fretboard</a>', $this->get('/skills/fb-caged')->body);
    }

    /** @param array<string,mixed> $post */
    private function post(string $uri, array $post): Response
    {
        return $this->app()->handle(new Request('POST', $uri, [], $post));
    }

    public function testSettingsAreSavedWithAValidCsrfToken(): void
    {
        $this->session->set('uid', 7);
        $this->session->set('csrf_token', 'tok');
        $res = $this->post('/fretboard/settings', ['_csrf' => 'tok', 'tuning' => 'open-g', 'frets' => '12', 'labels' => 'notes', 'lefty' => '0']);
        $this->assertSame(200, $res->status);
        $this->assertSame('{"ok":true}', $res->body);
        $this->assertSame([[7, 'open-g', 12, 'note', false]], $this->fretboard->saved);

        $res = $this->post('/fretboard/settings', ['_csrf' => 'tok', 'tuning' => 'open-g', 'frets' => '99', 'labels' => 'notes', 'lefty' => '0']);
        $this->assertSame(422, $res->status);
        $this->assertCount(1, $this->fretboard->saved);
    }

    public function testSettingsNeedCsrfAndASignedInUser(): void
    {
        $this->session->set('csrf_token', 'tok');
        $ok = ['tuning' => 'open-g', 'frets' => '12', 'labels' => 'notes', 'lefty' => '0'];
        $this->assertSame(401, $this->post('/fretboard/settings', $ok + ['_csrf' => 'tok'])->status);
        $this->session->set('uid', 7);
        $this->assertSame(400, $this->post('/fretboard/settings', $ok + ['_csrf' => 'wrong'])->status);
        $this->assertSame([], $this->fretboard->saved);
    }

    public function testThePageCarriesTheCsrfTokenOutsideTheGetForm(): void
    {
        $this->session->set('uid', 7);
        $b = $this->get('/fretboard')->body;
        $this->assertMatchesRegularExpression('#<div id="fb-csrf" hidden><input type="hidden" name="_csrf" value="[0-9a-f]{64}"></div>#', $b);
        preg_match('#<form id="fb-form".*?</form>#s', $b, $form);
        $this->assertStringNotContainsString('_csrf', $form[0], 'the token must never end up in a GET URL');
    }
}

