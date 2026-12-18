<?php

namespace App\Services\Assistant;

/**
 * What the model answered, and what the call cost in tokens, so each reply
 * can keep a trace of how it was made.
 */
final class ModelAnswer
{
    /**
     * @param  array<string, mixed>  $data  the JSON answer, in the shape of the schema asked for
     * @param  string|null  $fallbackReason  why the chosen model did not answer, when a fallback did
     */
    public function __construct(
        public readonly array $data,
        public readonly string $model,
        public readonly int $inputTokens,
        public readonly int $outputTokens,
        public readonly int $cacheReadTokens,
        public readonly int $cacheWriteTokens,
        public readonly ?string $fallbackReason = null,
    ) {}

    public function asFallbackFor(string $reason): self
    {
        return new self($this->data, $this->model, $this->inputTokens, $this->outputTokens, $this->cacheReadTokens, $this->cacheWriteTokens, $reason);
    }
}
