<?php

declare(strict_types=1);

namespace App\Modules\Tutor;

use App\Modules\Dashboard\DashboardService;
use App\Modules\Lessons\Markdown;
use App\Modules\Lessons\WidgetHtml;
use App\Modules\Lessons\Widgets;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Conversations with the tutor.
 *
 * A reply is built in steps, each one HTTP request from the page: a step sends the conversation to the
 * API once, stores the answer, and if the answer asks for tools, runs them and stores their results. The
 * page calls the next step until the tutor has answered, so no single request waits for a whole chain of
 * tool calls, and a reply interrupted by an error can be continued. Everything sent to and from the API
 * is stored exactly as the API's content blocks (thinking blocks included) and sent back unchanged.
 */
final class TutorService
{
    public const MAX_STEPS_PER_REPLY = 10;
    public const MAX_MESSAGE_CHARS = 8000;
    public const MAX_TOKENS = 16000;
    private const CONTEXT_TYPES = ['general', 'lesson', 'practice_session'];

    private readonly Toolbox $tools;

    public function __construct(
        private readonly TutorRepository $repo,
        private readonly ?TutorClient $client,
        private readonly UsageGuard $guard,
        private readonly string $model = 'claude-opus-5-5',
        private readonly string $effort = 'medium',
        ?TheoryTools $theory = null,
    ) {
        $this->tools = new Toolbox($theory ?? new TheoryTools($repo->catalog(), $repo->chordScaleOptions(), $repo->scaleInfo()), $repo);
    }

    public function configured(): bool
    {
        return $this->client !== null;
    }

    public function toolbox(): Toolbox
    {
        return $this->tools;
    }

    // ---- starting and adding to a conversation ----------------------------------------------------

    /**
     * Starts a conversation with the learner's first message. Returns its id, or an error message.
     *
     * @param array<string,mixed> $user
     * @return int|string
     */
    public function start(array $user, string $text, string $contextType = 'general', ?string $contextRef = null): int|string
    {
        $text = self::clean($text);
        if ($text === '') {
            return 'Write a question or a request for the tutor first.';
        }
        if (mb_strlen($text) > self::MAX_MESSAGE_CHARS) {
            return 'That message is too long (at most ' . number_format(self::MAX_MESSAGE_CHARS) . ' characters).';
        }
        [$type, $id] = $this->resolveContext((int) $user['id'], $contextType, $contextRef);
        $conv = $this->repo->createConversation((int) $user['id'], self::title($text), $type, $id);
        $this->repo->addMessage($conv, 'user', [['type' => 'text', 'text' => $text]]);
        return $conv;
    }

    /** Adds the learner's next message. Returns null when added, otherwise the reason it was not. @param array<string,mixed> $user */
    public function send(array $user, int $conversationId, string $text): ?string
    {
        $conv = $this->repo->conversation((int) $user['id'], $conversationId);
        if ($conv === null) {
            return 'That conversation does not exist.';
        }
        $text = self::clean($text);
        if ($text === '') {
            return 'Write a message first.';
        }
        if (mb_strlen($text) > self::MAX_MESSAGE_CHARS) {
            return 'That message is too long (at most ' . number_format(self::MAX_MESSAGE_CHARS) . ' characters).';
        }
        $messages = $this->repo->messages($conversationId);
        if (self::pending($messages) !== null) {
            return 'The tutor has not finished the last reply yet. Press Continue first.';
        }
        $this->repo->addMessage($conversationId, 'user', [['type' => 'text', 'text' => $text]]);
        return null;
    }

    // ---- running a reply --------------------------------------------------------------------------

