<?php

namespace App\Services\Assistant;

use GuzzleHttp\Client as Guzzle;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\Request;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;

/**
 * An open model served by Ollama, asked through Ollama's own chat API: its
 * Anthropic-compatible endpoint ignores the JSON schema, and this one
 * enforces it. Free to call, but slower and less accurate than Claude.
 */
class OllamaClient
{
    // Long enough for a warm 8B model on the shop's machine (measured 4 to 24s),
    // short enough that a Claude timeout followed by this still fits the job's 75s.
    private const TIMEOUT_SECONDS = 25;

    private const CONNECT_TIMEOUT_SECONDS = 3;

    // Reading the whole prompt with nothing cached took 40 to 50s on the shop's machine.
    private const WARM_TIMEOUT_SECONDS = 180;

    // The rules and the shop's knowledge are about 13,000 tokens; Ollama's default context would cut them off.
    private const CONTEXT_TOKENS = 16384;

    private const MAX_ANSWER_TOKENS = 600;

    /**
     * @param  ClientInterface|null  $transporter  the HTTP client to send through; tests pass a fake
     */
    public function __construct(private readonly ?ClientInterface $transporter = null) {}

    public function configured(): bool
    {
        return $this->url() !== '';
    }

    public function model(): string
    {
        return (string) config('services.ollama.model');
    }

    /**
     * @param  array<string, mixed>  $schema  JSON schema the answer must follow
     *
     * @throws AssistantUnavailable
     */
    public function ask(string $system, string $user, array $schema): ModelAnswer
    {
        if (! $this->configured()) {
            throw new AssistantUnavailable('OLLAMA_URL is not set.');
        }

        $payload = $this->chat($system, $user) + ['format' => $schema];
        // A reply of four sentences is far below this; past it the model is
        // rambling and would only run into the timeout.
        $payload['options']['num_predict'] = self::MAX_ANSWER_TOKENS;

        $body = $this->post($payload, self::TIMEOUT_SECONDS);

        if (($body['done_reason'] ?? '') !== 'stop') {
            throw new AssistantUnavailable('Ollama stopped early: '.($body['done_reason'] ?? 'unknown').'.');
        }

        $answer = json_decode((string) ($body['message']['content'] ?? ''), true);

        if (! is_array($answer)) {
            throw new AssistantUnavailable('Ollama returned no JSON answer.');
        }

        return new ModelAnswer(
            $answer,
            'ollama/'.($body['model'] ?? $this->model()),
            (int) ($body['prompt_eval_count'] ?? 0),
            (int) ($body['eval_count'] ?? 0),
            0,
            0,
        );
    }

    /**
     * Loads the model and has it read the system text once, with time to
     * spare, so the next customer's question finds it cached.
     *
     * @throws AssistantUnavailable
     */
    public function warm(string $system): void
    {
        if (! $this->configured()) {
            throw new AssistantUnavailable('OLLAMA_URL is not set.');
        }

        $payload = $this->chat($system, 'Xin chào');
        $payload['options']['num_predict'] = 1;

        $this->post($payload, self::WARM_TIMEOUT_SECONDS);
    }

    /**
     * What every call sends, so the warm-up caches exactly the prompt the answers read.
     *
     * @return array<string, mixed>
     */
    private function chat(string $system, string $user): array
    {
        return [
            'model' => $this->model(),
            'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $user]],
            'stream' => false,
            // Thinking first takes the answer past the timeout and adds nothing to reading looked-up facts.
            'think' => false,
            // Unloading would make the next customer wait for the model to load and read the whole prompt again.
            'keep_alive' => -1,
            'options' => ['num_ctx' => self::CONTEXT_TOKENS, 'temperature' => 0],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     *
     * @throws AssistantUnavailable
     */
    private function post(array $payload, int $timeout): array
    {
        $headers = ['Content-Type' => 'application/json'];
        $key = (string) config('services.ollama.key');

        // Ollama itself checks nothing; a key is for the gate in front of a machine reached over the internet.
        if ($key !== '') {
            $headers['Authorization'] = 'Bearer '.$key;
        }

        $http = $this->transporter ?? new Guzzle([
            'timeout' => $timeout,
            'connect_timeout' => self::CONNECT_TIMEOUT_SECONDS,
        ]);

        try {
            $response = $http->sendRequest(new Request('POST', $this->url().'/api/chat', $headers, (string) json_encode($payload)));
        } catch (ClientExceptionInterface|GuzzleException $e) {
            throw new AssistantUnavailable('Ollama did not answer: '.$e->getMessage(), 0, $e);
        }

        if ($response->getStatusCode() !== 200) {
            throw new AssistantUnavailable('Ollama answered HTTP '.$response->getStatusCode().': '.mb_substr((string) $response->getBody(), 0, 200));
        }

        return (array) json_decode((string) $response->getBody(), true);
    }

    private function url(): string
    {
        return rtrim((string) config('services.ollama.url'), '/');
    }
}
