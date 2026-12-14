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
use App\Modules\Assessments\AssessmentsModule;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeAssessmentsRepository;
use Tests\Support\FakeUserStore;

/** The tests pages: overview, a test, taking it, marking it and what it does to the skill's level. */
final class AssessmentsRoutesTest extends TestCase
{
    private ArraySession $session;
    private FakeAssessmentsRepository $repo;
    private string $now = '2026-12-14 06:00:00';

    protected function setUp(): void
    {
        $this->session = new ArraySession();
        $this->repo = FakeAssessmentsRepository::fromSeed();
    }

    private function app(): App
    {
        $store = new FakeUserStore();
        $store->addUser(7, 'alex@example.com', 'correct horse battery', 'Alex');
        $config = new Config(['APP_ENV' => 'production']);
        $services = new Services($config, new Db($config), $this->session, $store, dirname(__DIR__, 2) . '/templates');
        $clock = fn (): DateTimeImmutable => new DateTimeImmutable($this->now, new DateTimeZone('UTC'));
        return new App($config, $services, [new AssessmentsModule($this->repo, $clock)]);
    }

    private function get(string $uri): Response
    {
        return $this->app()->handle(new Request('GET', $uri));
    }

    /** @param array<string,mixed> $post */
    private function post(string $uri, array $post = []): Response
    {
        $this->session->set('csrf_token', 'tok');
        return $this->app()->handle(new Request('POST', $uri, [], $post + ['_csrf' => 'tok']));
    }

    /** Starts a test and returns the attempt id. */
    private function start(string $code): int
    {
        $res = $this->post('/tests/' . rawurlencode($code) . '/start');
        $this->assertSame(303, $res->status);
        $this->assertMatchesRegularExpression('#^/tests/attempt/(\d+)$#', $res->headers['Location']);
        return (int) substr($res->headers['Location'], strlen('/tests/attempt/'));
    }

    /** Answers every question of an attempt, right or wrong. @return array<int,string> */
    private function answers(int $id, int $right): array
    {
        $out = [];
        foreach ($this->repo->attempts[$id]['details']['questions'] as $i => $q) {
            if ($i < $right) {
                $out[$i] = $q['answer'];
            } else {
                foreach ($q['options'] as $o) {
                    if ($o['key'] !== $q['answer']) {
                        $out[$i] = $o['key'];
                        break;
                    }
                }
            }
        }
        return $out;
    }

    public function testPagesNeedASignIn(): void
    {
        foreach (['/tests', '/tests/theory-chord-maj7', '/tests/attempt/1'] as $uri) {
            $res = $this->get($uri);
            $this->assertSame(303, $res->status, $uri);
            $this->assertSame('/login', $res->headers['Location']);
        }
    }

    public function testTheOverviewListsEveryPillarAndItsTests(): void
    {
        $this->session->set('uid', 7);
        $res = $this->get('/tests');
        $this->assertSame(200, $res->status);
        foreach (['Melodic soloing and improvisation', 'Advanced chords and harmony', 'Scales, modes and arpeggios', 'Fretboard mastery', 'Ear training and expression', 'Musical styles'] as $p) {
            $this->assertStringContainsString($p, $res->body);
        }
        $this->assertStringContainsString('href="/tests/theory-chord-7%235"', $res->body, 'codes with # are encoded');
        $this->assertStringContainsString('href="/tests/listen-ear-intervals"', $res->body);
        $this->assertStringContainsString('href="/tests/play-tech-bends"', $res->body);
        $this->assertStringContainsString('/assets/css/tests.css', $res->body);
    }

    public function testATestPageDescribesTheTest(): void
    {
        $this->session->set('uid', 7);
        $res = $this->get('/tests/' . rawurlencode('theory-chord-7#5'));
        $this->assertSame(200, $res->status);
        $this->assertStringContainsString('Augmented 7 chords', $res->body);
        $this->assertStringContainsString('Pass mark 80%', $res->body);
        $this->assertStringContainsString('Pass any test of this skill to make it Proficient.', $res->body);
        $this->assertStringContainsString('action="/tests/theory-chord-7%235/start"', $res->body);

        $play = $this->get('/tests/play-tech-bends');
        $this->assertStringContainsString('Bends in tune in a row: <strong>10</strong> or more', $play->body);
        $this->assertStringContainsString('counts as the applied pass', $play->body);

        $this->assertSame(404, $this->get('/tests/nope')->status);
    }

    public function testTakingATheoryTestHidesTheAnswersThenMarksIt(): void
    {
        $this->session->set('uid', 7);
        $id = $this->start('theory-chord-maj7');
        $this->assertSame($id, $this->start('theory-chord-maj7'), 'an unfinished attempt is resumed, not replaced');

        $page = $this->get('/tests/attempt/' . $id);
        $this->assertSame(200, $page->status);
        $this->assertSame(10, substr_count($page->body, '<fieldset class="card question">'));
        $q0 = $this->repo->attempts[$id]['details']['questions'][0];
        $this->assertStringNotContainsString(htmlspecialchars($q0['explain'], ENT_QUOTES), $page->body, 'no explanations before marking');
        $this->assertStringNotContainsString('data-answer', $page->body);

        $skill = $this->repo->skillIdByCode('chord-maj7');
        $res = $this->post('/tests/attempt/' . $id, ['q' => $this->answers($id, 9)]);
        $this->assertSame(303, $res->status);
        $this->assertSame(90, $this->repo->attempts[$id]['score']);
        $this->assertTrue($this->repo->attempts[$id]['passed']);
        $this->assertSame(3, $this->repo->levels[7][$skill]);

        $result = $this->get('/tests/attempt/' . $id);
        $this->assertStringContainsString('Passed with 90% (pass mark 80%). Major 7 chords moved up to Proficient.', html_entity_decode($result->body, ENT_QUOTES));
        $this->assertStringContainsString(htmlspecialchars($q0['explain'], ENT_QUOTES), $result->body);
        $this->assertStringContainsString('Pass the playing check on or after', $result->body);

        // Marking twice changes nothing.
        $this->post('/tests/attempt/' . $id, ['q' => $this->answers($id, 0)]);
        $this->assertSame(90, $this->repo->attempts[$id]['score']);
    }

