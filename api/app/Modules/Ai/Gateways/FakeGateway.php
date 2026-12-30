<?php

namespace App\Modules\Ai\Gateways;

use App\Modules\Ai\Contracts\AiGateway;
use App\Modules\Ai\DTOs\AiGatewayHealth;
use App\Modules\Ai\DTOs\AiRequest;
use App\Modules\Ai\DTOs\AiResponse;
use App\Modules\Ai\Enums\AiError;
use App\Modules\Ai\Exceptions\AiGatewayException;

/** Gateway sem provedor, para testes. Não é registrado em config/ai.php. */
final class FakeGateway implements AiGateway
{
    /** @var list<array<string, mixed>|AiError|callable(AiRequest): array<string, mixed>> */
    public static array $replies = [];

    /** @var list<AiRequest> */
    public static array $requests = [];

    public function __construct(#[\SensitiveParameter] private readonly string $credential, array $options = []) {}

    public static function reset(mixed ...$replies): void
    {
        self::$replies = $replies;
        self::$requests = [];
    }

    public function generate(AiRequest $request): AiResponse
    {
        self::$requests[] = $request;
        $reply = array_shift(self::$replies) ?? AiError::UNAVAILABLE;

        if ($this->credential === 'invalida') {
            $reply = AiError::INVALID_CREDENTIAL;
        }
        if ($reply instanceof AiError) {
            throw new AiGatewayException($reply);
        }

        return new AiResponse(is_callable($reply) ? $reply($request) : $reply, $request->model, 100, 20);
    }

    public function check(string $model): AiGatewayHealth
    {
        return $this->credential === 'invalida'
            ? new AiGatewayHealth(false, AiError::INVALID_CREDENTIAL->label())
            : new AiGatewayHealth(true, "Conectado ao modelo {$model}.");
    }
}