    /**
     * One step of the tutor's reply.
     *
     * @param array<string,mixed> $user
     * @return array{state:string,tools?:string[],error?:string} state: done, working or error
     */
    public function step(array $user, int $conversationId, DateTimeImmutable $nowUtc): array
    {
        $conv = $this->repo->conversation((int) $user['id'], $conversationId);
        if ($conv === null) {
            return ['state' => 'error', 'error' => 'That conversation does not exist.'];
        }
        $messages = $this->repo->messages($conversationId);
        $pending = self::pending($messages);
        if ($pending === null) {
            return ['state' => 'done'];
        }
        if ($pending === 'tools') {
            // An answer asked for tools but the results were never stored (the request stopped in between).
            $last = $messages[count($messages) - 1];
            return ['state' => 'working', 'tools' => $this->answerTools($user, $conversationId, $last['content'], $nowUtc, null)];
        }
        if ($this->client === null) {
            return ['state' => 'error', 'error' => 'The tutor is not set up yet: the server has no ANTHROPIC_API_KEY.'];
        }
        if (self::stepsSinceLearner($messages) >= self::MAX_STEPS_PER_REPLY) {
            return ['state' => 'error', 'error' => 'The tutor used ' . self::MAX_STEPS_PER_REPLY . ' steps without finishing. Ask again, maybe in smaller parts.'];
        }
        $local = $this->model === LocalCoach::MODEL;
        $refusal = $local ? null : $this->guard->refusal((int) $user['id'], $nowUtc);
        if ($refusal !== null) {
            return ['state' => 'error', 'error' => $refusal];
        }

        $request = [
            'model' => $this->model,
            'max_tokens' => self::MAX_TOKENS,
            'effort' => $this->effort,
            'system' => $this->system($user, $conv, $nowUtc),
            'tools' => Toolbox::definitions(),
            'messages' => array_map(static fn (array $m): array => ['role' => $m['role'], 'content' => $m['content']], $messages),
        ];
        try {
            $r = $this->client->create($request);
        } catch (TutorException $e) {
            return ['state' => 'error', 'error' => $e->getMessage()];
        }
        if (!$local) {
            $this->guard->record((int) $user['id'], $r['model'], $r['usage'], $nowUtc);
        }
        $content = $r['content'] !== [] ? $r['content'] : [['type' => 'text', 'text' => '(The tutor gave no answer.)']];
        $this->repo->addMessage($conversationId, 'assistant', $content, $r['model'], $r['stop_reason'],
            $r['usage']['input_tokens'] + $r['usage']['cache_read_input_tokens'] + $r['usage']['cache_creation_input_tokens'], $r['usage']['output_tokens']);

        if (self::toolUses($content) !== []) {
            $cutOff = $r['stop_reason'] === 'max_tokens' ? 'Not run: the reply was cut off at the length limit before this call was complete.' : null;
            $names = $this->answerTools($user, $conversationId, $content, $nowUtc, $cutOff);
            if ($cutOff !== null) {
                return ['state' => 'error', 'error' => 'The tutor\'s answer was too long and was cut off. Press Continue to let it finish.'];
            }
            return ['state' => 'working', 'tools' => $names];
        }
        return match ($r['stop_reason']) {
            'refusal' => ['state' => 'error', 'error' => 'The tutor declined to answer that request.'],
            'max_tokens' => ['state' => 'error', 'error' => 'The tutor\'s answer reached the length limit and was cut short. Ask it to continue.'],
            default => ['state' => 'done'],
        };
    }

    /**
     * Steps until the reply is done or fails (for browsers without JavaScript).
     *
     * @param array<string,mixed> $user
     * @return array{state:string,tools?:string[],error?:string}
     */
    public function run(array $user, int $conversationId, DateTimeImmutable $nowUtc): array
    {
        for ($i = 0; $i <= self::MAX_STEPS_PER_REPLY; $i++) {
            $r = $this->step($user, $conversationId, $nowUtc);
            if ($r['state'] !== 'working') {
                return $r;
            }
        }
        return ['state' => 'error', 'error' => 'The tutor did not finish.'];
    }

