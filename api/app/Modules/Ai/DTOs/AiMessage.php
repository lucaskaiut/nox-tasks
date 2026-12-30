<?php

namespace App\Modules\Ai\DTOs;

/** Mensagem da conversa. O autor é livre: cada gateway decide como apresentá-lo ao modelo. */
final readonly class AiMessage
{
    public function __construct(
        public string $author,
        public string $text,
    ) {}
}
