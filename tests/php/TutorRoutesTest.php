<?php

declare(strict_types=1);

namespace Tests;

use App\Core\App;
use App\Core\ArraySession;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Core\Services;
use App\Modules\Tutor\TutorModule;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeTutorRepository;
use Tests\Support\FakeUserStore;
use Tests\Support\ScriptedTutorClient;

final class TutorRoutesTest extends TestCase
{
    private ArraySession $session;
    private FakeTutorRepository $repo;
    private ?ScriptedTutorClient $client;
    /** @var array<string,string> */
    private array $env = ['APP_ENV' => 'production'];

    protected function setUp(): void
    {
        $this->session = new ArraySession();
        $this->repo = new FakeTutorRepository();
        $this->client = null;
    }

    /** @param array<string,mixed> $query @param array<string,mixed> $post */
    private function call(string $method, string $uri, array $query = [], array $post = []): Response
    {
        $store = new FakeUserStore();
        $store->addUser(7, 'alex@example.com', 'correct horse battery', 'Alex');
        $config = new Config($this->env);
        $services = new Services($config, new Db($config), $this->session, $store, dirname(__DIR__, 2) . '/templates');
        $clock = static fn (): DateTimeImmutable => new DateTimeImmutable('2026-12-13 08:00:00', new DateTimeZone('UTC'));
        $app = new App($config, $services, [new TutorModule($this->repo, $this->client, $clock)]);
        if ($method === 'POST') {
            $post += [Csrf::FIELD => $services->csrf->token()];
        }
        return $app->handle(new Request($method, $uri, $query, $post));
    }

    public function testNeedsASignedInUser(): void
    {
        $this->assertSame('/login', $this->call('GET', '/tutor')->headers['Location']);
        $this->assertSame(401, $this->call('POST', '/tutor/c/1/step')->status);
    }

    public function testTheEmptyPageWithoutAKey(): void
    {
        $this->env['TUTOR_ENGINE'] = 'claude';
        $this->session->set('uid', 7);
        $res = $this->call('GET', '/tutor');
        $this->assertSame(200, $res->status);
        $b = $res->body;
        $this->assertStringContainsString('<a href="/tutor" aria-current="page">Tutor</a>', $b);
        $this->assertStringContainsString('<h1 id="h-tutor">Ask your tutor</h1>', $b);
        $this->assertStringContainsString('has no ANTHROPIC_API_KEY', $b);
        $this->assertStringContainsString('<form method="post" action="/tutor/new" class="card ask" id="ask">', $b);
        $this->assertStringContainsString('of the $20.00 budget', $b);
        $this->assertStringNotContainsString(' style=', $b, 'the CSP forbids inline styles');
        preg_match_all('#<script\b([^>]*)>#', $b, $m);
        $this->assertSame([
            ' type="module" src="' . asset('/assets/js/modules/lesson-page.js') . '"',
            ' type="module" src="' . asset('/assets/js/modules/tutor-page.js') . '"',
            ' type="application/json" id="lesson-data"',
        ], $m[1]);
    }

    public function testTheBuiltInCoachIsTheDefault(): void
    {
        $this->session->set('uid', 7);
        $b = $this->call('GET', '/tutor')->body;
        $this->assertStringContainsString('<h1 id="h-tutor">Ask your coach</h1>', $b);
        $this->assertStringContainsString('No outside AI, no cost.', $b);
        $this->assertStringNotContainsString('ANTHROPIC_API_KEY', $b);
        $this->assertStringNotContainsString('budget', $b);

        $this->call('POST', '/tutor/new', [], ['message' => 'What notes are in Dm7?']);
        $step = json_decode($this->call('POST', '/tutor/c/1/step')->body, true);
        $this->assertSame(['state' => 'working', 'tools' => ['Spelled Dm7']], $step);
        $this->assertSame(['state' => 'done'], json_decode($this->call('POST', '/tutor/c/1/step')->body, true));
        $b = $this->call('GET', '/tutor/c/1')->body;
        $this->assertStringContainsString('<strong>D F A C</strong>', $b);
        $this->assertStringContainsString('<p class="who">Coach</p>', $b);
        $this->assertStringContainsString('<summary>How the coach checked (1)</summary>', $b);
        $this->assertStringNotContainsString('could not be drawn', $b);
        $this->assertSame([], $this->repo->usage, 'the coach costs nothing and records no usage');
    }

