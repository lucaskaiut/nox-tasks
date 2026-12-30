<?php

namespace App\Modules\Ai\DTOs;

final readonly class AiResponse
{
    /**
     * @param  array<string, mixed>  $data  Resposta estruturada, já no formato do esquema.
     */
    public function __construct(
        public array $data,
        public string $model,
        public int $inputTokens = 0,
        public int $outputTokens = 0,
        public string $finishReason = 'completed',
    ) {}
}
