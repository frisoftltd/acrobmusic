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
use App\Modules\Lessons\LessonsModule;
use App\Modules\Lessons\LessonsService;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeLessonsRepository;
use Tests\Support\FakeUserStore;

/** The lesson pages and the progress rules, against the real content/ lessons. */
final class LessonsRoutesTest extends TestCase
{
    private ArraySession $session;
    private FakeLessonsRepository $repo;

    protected function setUp(): void
    {
        $this->session = new ArraySession();
        $this->repo = FakeLessonsRepository::fromContent();
    }

    private function app(): App
    {
        $store = new FakeUserStore();
        $store->addUser(7, 'alex@example.com', 'correct horse battery', 'Alex');
        $config = new Config(['APP_ENV' => 'production']);
        $services = new Services($config, new Db($config), $this->session, $store, dirname(__DIR__, 2) . '/templates');
        return new App($config, $services, [new LessonsModule($this->repo)]);
    }

    private function get(string $uri): Response
    {
        return $this->app()->handle(new Request('GET', $uri));
    }

    /** @param array<string,mixed> $post */
    private function post(string $uri, array $post): Response
    {
        $this->session->set('csrf_token', 'tok');
        return $this->app()->handle(new Request('POST', $uri, [], $post + ['_csrf' => 'tok']));
    }

    private function signIn(): void
    {
        $this->session->set('uid', 7);
    }

    public function testEveryPageNeedsASignedInUser(): void
    {
        $this->assertSame('/login', $this->get('/lessons')->headers['Location']);
        $this->assertSame('/login', $this->get('/lessons/three-note-melodies')->headers['Location']);
        $this->assertSame('/login', $this->post('/lessons/three-note-melodies/sections', ['section' => 'concept'])->headers['Location']);
        $this->assertSame('/login', $this->post('/lessons/three-note-melodies/complete', ['rating' => '3'])->headers['Location']);
        $this->assertSame([], $this->repo->progress);
    }

    private static function lessonCount(): int
    {
        return count(array_filter(glob(dirname(__DIR__, 2) . '/content/*/*.md') ?: [], static fn (string $f): bool => basename($f) !== 'README.md' && !str_starts_with(basename($f), '_')));
    }

    public function testTheListShowsTracksInOrder(): void
    {
        $this->signIn();
        $res = $this->get('/lessons');
        $this->assertSame(200, $res->status);
        $b = $res->body;
        $this->assertStringContainsString('<a href="/lessons" aria-current="page">Lessons</a>', $b);
        $this->assertStringContainsString('0 of ' . self::lessonCount() . ' lessons completed', $b);
        $first = strpos($b, 'Three notes, real melodies');
        $this->assertNotFalse($first);
        $this->assertLessThan(strpos($b, 'Call and response over a 12-bar blues'), $first);
        $this->assertLessThan(strpos($b, 'Soloing over chord changes'), strpos($b, 'Melodic soloing: foundations'));
        $this->assertStringContainsString('href="/lessons/guide-tones-ii-v-i"', $b);
    }

    public function testALessonPageRendersAllEightSectionsAndItsWidgets(): void
    {
        $this->signIn();
        $res = $this->get('/lessons/three-note-melodies');
        $this->assertSame(200, $res->status);
        $b = $res->body;
        foreach (['s-concept', 's-theory', 's-diagram', 's-exercise', 's-application', 's-backing-track', 's-challenge', 's-self-assessment'] as $id) {
            $this->assertStringContainsString('id="' . $id . '"', $b);
        }
        $this->assertSame(7, substr_count($b, '<figure class="lw '));
        $this->assertStringContainsString('<svg class="tab-svg"', $b);
        $this->assertStringContainsString('<script type="module" src="/assets/js/modules/lesson-page.js?v=', $b);
        // The coach panel: hidden until its script shows it, with the page as its context.
        $this->assertStringContainsString('<aside id="coach-panel" class="coach-panel" aria-labelledby="coach-h" data-context="lesson"', $b);
        $this->assertStringContainsString('coach-panel.js?v=', $b);
        $this->assertStringContainsString('coach-panel.css?v=', $b);
        $this->assertStringContainsString('class="coach-link"', str_replace('class="small coach-link"', 'class="coach-link"', $b));
        $this->assertMatchesRegularExpression('#<script type="application/json" id="lesson-data">\{"widgets":\[\{"type":"fretboard"#', $b);
        $this->assertStringContainsString('Melodic phrasing', $b);
        $this->assertStringContainsString('name="checks[]" value="5"', $b);
        $this->assertStringNotContainsString('<script>', $b);
        $this->assertSame(404, $this->get('/lessons/no-such-lesson')->status);
    }

