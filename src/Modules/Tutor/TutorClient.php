<?php

declare(strict_types=1);

namespace App\Modules\Tutor;

/**
 * One call to the Claude Messages API. AnthropicTutorClient is the real one; tests use a scripted fake.
 *
 * Requests and responses are plain arrays in the API's wire format (snake_case keys), so the content
 * blocks the API returns can be stored and sent back unchanged, thinking blocks included.
 */
interface TutorClient
{
    /**
     * @param array{model:string,max_tokens:int,system:array<int,array<string,mixed>>,tools:array<int,array<string,mixed>>,messages:array<int,array<string,mixed>>,effort:string} $request
     * @return array{content:array<int,array<string,mixed>>,stop_reason:?string,model:string,usage:array{input_tokens:int,output_tokens:int,cache_read_input_tokens:int,cache_creation_input_tokens:int}}
     * @throws TutorException when the API cannot be reached or refuses the request
     */
    public function create(array $request): array;
}
