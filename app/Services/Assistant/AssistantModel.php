<?php

namespace App\Services\Assistant;

use App\Services\ShopSettings;

/**
 * The model that answers: the one chosen in the settings, Claude or Ollama.
 * When Claude fails and Ollama is set up, Ollama answers instead, so a
 * revoked key or an outage does not leave customers with the busy notice.
 */
class AssistantModel
{
    public const VIA_ANTHROPIC = 'anthropic';

    public const VIA_GATEWAY = 'gateway';

    public const VIA_OLLAMA = 'ollama';

    public const VIA_NONE = 'none';

    public function __construct(
        private readonly ShopSettings $settings,
        private readonly ClaudeClient $claude,
        private readonly OllamaClient $ollama,
    ) {}

    /**
     * @param  array<string, mixed>  $schema  JSON schema the answer must follow
     * @param  int  $retries  how often a failed Claude call is tried again; 0 when nobody waits on it
     * @param  string|null  $model  exactly this model, with no fallback: the eval measures one model at a time
     * @param  string  $ollamaRules  spelled out for the smaller open model only, so Claude's prompt and measured score stay as they are
     *
     * @throws AssistantUnavailable
     */
    public function ask(string $system, string $user, array $schema, int $retries = 1, ?string $model = null, string $ollamaRules = ''): ModelAnswer
    {
        $chosen = $model ?? $this->settings->assistantModel();
        $ollamaSystem = self::forOllama($system, $ollamaRules);

        if ($chosen === ShopSettings::OLLAMA) {
            return $this->ollama->ask($ollamaSystem, $user, $schema);
        }

        $fallback = $model === null && $this->ollama->configured();

        // No key is how a shop runs on Ollama alone, not a failure worth a report on every question.
        if ($fallback && ! $this->claude->configured()) {
            return $this->fallBack($ollamaSystem, $user, $schema, new AssistantUnavailable(ClaudeClient::NO_KEY));
        }

        try {
            // With a fallback waiting, one Claude try is enough: a retry after a
            // timeout would leave Ollama too little of the widget's wait.
            return $this->claude->ask($system, $user, $schema, $fallback ? 0 : $retries, $chosen);
        } catch (AssistantUnavailable $e) {
            if (! $fallback) {
                throw $e;
            }

            report($e);

            return $this->fallBack($ollamaSystem, $user, $schema, $e);
        }
    }

    /**
     * @param  array<string, mixed>  $schema
     *
     * @throws AssistantUnavailable
     */
    private function fallBack(string $system, string $user, array $schema, AssistantUnavailable $claudeFailure): ModelAnswer
    {
        try {
            return $this->ollama->ask($system, $user, $schema)->asFallbackFor($claudeFailure->getMessage());
        } catch (AssistantUnavailable $e) {
            // Both reasons, so staff reading the trace see why Claude failed too.
            throw new AssistantUnavailable($claudeFailure->getMessage().' Ollama: '.$e->getMessage(), 0, $e);
        }
    }

    /**
     * @throws AssistantUnavailable
     */
    public function warmOllama(string $system, string $ollamaRules = ''): void
    {
        $this->ollama->warm(self::forOllama($system, $ollamaRules));
    }

    private static function forOllama(string $system, string $ollamaRules): string
    {
        return $ollamaRules === '' ? $system : $ollamaRules."\n\n".$system;
    }

    /**
     * Where a customer's question goes now, as ask() would send it.
     */
    public function route(): string
    {
        if ($this->settings->assistantModel() === ShopSettings::OLLAMA || ! $this->claude->configured()) {
            return $this->ollama->configured() ? self::VIA_OLLAMA : self::VIA_NONE;
        }

        return $this->claude->gatewayHost() === null ? self::VIA_ANTHROPIC : self::VIA_GATEWAY;
    }

    public function claudeModel(): string
    {
        return $this->claude->modelFor();
    }

    public function gatewayHost(): ?string
    {
        return $this->claude->gatewayHost();
    }

    public function ollamaReady(): bool
    {
        return $this->ollama->configured();
    }

    public function ollamaModel(): string
    {
        return $this->ollama->model();
    }
}