    /**
     * Runs every tool call of an answer and stores all results in one user message (one per call, in order).
     *
     * @param array<string,mixed> $user
     * @param array<int,array<string,mixed>> $content
     * @return string[] tool names
     */
    private function answerTools(array $user, int $conversationId, array $content, DateTimeImmutable $nowUtc, ?string $notRun): array
    {
        $results = [];
        $names = [];
        foreach (self::toolUses($content) as $use) {
            $names[] = self::toolLabel((string) $use['name'], is_array($use['input'] ?? null) ? $use['input'] : []);
            if ($notRun !== null) {
                [$text, $isError] = [$notRun, true];
            } else {
                $input = is_array($use['input'] ?? null) ? $use['input'] : [];
                [$text, $isError] = $this->tools->run((string) $use['name'], $input, $user, $conversationId, $nowUtc);
            }
            $results[] = ['type' => 'tool_result', 'tool_use_id' => (string) $use['id'], 'content' => $text, 'is_error' => $isError];
        }
        $this->repo->addMessage($conversationId, 'user', $results);
        return $names;
    }

    // ---- what the API sees ------------------------------------------------------------------------

    /**
     * @param array<string,mixed> $user
     * @param array<string,mixed> $conv
     * @return array<int,array<string,mixed>>
     */
    public function system(array $user, array $conv, DateTimeImmutable $nowUtc): array
    {
        $local = $nowUtc->setTimezone(DashboardService::timezone((string) ($user['timezone'] ?? '')));
        return [
            ['type' => 'text', 'text' => Prompt::stable($this->tools->theoryCatalog()), 'cache_control' => ['type' => 'ephemeral']],
            ['type' => 'text', 'text' => Prompt::snapshot($user, $local->format('l j F Y'), $this->contextLine((int) $user['id'], $conv))],
        ];
    }

    /** @param array<string,mixed> $conv */
    private function contextLine(int $userId, array $conv): ?string
    {
        $id = $conv['context_id'];
        if ($conv['context_type'] === 'lesson' && $id !== null) {
            $l = $this->repo->lessonById($id);
            return $l === null ? null : "The learner started this conversation from the lesson \"{$l['title']}\" (/lessons/{$l['slug']}). Its summary: " . ($l['summary'] ?? '(none)');
        }
        if ($conv['context_type'] === 'practice_session' && $id !== null) {
            $s = $this->repo->practiceSession($userId, $id);
            return $s === null ? null : "The learner started this conversation from their practice session on {$s['session_date']}"
                . ($s['focus_name'] !== null ? ", main focus {$s['focus_name']}" : '') . ($s['key_root'] !== null ? ", key of the day {$s['key_root']}" : '')
                . " (/practice/session/{$s['id']}, status: {$s['status']}). Call practice_session with session_id {$s['id']} for its blocks and what they logged.";
        }
        return null;
    }

    /**
     * @return array{0:string,1:?int}
     */
    private function resolveContext(int $userId, string $type, ?string $ref): array
    {
        if (!in_array($type, self::CONTEXT_TYPES, true) || $ref === null || $ref === '') {
            return ['general', null];
        }
        if ($type === 'lesson') {
            $l = $this->repo->lessonBySlug($ref);
            return $l === null ? ['general', null] : ['lesson', $l['id']];
        }
        if ($type === 'practice_session' && ctype_digit($ref)) {
            $s = $this->repo->practiceSession($userId, (int) $ref);
            return $s === null ? ['general', null] : ['practice_session', $s['id']];
        }
        return ['general', null];
    }

    // ---- the page ---------------------------------------------------------------------------------

    /**
     * @param array<string,mixed> $user
     * @return array<string,mixed>|null null when the conversation is not the user's
     */
    public function page(array $user, ?int $conversationId, DateTimeImmutable $nowUtc): ?array
    {
        $userId = (int) $user['id'];
        $conv = null;
        $turns = [];
        $widgets = [];
        $pending = null;
        if ($conversationId !== null) {
            $conv = $this->repo->conversation($userId, $conversationId);
            if ($conv === null) {
                return null;
            }
            $messages = $this->repo->messages($conversationId);
            $turns = $this->turns($messages, $widgets);
            $pending = self::pending($messages);
        }
        return [
            'configured' => $this->configured(),
            'conversations' => array_map(static fn (array $c): array => $c + ['href' => '/tutor/c/' . $c['id'], 'current' => $c['id'] === $conversationId],
                $this->repo->conversations($userId, 50)),
            'conversation' => $conv,
            'turns' => $turns,
            'pending' => $pending !== null,
            'widgets' => $widgets,
            'tuning' => $this->tools->theoryCatalog()->tuning,
            'usage' => $this->guard->summary($nowUtc),
            'drafts' => count($this->repo->drafts($userId)),
            'model' => $this->model,
            'local' => $this->model === LocalCoach::MODEL,
        ];
    }

