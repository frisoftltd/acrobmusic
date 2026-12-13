<?php

declare(strict_types=1);

namespace Tests;

use App\Modules\Tutor\Prompt;
use App\Modules\Tutor\Toolbox;
use App\Modules\Tutor\TutorException;
use App\Modules\Tutor\TutorService;
use App\Modules\Tutor\UsageGuard;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeTutorRepository;
use Tests\Support\ScriptedTutorClient;
use Tests\Support\SeedCatalog;
use Tests\Support\SeedTutor;

final class TutorServiceTest extends TestCase
{
    private const USER = ['id' => 7, 'display_name' => 'Alex', 'timezone' => 'Africa/Kigali'];

    private FakeTutorRepository $repo;
    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        require_once dirname(__DIR__, 2) . '/src/Core/functions.php';
        $this->repo = new FakeTutorRepository();
        $this->now = new DateTimeImmutable('2026-12-13 08:00:00', new DateTimeZone('UTC'));
    }

    private function service(?ScriptedTutorClient $client, float $budget = 20.0): TutorService
    {
        return new TutorService($this->repo, $client, new UsageGuard($this->repo, $budget, 2_000_000), 'claude-opus-5-5', 'medium', SeedTutor::theory());
    }

    public function testAReplyWithAToolCallRunsInTwoSteps(): void
    {
        $client = new ScriptedTutorClient([
            ScriptedTutorClient::toolUse('toolu_1', 'chord_notes', ['root' => 'D', 'chord' => 'm7']),
            ScriptedTutorClient::text("Dm7 is **D F A C**.\n\n[[fretboard root=D chord=m7]]"),
        ]);
        $s = $this->service($client);
        $id = $s->start(self::USER, '  What notes are in Dm7?  ');
        $this->assertIsInt($id);
        $this->assertSame('What notes are in Dm7?', $this->repo->conversations[$id]['title']);

        $r = $s->step(self::USER, $id, $this->now);
        $this->assertSame(['state' => 'working', 'tools' => ['Spelled Dm7']], $r);
        $stored = $this->repo->messages($id);
        $this->assertSame(['user', 'assistant', 'user'], array_column($stored, 'role'));
        $result = $stored[2]['content'][0];
        $this->assertSame('tool_result', $result['type']);
        $this->assertSame('toolu_1', $result['tool_use_id']);
        $this->assertFalse($result['is_error']);
        $this->assertSame(['D', 'F', 'A', 'C'], array_column(json_decode($result['content'], true)['tones'], 'note'));

        $this->assertSame(['state' => 'done'], $s->step(self::USER, $id, $this->now));
        $this->assertSame(['state' => 'done'], $s->step(self::USER, $id, $this->now), 'nothing left to do');
        $this->assertCount(2, $client->requests);

        // The second request carries the first answer back unchanged, thinking block and signature included.
        $second = $client->requests[1];
        $this->assertSame(['user', 'assistant', 'user'], array_column($second['messages'], 'role'));
        $this->assertSame(['type' => 'thinking', 'thinking' => '', 'signature' => 'sig-toolu_1'], $second['messages'][1]['content'][0]);
        $this->assertSame('claude-opus-5-5', $second['model']);
        $this->assertSame('medium', $second['effort']);
        $this->assertSame(['type' => 'ephemeral'], $second['system'][0]['cache_control']);
        $this->assertSame($client->requests[0]['system'][0], $second['system'][0], 'the cached part of the prompt does not change');
        $this->assertSame(array_column(Toolbox::definitions(), 'name'), array_column($second['tools'], 'name'));

        // Usage was recorded for both calls: 1000 * 4 + 200 * 20 + 3000 * 0.2 = 8,600 micro-dollars each.
        $this->assertSame(17200, $this->repo->costBetween('2026-12-01', '2027-01-01'));

        $widgets = [];
        $turns = $s->turns($this->repo->messages($id), $widgets);
        $this->assertCount(1, $turns);
        $this->assertSame('What notes are in Dm7?', $turns[0]['learner']);
        $this->assertSame(['Spelled Dm7'], $turns[0]['tools']);
        $this->assertStringContainsString('<strong>D F A C</strong>', $turns[0]['parts'][0]);
        $this->assertStringContainsString('<figure class="lw lw-fretboard" id="w0" data-w="0">', $turns[0]['parts'][0]);
        $this->assertSame('fretboard', $widgets[0]['type']);
    }

    public function testAWidgetThatFailsItsCheckIsShownAsAnError(): void
    {
        $s = $this->service(new ScriptedTutorClient([ScriptedTutorClient::text("[[chord root=A chord=m7 voicing=nope]]")]));
        $id = $s->start(self::USER, 'Show me Am7');
        $s->step(self::USER, $id, $this->now);
        $w = [];
        $html = $s->turns($this->repo->messages($id), $w)[0]['parts'][0];
        $this->assertStringContainsString('This diagram could not be drawn: No voicing', $html);
        $this->assertSame([], $w);
    }

    public function testToolErrorsGoBackToTheModel(): void
    {
        $client = new ScriptedTutorClient([
            ScriptedTutorClient::toolUse('toolu_1', 'chord_notes', ['root' => 'H', 'chord' => 'm7']),
            ScriptedTutorClient::text('H is not a note name.'),
        ]);
        $s = $this->service($client);
        $id = $s->start(self::USER, 'Spell Hm7');
        $s->step(self::USER, $id, $this->now);
        $result = $this->repo->messages($id)[2]['content'][0];
        $this->assertTrue($result['is_error']);
        $this->assertStringContainsString('"H" is not a note name', $result['content']);
    }

    public function testEveryToolCallOfAnAnswerGetsAResultInOneMessage(): void
    {
        $two = ScriptedTutorClient::toolUse('a', 'chord_notes', ['root' => 'C', 'chord' => 'maj7']);
        $two['content'][] = ['type' => 'tool_use', 'id' => 'b', 'name' => 'scale_notes', 'input' => ['root' => 'C', 'scale' => 'lydian']];
        $s = $this->service(new ScriptedTutorClient([$two]));
        $id = $s->start(self::USER, 'Cmaj7 and C Lydian?');
        $this->assertSame(['Spelled Cmaj7', 'Spelled C lydian'], $s->step(self::USER, $id, $this->now)['tools']);
        $results = $this->repo->messages($id)[2]['content'];
        $this->assertSame(['a', 'b'], array_column($results, 'tool_use_id'));
    }

    public function testAnAnswerCutOffMidToolCallIsAnsweredWithErrorsSoTheConversationCanContinue(): void
    {
        $client = new ScriptedTutorClient([
            ScriptedTutorClient::toolUse('toolu_1', 'save_draft_lesson', ['lesson_file' => '---'], 'max_tokens'),
            ScriptedTutorClient::text('Here is a shorter version.'),
        ]);
        $s = $this->service($client);
        $id = $s->start(self::USER, 'Write me a lesson');
        $r = $s->step(self::USER, $id, $this->now);
        $this->assertSame('error', $r['state']);
        $result = $this->repo->messages($id)[2]['content'][0];
        $this->assertTrue($result['is_error']);
        $this->assertSame([], $this->repo->drafts, 'nothing from a cut-off call is run');
        $this->assertSame(['state' => 'done'], $s->step(self::USER, $id, $this->now), 'Continue picks it up');
    }

    public function testApiErrorsKeepTheConversationAndCanBeContinued(): void
    {
        $client = new ScriptedTutorClient([new TutorException('The Anthropic API is overloaded right now.'), ScriptedTutorClient::text('Hello.')]);
        $s = $this->service($client);
        $id = $s->start(self::USER, 'Hi');
        $this->assertSame(['state' => 'error', 'error' => 'The Anthropic API is overloaded right now.'], $s->step(self::USER, $id, $this->now));
        $this->assertSame('The tutor has not finished the last reply yet. Press Continue first.', $s->send(self::USER, $id, 'Hello?'));
        $this->assertSame(['state' => 'done'], $s->step(self::USER, $id, $this->now));
        $this->assertNull($s->send(self::USER, $id, 'Thanks'));
        $this->assertSame(['user', 'assistant', 'user'], array_column($this->repo->messages($id), 'role'));
    }

    public function testTheMonthlyBudgetStopsCallsBeforeTheyAreMade(): void
    {
        $this->repo->addUsage(7, '2026-12-02', 0, 0, 0, 0, 5_000_000);   // $5 spent this month
        $client = new ScriptedTutorClient([ScriptedTutorClient::text('Hello.')]);
        $s = $this->service($client, 5.0);
        $id = $s->start(self::USER, 'Hi');
        $r = $s->step(self::USER, $id, $this->now);
        $this->assertSame('error', $r['state']);
        $this->assertStringContainsString('this month\'s budget (about $5.00 of $5.00)', $r['error']);
        $this->assertSame([], $client->requests);

        // Last month's spending does not count.
        $this->repo->usage = [];
        $this->repo->addUsage(7, '2026-11-30', 0, 0, 0, 0, 5_000_000);
        $this->assertSame(['state' => 'done'], $s->step(self::USER, $id, $this->now));
    }

    public function testTheDailyTokenLimit(): void
    {
        $this->repo->addUsage(7, '2026-12-13', 1_500_000, 0, 600_000, 0, 1);
        $guard = new UsageGuard($this->repo, 20.0, 2_000_000);
        $this->assertStringContainsString('today\'s tutor allowance', (string) $guard->refusal(7, $this->now));
        $this->assertNull($guard->refusal(8, $this->now), 'per user');
        $this->assertNull($guard->refusal(7, $this->now->modify('+1 day')));
    }

    public function testCostEstimates(): void
    {
        $u = ['input_tokens' => 1_000_000, 'output_tokens' => 1_000_000, 'cache_read_input_tokens' => 1_000_000, 'cache_creation_input_tokens' => 1_000_000];
        $this->assertSame(29_200_000, UsageGuard::costMicroUsd('claude-opus-5-5', $u));     // 4 + 20 + 0.20 + 5 dollars
        $this->assertSame(36_750_000, UsageGuard::costMicroUsd('some-new-model', $u));      // the safe, higher rates
        $this->assertSame(0, UsageGuard::costMicroUsd('claude-opus-5-5', []));
    }

    public function testWithoutAKeyTheTutorSaysItIsNotSetUp(): void
    {
        $s = $this->service(null);
        $this->assertFalse($s->configured());
        $id = $s->start(self::USER, 'Hi');
        $this->assertStringContainsString('ANTHROPIC_API_KEY', $s->step(self::USER, $id, $this->now)['error']);
    }

    public function testAReplyStopsAfterTenSteps(): void
    {
        $responses = [];
        for ($i = 0; $i < 12; $i++) {
            $responses[] = ScriptedTutorClient::toolUse('t' . $i, 'learner_profile', []);
        }
        $client = new ScriptedTutorClient($responses);
        $s = $this->service($client);
        $id = $s->start(self::USER, 'Loop');
        $r = $s->run(self::USER, $id, $this->now);
        $this->assertSame('error', $r['state']);
        $this->assertStringContainsString('10 steps', $r['error']);
        $this->assertCount(TutorService::MAX_STEPS_PER_REPLY, $client->requests);
    }

    public function testRejectsEmptyAndOverlongMessages(): void
    {
        $s = $this->service(null);
        $this->assertIsString($s->start(self::USER, "  \n "));
        $this->assertIsString($s->start(self::USER, str_repeat('a', TutorService::MAX_MESSAGE_CHARS + 1)));
        $this->assertSame([], $this->repo->conversations);
    }

    public function testConversationsArePrivate(): void
    {
        $s = $this->service(new ScriptedTutorClient([]));
        $id = $s->start(self::USER, 'Mine');
        $other = ['id' => 8] + self::USER;
        $this->assertNull($s->page($other, $id, $this->now));
        $this->assertSame('That conversation does not exist.', $s->send($other, $id, 'Hi'));
        $this->assertSame('error', $s->step($other, $id, $this->now)['state']);
    }

    public function testTheSystemPrompt(): void
    {
        $stable = Prompt::stable(SeedCatalog::get());
        $this->assertSame($stable, Prompt::stable(SeedCatalog::get()), 'byte-identical every time, for the prompt cache');
        foreach (['m7b5 = "m7b5"', 'maj = ""', 'altered (Altered (Super Locrian))', 'minor-ii-v-i (Minor ii-V-i, minor)', 'chord_notes', 'save_draft_lesson', 'melodic soloing'] as $needle) {
            $this->assertStringContainsString($needle, $stable);
        }
        $this->assertStringNotContainsString('2026', $stable, 'no dates in the cached part');
        $sys = $this->service(null)->system(self::USER, ['context_type' => 'general', 'context_id' => null], $this->now);
        $this->assertSame('The learner is Alex. Today is Sunday 13 December 2026 in their time zone.', $sys[1]['text']);
        $this->assertArrayNotHasKey('cache_control', $sys[1]);
    }

    public function testToolDefinitionsAreWellFormed(): void
    {
        $names = [];
        foreach (Toolbox::definitions() as $t) {
            $this->assertMatchesRegularExpression('/^[a-z_]{3,40}$/', $t['name']);
            $this->assertNotSame('', $t['description']);
            $this->assertSame('object', $t['input_schema']['type']);
            foreach ($t['input_schema']['required'] ?? [] as $req) {
                $this->assertArrayHasKey($req, (array) $t['input_schema']['properties']);
            }
            $names[] = $t['name'];
        }
        $this->assertSame($names, array_unique($names));
        $this->assertJson(json_encode(Toolbox::definitions(), JSON_THROW_ON_ERROR));
        $this->assertStringContainsString('"properties":{}', json_encode(Toolbox::definitions()[5]['input_schema'], JSON_THROW_ON_ERROR) ?: '', 'empty properties encode as an object');
    }
}
