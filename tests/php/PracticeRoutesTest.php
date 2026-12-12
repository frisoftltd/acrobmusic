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
use App\Modules\Practice\PracticeModule;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakePracticeRepository;
use Tests\Support\FakeUserStore;

/** The practice pages: plan, today's sessions, logging and the ear quiz. */
final class PracticeRoutesTest extends TestCase
{
    private ArraySession $session;
    private FakePracticeRepository $repo;
    private string $now = '2026-12-14 06:00:00'; // a Monday, 08:00 in Kigali

    protected function setUp(): void
    {
        $this->session = new ArraySession();
        $this->repo = new FakePracticeRepository();
    }

    private function app(): App
    {
        $store = new FakeUserStore();
        $store->addUser(7, 'alex@example.com', 'correct horse battery', 'Alex');
        $config = new Config(['APP_ENV' => 'production']);
        $services = new Services($config, new Db($config), $this->session, $store, dirname(__DIR__, 2) . '/templates');
        $clock = fn (): DateTimeImmutable => new DateTimeImmutable($this->now, new DateTimeZone('UTC'));
        return new App($config, $services, [new PracticeModule($this->repo, $clock)]);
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
        $this->assertSame('/login', $this->get('/practice')->headers['Location']);
        $this->assertSame('/login', $this->get('/practice/session/1')->headers['Location']);
        $this->assertSame('/login', $this->post('/practice/plan', ['days' => ['0', '2', '4']])->headers['Location']);
        $this->assertSame(401, $this->post('/practice/ear', [])->status);
        $this->assertSame([], $this->repo->plans);
    }

    public function testNoPlanAsksForDaysAndPlansNothing(): void
    {
        $this->signIn();
        $res = $this->get('/practice');
        $this->assertSame(200, $res->status);
        $this->assertStringContainsString('Choose your practice days to start', $res->body);
        $this->assertStringContainsString('/assets/css/practice.css', $res->body);
        $this->assertSame([], $this->repo->sessions);
    }

    public function testPlanNeedsThreeToFiveDays(): void
    {
        $this->signIn();
        $this->post('/practice/plan', ['days' => ['0', '2']]);
        $this->assertSame([], $this->repo->plans);
        $this->assertStringContainsString('Choose between 3 and 5 practice days.', $this->get('/practice')->body);
        $this->post('/practice/plan', ['days' => ['0', '1', '2', '3', '4', '5']]);
        $this->assertSame([], $this->repo->plans);
        $this->post('/practice/plan', ['days' => ['0', '2', '4', 'x', '9']]);
        $this->assertSame(0b0010101, $this->repo->plans[7]['days_mask']);
    }

    public function testAPracticeDayGetsThreeSessionsOfFourBlocks(): void
    {
        $this->signIn();
        $this->post('/practice/plan', ['days' => ['0', '2', '4']]);
        $res = $this->get('/practice');
        $this->assertCount(3, $this->repo->sessions);
        $this->assertCount(12, $this->repo->items);
        $this->assertStringContainsString('Start session 1', $res->body);
        $this->assertSame('C', $this->repo->sessions[1]['key_root']);
        // Opening the page again plans nothing new.
        $this->get('/practice');
        $this->assertCount(3, $this->repo->sessions);

        $page = $this->get('/practice/session/1')->body;
        $this->assertStringContainsString('Session 1: Melodic soloing and improvisation', $page);
        $this->assertStringContainsString('Warm-up and technique', $page);
        $this->assertStringContainsString('Why this:', $page);
        $this->assertStringContainsString('id="practice-data"', $page);
        $this->assertStringContainsString('practice-page.js', $page);
        $this->assertStringNotContainsString('{key}', $page);
    }

    public function testRestDayOffersPractiseAnyway(): void
    {
        $this->signIn();
        $this->post('/practice/plan', ['days' => ['0', '2', '4']]);
        $this->now = '2026-12-15 06:00:00'; // Tuesday
        $this->assertStringContainsString('Practise anyway', $this->get('/practice')->body);
        $this->assertSame([], $this->repo->sessions);
        $res = $this->post('/practice/today', []);
        $this->assertSame('/practice/session/1', $res->headers['Location']);
        $this->assertCount(3, $this->repo->sessions);
    }