    /** Widgets in the coach panel are numbered from here, clear of the page's own widgets. */
    public const PANEL_WIDGETS = 1000;

    /**
     * The coach panel on a lesson or practice session page: the conversation about that page (the one
     * given, else the newest one started from it), ready to show.
     *
     * @param array<string,mixed> $user
     * @return array{conversation:?int,context:?string,turns:array<int,array<string,mixed>>,widgets:array<int,array<string,mixed>>,pending:bool,local:bool}
     */
    public function panel(array $user, string $contextType, string $contextRef, ?int $conversationId): array
    {
        $userId = (int) $user['id'];
        [$type, $id] = $this->resolveContext($userId, $contextType, $contextRef);
        $conv = null;
        if ($conversationId !== null) {
            $conv = $this->repo->conversation($userId, $conversationId);
        } elseif ($id !== null) {
            $latest = $this->repo->latestConversation($userId, $type, $id);
            $conv = $latest !== null ? $this->repo->conversation($userId, $latest) : null;
        }
        $turns = [];
        $widgets = [];
        $pending = false;
        if ($conv !== null) {
            $messages = $this->repo->messages($conv['id']);
            $turns = $this->turns($messages, $widgets, self::PANEL_WIDGETS);
            $pending = self::pending($messages) !== null;
        }
        return [
            'conversation' => $conv['id'] ?? null,
            'context' => $type === 'general' ? null : $type,
            'turns' => $turns,
            'widgets' => $widgets,
            'pending' => $pending,
            'local' => $this->model === LocalCoach::MODEL,
        ];
    }

    /**
     * Groups stored messages into turns for display: the learner's message, then everything the tutor
     * wrote and the tools it used until the learner's next message.
     *
     * @param array<int,array<string,mixed>> $messages
     * @param array<int,array<string,mixed>> $widgets filled with the widget models, numbered across the page from $offset
     * @return array<int,array<string,mixed>>
     */
    public function turns(array $messages, array &$widgets, int $offset = 0): array
    {
        $turns = [];
        $current = null;
        foreach ($messages as $m) {
            $texts = array_values(array_filter($m['content'], static fn (array $b): bool => ($b['type'] ?? '') === 'text' && trim((string) ($b['text'] ?? '')) !== ''));
            if ($m['role'] === 'user' && $texts !== []) {
                if ($current !== null) {
                    $turns[] = $current;
                }
                $current = ['learner' => implode("\n\n", array_map(static fn (array $b): string => (string) $b['text'], $texts)), 'at' => $m['created_at'], 'parts' => [], 'tools' => []];
                continue;
            }
            if ($current === null) {
                continue;
            }
            if ($m['role'] === 'assistant') {
                foreach ($m['content'] as $b) {
                    if (($b['type'] ?? '') === 'text' && trim((string) ($b['text'] ?? '')) !== '') {
                        $current['parts'][] = $this->renderReply((string) $b['text'], $widgets, $offset);
                    } elseif (($b['type'] ?? '') === 'tool_use') {
                        $current['tools'][] = self::toolLabel((string) $b['name'], is_array($b['input'] ?? null) ? $b['input'] : []);
                    }
                }
                if ($m['stop_reason'] === 'refusal') {
                    $current['parts'][] = '<p class="muted">The tutor declined to answer this.</p>';
                }
            } else {
                foreach ($m['content'] as $b) {
                    if (($b['type'] ?? '') === 'tool_result' && ($b['is_error'] ?? false) === true) {
                        $current['toolErrors'] = ($current['toolErrors'] ?? 0) + 1;
                    }
                }
            }
        }
        if ($current !== null) {
            $turns[] = $current;
        }
        return $turns;
    }

