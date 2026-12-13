<?php

declare(strict_types=1);

namespace App\Modules\Tutor;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\BadRequestException;
use Anthropic\Core\Exceptions\OverloadedException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use Anthropic\Core\Exceptions\RateLimitException;

/**
 * The Messages API through the official Anthropic PHP SDK (beta namespace, for server-side refusal
 * fallbacks: if the model declines a request on safety grounds, the API retries it on a fallback model
 * inside the same call, chosen by the API from the refusal category).
 */
final class AnthropicTutorClient implements TutorClient
{
    private const FALLBACK_BETA = 'server-side-fallback-2026-07-01';

    private readonly Client $client;

    public function __construct(#[\SensitiveParameter] string $apiKey, float $timeoutSeconds = 120.0)
    {
        $this->client = new Client(apiKey: $apiKey, requestOptions: ['timeout' => $timeoutSeconds, 'maxRetries' => 2]);
    }

    public function create(array $request): array
    {
        try {
            $m = $this->client->beta->messages->create(
                maxTokens: $request['max_tokens'],
                messages: $request['messages'],
                model: $request['model'],
                cacheControl: ['type' => 'ephemeral'],
                fallbacks: 'default',
                outputConfig: ['effort' => $request['effort']],
                system: $request['system'],
                tools: $request['tools'],
                betas: [self::FALLBACK_BETA],
            );
        } catch (AuthenticationException | PermissionDeniedException $e) {
            error_log('tutor: API key refused: ' . $e->getMessage());
            throw new TutorException('The Anthropic API refused the API key. Check ANTHROPIC_API_KEY in the server\'s .env file.', 0, $e);
        } catch (RateLimitException $e) {
            throw new TutorException('The Anthropic API is rate limiting this key. Wait a minute and press Continue.', 0, $e);
        } catch (OverloadedException $e) {
            throw new TutorException('The Anthropic API is overloaded right now. Wait a minute and press Continue.', 0, $e);
        } catch (BadRequestException $e) {
            error_log('tutor: bad request: ' . $e->getMessage());
            throw new TutorException('The Anthropic API rejected the request (' . self::short($e->getMessage()) . ').', 0, $e);
        } catch (APIStatusException $e) {
            error_log('tutor: API error: ' . $e->getMessage());
            throw new TutorException('The Anthropic API returned an error. Press Continue to try again.', 0, $e);
        } catch (APIConnectionException $e) {
            error_log('tutor: connection: ' . $e->getMessage());
            throw new TutorException('The server could not reach the Anthropic API. Press Continue to try again.', 0, $e);
        }

        $content = [];
        foreach ($m->content as $block) {
            $content[] = json_decode(json_encode($block, JSON_THROW_ON_ERROR), true, 64, JSON_THROW_ON_ERROR);
        }
        $u = $m->usage;
        return [
            'content' => $content,
            'stop_reason' => $m->stopReason,
            'model' => $m->model,
            'usage' => [
                'input_tokens' => $u->inputTokens,
                'output_tokens' => $u->outputTokens,
                'cache_read_input_tokens' => $u->cacheReadInputTokens ?? 0,
                'cache_creation_input_tokens' => $u->cacheCreationInputTokens ?? 0,
            ],
        ];
    }

    private static function short(string $message): string
    {
        $message = trim(preg_replace('/\s+/', ' ', $message) ?? '');
        return mb_strlen($message) > 160 ? mb_substr($message, 0, 160) . '…' : $message;
    }
}
