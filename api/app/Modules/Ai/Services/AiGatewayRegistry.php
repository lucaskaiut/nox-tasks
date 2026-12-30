<?php

namespace App\Modules\Ai\Services;

use App\Modules\Ai\Contracts\AiGateway;
use App\Modules\Tenant\Models\Tenant;
use InvalidArgumentException;

/** Liga o nome do driver à classe do gateway, conforme config/ai.php. */
class AiGatewayRegistry
{
    public function make(string $driver, string $credential): AiGateway
    {
        $config = $this->config($driver);

        return app()->makeWith($config['class'], ['credential' => $credential, 'options' => $config['options'] ?? []]);
    }

    /**
     * Drivers que a empresa pode usar.
     *
     * @return array<string, array<string, mixed>>
     */
    public function availableTo(Tenant $tenant): array
    {
        return array_filter(
            (array) config('ai.drivers'),
            fn (array $config): bool => ! isset($config['tenants']) || in_array($tenant->uuid, $config['tenants'], true),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function config(string $driver): array
    {
        return config('ai.drivers')[$driver] ?? throw new InvalidArgumentException("Driver de IA desconhecido [{$driver}].");
    }
}