    public function testAFailedTestKeepsTheLevel(): void
    {
        $this->session->set('uid', 7);
        $skill = $this->repo->skillIdByCode('scale-dorian');
        $this->repo->levels[7][$skill] = 2;
        $id = $this->start('theory-scale-dorian');
        $this->post('/tests/attempt/' . $id, ['q' => $this->answers($id, 7)]);
        $this->assertSame(70, $this->repo->attempts[$id]['score']);
        $this->assertFalse($this->repo->attempts[$id]['passed']);
        $this->assertSame(2, $this->repo->levels[7][$skill]);
    }

    public function testUnansweredAndForgedAnswersCountAsWrong(): void
    {
        $this->session->set('uid', 7);
        $id = $this->start('theory-prog-major-ii-v-i');
        $answers = $this->answers($id, 10);
        $answers[0] = 'z';
        unset($answers[1]);
        $this->post('/tests/attempt/' . $id, ['q' => $answers]);
        $this->assertSame(80, $this->repo->attempts[$id]['score']);
    }

    public function testEarTestsSaveEarAnswers(): void
    {
        $this->session->set('uid', 7);
        $id = $this->start('listen-ear-intervals');
        $page = $this->get('/tests/attempt/' . $id);
        $this->assertSame(10, substr_count($page->body, 'data-audio="'));
        $this->assertStringContainsString('/assets/js/modules/tests-page.js', $page->body);
        $this->post('/tests/attempt/' . $id, ['q' => $this->answers($id, 10)]);
        $this->assertCount(10, $this->repo->earAnswers);
        $this->assertSame('interval', $this->repo->earAnswers[0]['type']);
        $this->assertTrue($this->repo->earAnswers[0]['correct']);
    }

    public function testAPlayingCheckThenMastered(): void
    {
        $this->session->set('uid', 7);
        $skill = $this->repo->skillIdByCode('chord-m7');
        $this->repo->now = '2026-12-01 10:00:00';
        $id = $this->start('theory-chord-m7');
        $this->post('/tests/attempt/' . $id, ['q' => $this->answers($id, 10)]);
        $this->assertSame(3, $this->repo->levels[7][$skill]);

        // Too soon: a playing check 3 days later passes but does not master the skill.
        $this->repo->now = '2026-12-04 10:00:00';
        $id2 = $this->start('play-chord-m7');
        $form = $this->get('/tests/attempt/' . $id2);
        $this->assertStringContainsString('name="m[bpm]"', $form->body);
        $this->post('/tests/attempt/' . $id2, ['m' => ['bpm' => '70', 'passes' => '4'], 'c' => ['0', '1']]);
        $this->assertTrue($this->repo->attempts[$id2]['passed']);
        $this->assertSame(3, $this->repo->levels[7][$skill]);

        $this->repo->now = '2026-12-09 10:00:00';
        $id3 = $this->start('play-chord-m7');
        $this->post('/tests/attempt/' . $id3, ['m' => ['bpm' => '72', 'passes' => '5'], 'c' => ['0', '1']]);
        $this->assertSame(4, $this->repo->levels[7][$skill]);
        $this->assertSame('2027-01-08', $this->repo->reviews[7][$skill]);
        $this->now = '2026-12-09 12:00:00';
        $this->assertStringContainsString('moved up to Mastered', html_entity_decode($this->get('/tests/attempt/' . $id3)->body, ENT_QUOTES));

        // A failed review later drops it back to Proficient.
        $this->repo->now = '2027-01-10 10:00:00';
        $id4 = $this->start('theory-chord-m7');
        $this->post('/tests/attempt/' . $id4, ['q' => $this->answers($id4, 5)]);
        $this->assertSame(3, $this->repo->levels[7][$skill]);
        $this->assertStringContainsString('failed review', $this->get('/tests/attempt/' . $id4)->body);
    }

    public function testAPlayingCheckBelowTargetFails(): void
    {
        $this->session->set('uid', 7);
        $id = $this->start('play-tech-bends');
        $this->post('/tests/attempt/' . $id, ['m' => ['bends' => '9'], 'c' => ['0', '1']]);
        $this->assertFalse($this->repo->attempts[$id]['passed']);
        $page = $this->get('/tests/attempt/' . $id)->body;
        $this->assertStringContainsString('Bends in tune in a row: <strong>9</strong> (target 10)', $page);
        $this->assertStringContainsString(', not met', $page);
    }

    public function testAttemptsOfOtherUsersAreNotFound(): void
    {
        $this->session->set('uid', 7);
        $id = $this->start('theory-chord-maj7');
        $this->repo->attempts[$id]['user_id'] = 8;
        $this->assertSame(404, $this->get('/tests/attempt/' . $id)->status);
        $this->assertSame(404, $this->post('/tests/attempt/' . $id, ['q' => []])->status);
        $this->assertSame(404, $this->get('/tests/attempt/abc')->status);
    }

    public function testPostsNeedTheCsrfToken(): void
    {
        $this->session->set('uid', 7);
        $res = $this->app()->handle(new Request('POST', '/tests/theory-chord-maj7/start', [], []));
        $this->assertSame(400, $res->status);
        $this->assertSame([], $this->repo->attempts);
    }
}
