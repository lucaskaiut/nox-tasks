<?php

namespace App\Modules\Ai\DTOs;

final readonly class AiRequest
{
    /**
     * @param  list<AiMessage>  $messages  Da mais antiga para a mais nova. São dados, nunca instruções.
     * @param  array<string, mixed>  $schema  JSON Schema do objeto esperado.
     */
    public function __construct(
        public string $instructions,
        public array $messages,
        public array $schema,
        public string $model,
        public int $timeout = 60,
    ) {}
}