    /** @param array<int,array<string,mixed>> $widgets */
    private function renderReply(string $md, array &$widgets, int $offset = 0): string
    {
        $catalog = $this->tools->theoryCatalog();
        $render = static function (string $name, array $attrs) use (&$widgets, $catalog, $offset): string {
            try {
                $model = Widgets::build($name, $attrs, $catalog);
            } catch (InvalidArgumentException $e) {
                return '<p class="empty">This diagram could not be drawn: ' . e($e->getMessage()) . '</p>';
            }
            $n = $offset + count($widgets);
            $widgets[$n] = $model;
            return WidgetHtml::render($n, $model);
        };
        return Markdown::render($md, $render);
    }

    /** @param array<string,mixed> $input */
    public static function toolLabel(string $name, array $input): string
    {
        $s = static fn (string $k): string => is_string($input[$k] ?? null) ? (string) $input[$k] : '';
        return match ($name) {
            'chord_notes' => 'Spelled ' . $s('root') . $s('chord'),
            'scale_notes' => 'Spelled ' . $s('root') . ' ' . str_replace('_', ' ', $s('scale')),
            'identify_chord' => 'Named the chord ' . implode(' ', array_filter(is_array($input['notes'] ?? null) ? $input['notes'] : [], 'is_string')),
            'analyze_progression' => 'Analysed ' . ($s('progression') !== '' ? $s('progression') : implode(' ', array_filter(is_array($input['chords'] ?? null) ? $input['chords'] : [], 'is_string'))) . ' in ' . $s('key') . ($s('tonality') === 'minor' ? ' minor' : ''),
            'check_widgets' => 'Checked the diagrams',
            'learner_profile' => 'Read your skills and plan',
            'recent_practice' => 'Read your recent practice',
            'practice_analysis' => 'Analysed your last four weeks',
            'practice_session' => 'Read this practice session',
            'find_lessons' => 'Looked up lessons',
            'lesson_authoring_guide' => 'Read the lesson format',
            'save_draft_lesson' => 'Saved a draft lesson',
            default => $name,
        };
    }

    // ---- helpers ----------------------------------------------------------------------------------

    /**
     * What the conversation is waiting for: null (nothing; the tutor has answered), "reply" (the API must
     * answer the last user message) or "tools" (the last answer's tool calls have no results yet).
     *
     * @param array<int,array<string,mixed>> $messages
     */
    public static function pending(array $messages): ?string
    {
        if ($messages === []) {
            return null;
        }
        $last = $messages[count($messages) - 1];
        if ($last['role'] === 'user') {
            return 'reply';
        }
        return self::toolUses($last['content']) !== [] ? 'tools' : null;
    }

    /** @param array<int,array<string,mixed>> $messages */
    private static function stepsSinceLearner(array $messages): int
    {
        $n = 0;
        for ($i = count($messages) - 1; $i >= 0; $i--) {
            $m = $messages[$i];
            if ($m['role'] === 'assistant') {
                $n++;
            } elseif (array_filter($m['content'], static fn (array $b): bool => ($b['type'] ?? '') === 'text') !== []) {
                break;
            }
        }
        return $n;
    }

    /**
     * @param array<int,array<string,mixed>> $content
     * @return array<int,array<string,mixed>>
     */
    private static function toolUses(array $content): array
    {
        return array_values(array_filter($content, static fn (array $b): bool => ($b['type'] ?? '') === 'tool_use'));
    }

    private static function clean(string $text): string
    {
        $text = str_replace("\r\n", "\n", $text);
        $text = (string) preg_replace('/[^\P{C}\n\t]/u', '', $text);
        return trim($text);
    }

    private static function title(string $text): string
    {
        $one = trim((string) preg_replace('/\s+/', ' ', $text));
        if (mb_strlen($one) <= 70) {
            return $one;
        }
        $cut = mb_substr($one, 0, 70);
        $space = mb_strrpos($cut, ' ');
        return rtrim($space !== false && $space > 40 ? mb_substr($cut, 0, $space) : $cut, ' ,.;:') . '…';
    }
}
