<?php

namespace App\Modules\Ai\DTOs;

final readonly class AiGatewayHealth
{
    public function __construct(
        public bool $ok,
        public string $message,
    ) {}
}