    public function testLoggingUpdatesTheSessionAndSkillProgress(): void
    {
        $this->signIn();
        $this->post('/practice/plan', ['days' => ['0', '2', '4']]);
        $this->get('/practice');
        $items = $this->repo->items(1);
        $this->assertSame(['ok' => true], json_decode($this->post('/practice/session/1/start', [])->body, true));
        $this->assertSame('active', $this->repo->sessions[1]['status']);

        $res = $this->post('/practice/session/1/finish', ['item' => []]);
        $this->assertNotSame('done', $this->repo->sessions[1]['status']);
        $this->assertStringContainsString('Tick at least one block', $this->get('/practice/session/1')->body);

        $post = ['item' => [
            $items[0]['id'] => ['done' => '1', 'minutes' => '6', 'result' => '84', 'rating' => '4'],
            $items[1]['id'] => ['done' => '1', 'minutes' => ''],
            $items[3]['id'] => ['done' => '0', 'minutes' => '2', 'result' => '50'],
        ], 'reflection' => 'Good.'];
        $res = $this->post('/practice/session/1/finish', $post);
        $this->assertSame('/practice/session/1#log', $res->headers['Location']);
        $this->assertSame('done', $this->repo->sessions[1]['status']);
        $this->assertSame(6 + 12 + 0 + 2, $this->repo->sessions[1]['actual_minutes']);
        $this->assertSame(84.0, $this->repo->items[$items[0]['id']]['result_value']);
        $this->assertNull($this->repo->items[$items[3]['id']]['result_value'], 'no result for a block not done');
        $page = $this->get('/practice/session/1')->body;
        $this->assertStringContainsString('Logged 20 minutes.', $page);
        $this->assertStringContainsString('1 of 3 practice items on 1 of 2 days', $page);
        $this->assertStringContainsString('Logged</span>', $page);

        // A logged session cannot be logged twice.
        $this->post('/practice/session/1/finish', $post);
        $this->assertStringContainsString('already logged', $this->get('/practice/session/1')->body);
        // It shows in the history and the week.
        $this->assertStringContainsString('Done, 20 min', $this->get('/practice')->body);
    }

    public function testAnotherUsersSessionIsNotFound(): void
    {
        $this->signIn();
        $this->post('/practice/plan', ['days' => ['0', '2', '4']]);
        $this->get('/practice');
        $this->repo->sessions[2]['user_id'] = 99;
        $this->assertSame(404, $this->get('/practice/session/2')->status);
        $this->assertSame(404, $this->post('/practice/session/2/finish', ['item' => []])->status);
        $this->assertSame(404, $this->get('/practice/session/abc')->status);
    }

    public function testAlreadyKnownLiftsToPractisingOnly(): void
    {
        $this->signIn();
        $this->post('/practice/plan', ['days' => ['0', '2', '4']]);
        $this->get('/practice');
        $item = $this->repo->items(1)[0];
        $this->post('/practice/session/1/known', ['known_item' => (string) $item['id']]);
        $this->assertSame(2, $this->repo->levels[$item['skill_id']]);
        $this->assertStringContainsString('is now at Practising', $this->get('/practice/session/1')->body);
        $this->assertSame(404, $this->post('/practice/session/1/known', ['known_item' => '99999'])->status);
    }

    public function testEarAnswersAreCheckedAndSaved(): void
    {
        $this->signIn();
        $res = $this->post('/practice/ear', ['type' => 'interval', 'asked' => 'P5', 'answer' => 'P4', 'root' => '50', 'ms' => '1200']);
        $this->assertSame(['ok' => true, 'correct' => false, 'answer' => 'P5'], json_decode($res->body, true));
        $this->assertSame(422, $this->post('/practice/ear', ['type' => 'interval', 'asked' => 'X', 'answer' => 'P4', 'root' => '50'])->status);
        $this->assertCount(1, $this->repo->ear);
    }
}
