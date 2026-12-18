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

    // 9Router's OpenAI-compatible Ollama route can take about 40s to prefill
    // the shop's full 16K prompt, even after the model itself has been warmed.
    // Claude's 20s timeout plus this still fits the answer job's 75s budget.
    private const ROUTER_TIMEOUT_SECONDS = 50;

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

        $viaRouter = $this->throughRouter();
        $payload = $this->chat($system, $user);

        if ($viaRouter) {
            $payload['response_format'] = [
                'type' => 'json_schema',
                'json_schema' => ['name' => 'assistant_reply', 'strict' => true, 'schema' => $schema],
            ];
            $payload['max_tokens'] = self::MAX_ANSWER_TOKENS;
        } else {
            $payload['format'] = $schema;
            // A reply of four sentences is far below this; past it the model is
            // rambling and would only run into the timeout.
            $payload['options']['num_predict'] = self::MAX_ANSWER_TOKENS;
        }

        $body = $this->post($payload, $viaRouter ? self::ROUTER_TIMEOUT_SECONDS : self::TIMEOUT_SECONDS, $viaRouter);

        $finishReason = $viaRouter
            ? ($body['choices'][0]['finish_reason'] ?? '')
            : ($body['done_reason'] ?? '');

        if ($finishReason !== 'stop') {
            throw new AssistantUnavailable('Ollama stopped early: '.$finishReason.'.');
        }

        $content = $viaRouter
            ? ($body['choices'][0]['message']['content'] ?? '')
            : ($body['message']['content'] ?? '');

        if ($viaRouter && is_string($content)) {
            // Ollama/9Router may put Qwen's reasoning in the visible content
            // field instead of the OpenAI reasoning_content field. Keep only
            // the answer text before decoding its required JSON payload.
            $content = preg_replace('/<think\b[^>]*>.*?<\/think\s*>/is', '', $content) ?? $content;
        }

        $answer = json_decode((string) $content, true);

        if (! is_array($answer)) {
            throw new AssistantUnavailable('Ollama returned no JSON answer.');
        }

        return new ModelAnswer(
            $answer,
            'ollama/'.($body['model'] ?? $this->model()),
            (int) ($viaRouter ? ($body['usage']['prompt_tokens'] ?? 0) : ($body['prompt_eval_count'] ?? 0)),
            (int) ($viaRouter ? ($body['usage']['completion_tokens'] ?? 0) : ($body['eval_count'] ?? 0)),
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

        $viaRouter = $this->throughRouter();
        $payload = $this->chat($system, 'Xin chào');

        if ($viaRouter) {
            $payload['max_tokens'] = 1;
        } else {
            $payload['options']['num_predict'] = 1;
        }

        $this->post($payload, self::WARM_TIMEOUT_SECONDS, $viaRouter);
    }

    /**
     * What every call sends, so the warm-up caches exactly the prompt the answers read.
     *
     * @return array<string, mixed>
     */
    private function chat(string $system, string $user): array
    {
        $payload = [
            'model' => $this->model(),
            'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $user]],
            'stream' => false,
            'temperature' => 0,
        ];

        if (! $this->throughRouter()) {
            // Thinking first takes the answer past the timeout and adds nothing to reading looked-up facts.
            $payload['think'] = false;
            // Unloading would make the next customer wait for the model to load and read the whole prompt again.
            $payload['keep_alive'] = -1;
            $payload['options'] = ['num_ctx' => self::CONTEXT_TOKENS, 'temperature' => 0];
        } else {
            // 9Router's Ollama model catalog supports the OpenAI "none" effort
            // even when its dashboard only offers Auto/Low/Medium/High.
            $payload['reasoning_effort'] = 'none';
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     *
     * @throws AssistantUnavailable
     */
    private function post(array $payload, int $timeout, bool $viaRouter = false): array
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
            $response = $http->sendRequest(new Request('POST', $this->endpoint($viaRouter), $headers, (string) json_encode($payload)));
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

    private function throughRouter(): bool
    {
        return config('services.ollama.api_mode') === '9router';
    }

    private function endpoint(bool $viaRouter): string
    {
        if (! $viaRouter) {
            return $this->url().'/api/chat';
        }

        $url = $this->url();

        return (str_ends_with($url, '/v1') ? $url : $url.'/v1').'/chat/completions';
    }
}
