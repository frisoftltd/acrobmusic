<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Tutor\TutorClient;
use App\Modules\Tutor\TutorException;
use RuntimeException;

/** Answers with prepared responses, in order, and keeps every request it was sent. */
final class ScriptedTutorClient implements TutorClient
{
    /** @var array<int,array<string,mixed>> */
    public array $requests = [];

    /** @param array<int,array<string,mixed>|TutorException> $responses */
    public function __construct(private array $responses)
    {
    }

    public function create(array $request): array
    {
        $this->requests[] = json_decode(json_encode($request, JSON_THROW_ON_ERROR), true);
        $r = array_shift($this->responses) ?? throw new RuntimeException('No scripted response left');
        if ($r instanceof TutorException) {
            throw $r;
        }
        return $r + [
            'stop_reason' => 'end_turn',
            'model' => 'claude-opus-5-5',
            'usage' => ['input_tokens' => 1000, 'output_tokens' => 200, 'cache_read_input_tokens' => 3000, 'cache_creation_input_tokens' => 0],
        ];
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    public static function toolUse(string $id, string $name, array $input, string $stop = 'tool_use'): array
    {
        return [
            'content' => [
                ['type' => 'thinking', 'thinking' => '', 'signature' => 'sig-' . $id],
                ['type' => 'tool_use', 'id' => $id, 'name' => $name, 'input' => $input],
            ],
            'stop_reason' => $stop,
        ];
    }

    /** @return array<string,mixed> */
    public static function text(string $text): array
    {
        return ['content' => [['type' => 'thinking', 'thinking' => '', 'signature' => 'sig-final'], ['type' => 'text', 'text' => $text]]];
    }
}