    public function testCompletingALessonIntroducesItsSkills(): void
    {
        $this->signIn();
        $slug = 'three-note-melodies';
        $id = $this->repo->lessons[$slug]['id'];

        // Before the sections are done, ticking everything is not enough.
        $all = ['checks' => ['0', '1', '2', '3', '4', '5'], 'rating' => '4'];
        $this->post("/lessons/{$slug}/complete", $all);
        $this->assertSame('in_progress', $this->repo->progress["7/{$id}"]['status']);
        $this->assertStringContainsString('Mark every section above as done first', $this->get("/lessons/{$slug}")->body);

        foreach (['concept', 'theory', 'diagram', 'exercise', 'application', 'backing_track', 'challenge'] as $kind) {
            $res = $this->post("/lessons/{$slug}/sections", ['section' => $kind]);
            $this->assertSame(303, $res->status);
        }
        $this->assertSame('/lessons/three-note-melodies#s-challenge', $res->headers['Location']);
        $this->assertSame(LessonsService::BEFORE_SELF_ASSESSMENT, $this->repo->progress["7/{$id}"]['sections_done']);

        // Honest "not yet": skills do not move.
        $this->post("/lessons/{$slug}/complete", ['checks' => ['0', '1'], 'rating' => '2']);
        $this->assertSame('in_progress', $this->repo->progress["7/{$id}"]['status']);
        $this->assertSame([], $this->repo->levels);
        $page = $this->get("/lessons/{$slug}")->body;
        $this->assertStringContainsString('You ticked 2 of 6 statements, so the lesson stays in progress', $page);
        $this->assertStringContainsString('value="1" checked', $page);

        // Everything ticked: completed, taught skills at Introduced, practised skills untouched.
        $res = $this->post("/lessons/{$slug}/complete", $all);
        $this->assertSame('/lessons/three-note-melodies#s-self-assessment', $res->headers['Location']);
        $this->assertSame('completed', $this->repo->progress["7/{$id}"]['status']);
        $this->assertSame(['7/impro-level-1' => 1, '7/solo-phrasing' => 1], $this->repo->levels);
        $page = $this->get("/lessons/{$slug}")->body;
        $this->assertStringContainsString('Lesson completed. Now at Introduced: Level 1: improvise with three notes, Melodic phrasing.', $page);
        $this->assertStringContainsString('<span class="badge done">Completed</span>', $page);
        $this->assertStringContainsString('1 of ' . self::lessonCount() . ' lessons completed', $this->get('/lessons')->body);
    }

    public function testALessonNeverLowersASkill(): void
    {
        $this->signIn();
        $slug = 'guide-tones-ii-v-i';
        $id = $this->repo->lessons[$slug]['id'];
        $this->repo->levels['7/solo-connecting-changes'] = 3;
        $this->repo->progress["7/{$id}"] = ['status' => 'in_progress', 'sections_done' => 127];
        $this->post("/lessons/{$slug}/complete", ['checks' => ['0', '1', '2', '3', '4', '5'], 'rating' => '5']);
        $this->assertSame(3, $this->repo->levels['7/solo-connecting-changes']);
        $this->assertSame(1, $this->repo->levels['7/impro-level-4']);
        $this->assertArrayNotHasKey('7/solo-chord-tones', $this->repo->levels, 'practised skills are not changed');
    }

    public function testBadInputIsRefused(): void
    {
        $this->signIn();
        $this->assertSame(404, $this->post('/lessons/three-note-melodies/sections', ['section' => 'self_assessment'])->status);
        $this->assertSame(404, $this->post('/lessons/three-note-melodies/sections', ['section' => 'nope'])->status);
        $this->assertSame(404, $this->post('/lessons/nope/complete', ['rating' => '3'])->status);
        $this->post('/lessons/three-note-melodies/complete', ['checks' => ['0', '99', 'x'], 'rating' => '9']);
        $this->assertSame([], $this->repo->progress);
        $this->assertStringContainsString('Choose how confident you feel', $this->get('/lessons/three-note-melodies')->body);
        // Without the CSRF token nothing happens.
        $this->session->set('csrf_token', 'tok');
        $res = $this->app()->handle(new Request('POST', '/lessons/three-note-melodies/sections', [], ['section' => 'concept']));
        $this->assertSame(400, $res->status);
    }

    public function testMarkingASectionNotDone(): void
    {
        $this->signIn();
        $id = $this->repo->lessons['three-note-melodies']['id'];
        $this->post('/lessons/three-note-melodies/sections', ['section' => 'theory']);
        $this->post('/lessons/three-note-melodies/sections', ['section' => 'concept']);
        $this->post('/lessons/three-note-melodies/sections', ['section' => 'theory', 'done' => '0']);
        $this->assertSame(1, $this->repo->progress["7/{$id}"]['sections_done']);
        $this->assertStringContainsString('1 of 8 sections done', $this->get('/lessons/three-note-melodies')->body);
    }
}
