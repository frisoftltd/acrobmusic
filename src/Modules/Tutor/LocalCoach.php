<?php

declare(strict_types=1);

namespace App\Modules\Tutor;

use App\Modules\Lessons\Catalog;

/**
 * The built-in coach: a TutorClient that runs on this server with no AI model and no outside calls.
 *
 * It takes part in the same conversation loop as a model would. Given the learner's message it asks for
 * tools (CoachParser decides which); given the tool results it writes the answer (CoachWriter). So the
 * conversations, the "How the tutor checked" list, the widgets and the stored history all work the same,
 * and the theory always comes from the app's theory engine.
 */
final class LocalCoach implements TutorClient
{
    public const MODEL = 'local-coach';
    private const ID = 'lc_';

    private readonly CoachParser $parser;
    private readonly CoachWriter $writer;

    public function __construct(Catalog $catalog)
    {
        $this->parser = new CoachParser($catalog);
        $this->writer = new CoachWriter($catalog);
    }

    public function create(array $request): array
    {
        $messages = array_values($request['messages']);
        $last = $messages[count($messages) - 1] ?? null;
        $system = implode("\n", array_map(static fn (array $b): string => (string) ($b['text'] ?? ''), $request['system'] ?? []));

        if ($last !== null && $last['role'] === 'user' && self::toolResults($last['content']) !== []) {
            $content = [['type' => 'text', 'text' => $this->answer($messages, $system)]];
            $stop = 'end_turn';
        } else {
            $question = $last !== null ? self::text($last['content']) : '';
            $plan = $this->parser->read($question, self::previousTheory($messages), self::context($system), self::sessionId($system));
            if ($plan['calls'] === []) {
                $content = [['type' => 'text', 'text' => $this->writer->write($plan['intent'], $question, [], [], $plan['notes'], self::lesson($system))]];
                $stop = 'end_turn';
            } else {
                $content = [];
                $tag = bin2hex(random_bytes(4));
                foreach ($plan['calls'] as $i => $c) {
                    // The intent travels in the call ids, so the answer step can read it back.
                    $content[] = ['type' => 'tool_use', 'id' => self::ID . $plan['intent'] . '_' . $tag . '_' . $i, 'name' => $c['name'], 'input' => $c['input'] === [] ? new \stdClass() : $c['input']];
                }
                $stop = 'tool_use';
            }
        }
        return [
            'content' => json_decode((string) json_encode($content), true),
            'stop_reason' => $stop,
            'model' => self::MODEL,
            'usage' => ['input_tokens' => 0, 'output_tokens' => 0, 'cache_read_input_tokens' => 0, 'cache_creation_input_tokens' => 0],
        ];
    }

    /** @param array<int,array<string,mixed>> $messages */
    private function answer(array $messages, string $system): string
    {
        $n = count($messages);
        $results = self::toolResults($messages[$n - 1]['content']);
        $ask = $messages[$n - 2] ?? null;
        $uses = $ask !== null && $ask['role'] === 'assistant' ? array_values(array_filter($ask['content'], static fn (array $b): bool => ($b['type'] ?? '') === 'tool_use')) : [];
        $intent = 'other';
        if (isset($uses[0]['id']) && preg_match('/^' . self::ID . '([a-z]+)_/', (string) $uses[0]['id'], $m) === 1) {
            $intent = $m[1];
        }
        $question = '';
        $notes = [];
        for ($i = $n - 3; $i >= 0; $i--) {
            if ($messages[$i]['role'] === 'user' && ($t = self::text($messages[$i]['content'])) !== '') {
                $question = $t;
                // Reading the question again gives back the notes that went with the plan (the parser is deterministic).
                $notes = $this->parser->read($t, self::previousTheory(array_slice($messages, 0, $i + 1)), self::context($system), self::sessionId($system))['notes'];
                break;
            }
        }
        $calls = [];
        $decoded = [];
        foreach ($uses as $k => $u) {
            $calls[$k] = ['name' => (string) $u['name'], 'input' => is_array($u['input'] ?? null) ? $u['input'] : []];
            $r = null;
            foreach ($results as $res) {
                if (($res['tool_use_id'] ?? null) === ($u['id'] ?? '')) {
                    $r = $res;
                }
            }
            $text = is_string($r['content'] ?? null) ? $r['content'] : '';
            $decoded[$k] = ($r['is_error'] ?? false) ? $text : (json_decode($text, true) ?? $text);
        }
        return $this->writer->write($intent, $question, $calls, $decoded, $notes, self::lesson($system));
    }

    /**
     * The theory calls behind the coach's last answer, for follow-ups like "and in F?".
     *
     * @param array<int,array<string,mixed>> $messages
     * @return array<int,array{name:string,input:array<string,mixed>}>
     */
    private static function previousTheory(array $messages): array
    {
        for ($i = count($messages) - 2; $i >= 0; $i--) {
            $m = $messages[$i];
            if ($m['role'] !== 'assistant') {
                continue;
            }
            $calls = [];
            foreach ($m['content'] as $b) {
                if (($b['type'] ?? '') === 'tool_use' && in_array($b['name'] ?? '', ['chord_notes', 'scale_notes', 'analyze_progression'], true)) {
                    $calls[] = ['name' => (string) $b['name'], 'input' => is_array($b['input'] ?? null) ? $b['input'] : []];
                }
            }
            if ($calls !== []) {
                return $calls;
            }
        }
        return [];
    }

    /** @param array<int,array<string,mixed>> $content @return array<int,array<string,mixed>> */
    private static function toolResults(array $content): array
    {
        return array_values(array_filter($content, static fn (array $b): bool => ($b['type'] ?? '') === 'tool_result'));
    }

    /** @param array<int,array<string,mixed>> $content */
    private static function text(array $content): string
    {
        return trim(implode("\n", array_map(static fn (array $b): string => (string) $b['text'], array_filter($content, static fn (array $b): bool => ($b['type'] ?? '') === 'text'))));
    }

    private static function context(string $system): ?string
    {
        return match (true) {
            str_contains($system, 'started this conversation from the lesson') => 'lesson',
            str_contains($system, 'started this conversation from their practice session') => 'practice_session',
            default => null,
        };
    }

    private static function sessionId(string $system): ?int
    {
        return preg_match('#from their practice session .*?\(/practice/session/(\d+)[,)]#', $system, $m) === 1 ? (int) $m[1] : null;
    }

    /** @return array{title:string,link:string}|null */
    private static function lesson(string $system): ?array
    {
        return preg_match('/from the lesson "(.+?)" \((\/lessons\/[a-z0-9-]+)\)/', $system, $m) === 1 ? ['title' => $m[1], 'link' => $m[2]] : null;
    }
}
