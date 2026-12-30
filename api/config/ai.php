<?php

use App\Modules\Ai\Gateways\Claude\ClaudeGateway;

return [

    /*
     * Gateways de IA: driver => classe e o que a tela precisa saber. Para acrescentar um provedor,
     * crie a classe com o contrato AiGateway e registre aqui. Nada fora do gateway conhece o provedor.
     */
    'drivers' => [
        'claude' => [
            'class' => ClaudeGateway::class,
            'label' => 'Claude (assinatura)',
            'default_model' => 'claude-sonnet-5-6',
            'models' => ['claude-sonnet-5-6', 'claude-opus-5-6', 'claude-haiku-5-5'],
            'credential_label' => 'Token do Claude',
            'credential_hint' => 'Gere no seu computador com o comando "claude setup-token". Use um token só para o SDR.',
            // O token de "claude setup-token" vale 1 ano.
            'credential_days' => 365,
            // A assinatura é da Nox: outras empresas não veem nem usam este canal.
            'tenants' => array_values(array_filter(explode(',', (string) env('AI_CLAUDE_TENANT_UUIDS', (string) env('WHATSAPP_INBOUND_DEFAULT_TENANT_UUID', ''))))),
            'options' => [
                'runner_url' => env('AI_CLAUDE_RUNNER_URL', 'http://claude-runner:8080'),
            ],
        ],
    ],

    /** Avisos antes do vencimento da credencial, em dias. */
    'credential_warnings' => [30, 7, 1],

];
