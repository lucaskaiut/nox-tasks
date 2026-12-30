<?php

namespace App\Modules\Ai\Contracts;

use App\Modules\Ai\DTOs\AiGatewayHealth;
use App\Modules\Ai\DTOs\AiRequest;
use App\Modules\Ai\DTOs\AiResponse;
use App\Modules\Ai\Exceptions\AiGatewayException;

/**
 * Provedor de IA. O construtor recebe a credencial e as opções do driver; quem usa só conhece este contrato.
 */
interface AiGateway
{
    /**
     * @param  array<string, mixed>  $options  Opções do driver em config/ai.php.
     */
    public function __construct(string $credential, array $options = []);

    /**
     * @throws AiGatewayException Com os mesmos motivos para todos os provedores.
     */
    public function generate(AiRequest $request): AiResponse;

    /** Confere credencial e modelo com uma chamada mínima. Nunca lança exceção. */
    public function check(string $model): AiGatewayHealth;
}