    public function testAConversationFromStartToAnswer(): void
    {
        $this->session->set('uid', 7);
        $this->client = new ScriptedTutorClient([
            ScriptedTutorClient::toolUse('t1', 'scale_notes', ['root' => 'A', 'scale' => 'dorian']),
            ScriptedTutorClient::text("A Dorian: A B C D E F# G.\n\n[[fretboard root=A scale=dorian]]"),
        ]);
        $res = $this->call('POST', '/tutor/new', [], ['message' => 'What is A Dorian?']);
        $this->assertSame(303, $res->status);
        $this->assertSame('/tutor/c/1#latest', $res->headers['Location']);

        $b = $this->call('GET', '/tutor/c/1')->body;
        $this->assertStringContainsString('<p class="who">You</p><p>What is A Dorian?</p>', $b);
        $this->assertStringContainsString('id="tutor-status" data-step="/tutor/c/1/step" data-auto="1"', $b);
        $this->assertStringNotContainsString('action="/tutor/c/1/send"', $b, 'no new message while a reply is pending');

        $step = $this->call('POST', '/tutor/c/1/step');
        $this->assertSame(['state' => 'working', 'tools' => ['Spelled A dorian']], json_decode($step->body, true));
        $step = $this->call('POST', '/tutor/c/1/step');
        $this->assertSame(['state' => 'done'], json_decode($step->body, true));

        $b = $this->call('GET', '/tutor/c/1')->body;
        $this->assertStringContainsString('<p>A Dorian: A B C D E F# G.</p>', $b);
        $this->assertStringContainsString('<summary>How the tutor checked (1)</summary>', $b);
        $this->assertStringContainsString('<li>Spelled A dorian</li>', $b);
        $this->assertStringContainsString('<figure class="lw lw-fretboard" id="w0" data-w="0">', $b);
        $this->assertStringContainsString('action="/tutor/c/1/send"', $b);
        $this->assertStringNotContainsString(' style=', $b);
        preg_match('#<script type="application/json" id="lesson-data">(.*?)</script>#s', $b, $json);
        $data = json_decode($json[1], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('fretboard', $data['widgets'][0]['type']);

        $this->assertSame('/tutor/c/1#latest', $this->call('POST', '/tutor/c/1/send', [], ['message' => 'Thanks'])->headers['Location']);
        $this->assertCount(5, $this->repo->messages(1));
    }

    public function testTheNoScriptContinueRunsTheWholeReply(): void
    {
        $this->session->set('uid', 7);
        $this->client = new ScriptedTutorClient([
            ScriptedTutorClient::toolUse('t1', 'chord_notes', ['root' => 'G', 'chord' => '7']),
            ScriptedTutorClient::text('G7 is G B D F.'),
        ]);
        $this->call('POST', '/tutor/new', [], ['message' => 'G7?']);
        $this->assertSame('/tutor/c/1#latest', $this->call('POST', '/tutor/c/1/run')->headers['Location']);
        $this->assertStringContainsString('<p>G7 is G B D F.</p>', $this->call('GET', '/tutor/c/1')->body);
    }

    public function testStartingFromALesson(): void
    {
        $this->session->set('uid', 7);
        $this->repo->lessons = [['slug' => 'three-note-melodies', 'title' => 'Three notes, real melodies', 'summary' => 'S', 'level' => 1, 'pillar' => 'soloing', 'track' => 'T', 'status' => null, 'completed_at' => null, 'teaches' => '']];
        $b = $this->call('GET', '/tutor', ['lesson' => 'three-note-melodies'])->body;
        $this->assertStringContainsString('<input type="hidden" name="context" value="lesson">', $b);
        $this->assertStringContainsString('About the lesson “Three notes, real melodies”', $b);
        $this->call('POST', '/tutor/new', [], ['message' => 'Help', 'context' => 'lesson', 'ref' => 'three-note-melodies']);
        $this->assertSame(['lesson', 1], [$this->repo->conversations[1]['context_type'], $this->repo->conversations[1]['context_id']]);
    }

    public function testThePanelOnALessonPage(): void
    {
        $this->assertSame(401, $this->call('GET', '/tutor/panel')->status);
        $this->assertSame(401, $this->call('POST', '/tutor/panel/ask')->status);
        $this->session->set('uid', 7);
        $this->repo->lessons = [['slug' => 'three-note-melodies', 'title' => 'Three notes, real melodies', 'summary' => 'S', 'level' => 1, 'pillar' => 'soloing', 'track' => 'T', 'status' => null, 'completed_at' => null, 'teaches' => '']];
        $q = ['context' => 'lesson', 'ref' => 'three-note-melodies'];

        $p = json_decode($this->call('GET', '/tutor/panel', $q)->body, true);
        $this->assertSame(['conversation' => null, 'href' => null, 'pending' => false, 'html' => '', 'widgets' => []], $p);

        $res = $this->call('POST', '/tutor/panel/ask', [], ['message' => '', 'context' => 'lesson', 'ref' => 'three-note-melodies']);
        $this->assertSame(422, $res->status);
        $this->assertSame(['error' => 'Write a question or a request for the tutor first.'], json_decode($res->body, true));

        $r = json_decode($this->call('POST', '/tutor/panel/ask', [], ['message' => 'Show me A dorian', 'context' => 'lesson', 'ref' => 'three-note-melodies'])->body, true);
        $this->assertSame(['conversation' => 1, 'step' => '/tutor/c/1/step'], $r);
        $this->assertSame(['lesson', 1], [$this->repo->conversations[1]['context_type'], $this->repo->conversations[1]['context_id']]);
        $p = json_decode($this->call('GET', '/tutor/panel', $q)->body, true);
        $this->assertTrue($p['pending']);
        $this->call('POST', '/tutor/c/1/step');
        $this->call('POST', '/tutor/c/1/step');

        // The newest conversation about the lesson comes back, its diagrams numbered clear of the page's own.
        $p = json_decode($this->call('GET', '/tutor/panel', $q)->body, true);
        $this->assertSame(1, $p['conversation']);
        $this->assertSame('/tutor/c/1#latest', $p['href']);
        $this->assertFalse($p['pending']);
        $this->assertStringContainsString('<p class="who">You</p><p>Show me A dorian</p>', $p['html']);
        $this->assertStringContainsString('<p class="who">Coach</p>', $p['html']);
        $this->assertStringContainsString('data-w="1000"', $p['html']);
        $this->assertSame('fretboard', $p['widgets']['1000']['type']);

        // Continuing it, and a conversation that is not the user's.
        $this->assertSame(['conversation' => 1, 'step' => '/tutor/c/1/step'], json_decode($this->call('POST', '/tutor/panel/ask', [], ['message' => 'Thanks', 'conversation' => '1'])->body, true));
        $this->assertSame(422, $this->call('POST', '/tutor/panel/ask', [], ['message' => 'Hi', 'conversation' => '99'])->status);
        $this->assertNull(json_decode($this->call('GET', '/tutor/panel', ['c' => '99'] + $q)->body, true)['conversation']);
    }

    public function testOthersConversationsAreNotFound(): void
    {
        $this->session->set('uid', 7);
        $this->repo->createConversation(99, 'Not yours', 'general', null);
        $this->assertSame(404, $this->call('GET', '/tutor/c/1')->status);
        $this->assertSame(404, $this->call('GET', '/tutor/c/abc')->status);
        $this->assertSame('error', json_decode($this->call('POST', '/tutor/c/1/step')->body, true)['state']);
        $this->call('POST', '/tutor/c/1/delete');
        $this->assertArrayHasKey(1, $this->repo->conversations);
    }

    public function testDeletingAConversation(): void
    {
        $this->session->set('uid', 7);
        $this->call('POST', '/tutor/new', [], ['message' => 'Hi']);
        $this->assertSame('/tutor', $this->call('POST', '/tutor/c/1/delete')->headers['Location']);
        $this->assertSame([], $this->repo->conversations);
    }

    public function testDraftPages(): void
    {
        $this->session->set('uid', 7);
        $this->assertStringContainsString('No drafts yet', $this->call('GET', '/tutor/drafts')->body);
        $file = (string) file_get_contents(dirname(__DIR__, 2) . '/content/soloing/01-three-note-melodies.md');
        $file = str_replace('slug: three-note-melodies', 'slug: tutor-three-notes', $file);
        $tools = new \App\Modules\Tutor\Toolbox(\Tests\Support\SeedTutor::theory(), $this->repo);
        $tools->run('save_draft_lesson', ['lesson_file' => $file], ['id' => 7], null, new DateTimeImmutable());

        $b = $this->call('GET', '/tutor/drafts')->body;
        $this->assertStringContainsString('<a href="/tutor/drafts/1">Three notes, real melodies</a>', $b);
        $b = $this->call('GET', '/tutor/drafts/1')->body;
        $this->assertStringContainsString('This lesson has not been reviewed.', $b);
        $this->assertStringContainsString('<code>content/soloing/tutor-three-notes.md</code>', $b);
        $this->assertStringContainsString('<h2>Self-assessment</h2>', $b);
        $this->assertStringContainsString('class="lw lw-', $b);
        $this->assertStringNotContainsString(' style=', $b);
        $this->assertSame(404, $this->call('GET', '/tutor/drafts/2')->status);
        $this->call('POST', '/tutor/drafts/1/delete');
        $this->assertSame([], $this->repo->drafts);
    }
}
