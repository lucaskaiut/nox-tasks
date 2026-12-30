<?php

namespace App\Modules\Ai\Services;

use App\Modules\ACL\Enums\Permission;
use App\Modules\Ai\DTOs\AiGatewayHealth;
use App\Modules\Ai\DTOs\AiRequest;
use App\Modules\Ai\DTOs\AiResponse;
use App\Modules\Ai\Enums\AiError;
use App\Modules\Ai\Exceptions\AiGatewayException;
use App\Modules\Ai\Models\AiChannel;
use App\Modules\Ai\Support\SchemaValidator;
use App\Modules\Notification\DTOs\NotificationMessage;
use App\Modules\Notification\Services\NotificationDispatcher;
use App\Modules\User\Models\User;
use Throwable;

/** Porta de entrada para quem usa IA: recebe o canal e devolve a resposta ou um erro do contrato. */
class AiChannelService
{
    public function __construct(
        private readonly AiGatewayRegistry $registry,
        private readonly NotificationDispatcher $dispatcher,
    ) {}

    public function isUsable(?AiChannel $channel): bool
    {
        return $channel !== null && $channel->is_active && filled($channel->credential)
            && isset($this->registry->availableTo($channel->tenant)[$channel->driver]);
    }

    /**
     * @param  array<int, mixed>  $messages
     * @param  array<string, mixed>  $schema
     *
     * @throws AiGatewayException
     */
    public function generate(AiChannel $channel, string $instructions, array $messages, array $schema, int $timeout = 60): AiResponse
    {
        try {
            if (! $this->isUsable($channel)) {
                throw new AiGatewayException(AiError::UNAVAILABLE, 'canal desligado');
            }

            $response = $this->registry->make($channel->driver, $channel->credential)
                ->generate(new AiRequest($instructions, $messages, $schema, $channel->model, $timeout));

            // Vale para todo provedor, mesmo os que já conferem o esquema.
            if (! SchemaValidator::accepts($response->data, $schema)) {
                throw new AiGatewayException(AiError::INVALID_RESPONSE);
            }

            return $response;
        } catch (AiGatewayException $e) {
            if (in_array($e->error, [AiError::INVALID_CREDENTIAL, AiError::LIMIT_REACHED], true)) {
                $channel->recordCheck(new AiGatewayHealth(false, $e->error->label()));
            }

            throw $e;
        } catch (Throwable $e) {
            report($e);

            throw new AiGatewayException(AiError::UNAVAILABLE, previous: $e);
        }
    }

    public function check(AiChannel $channel): AiGatewayHealth
    {
        $health = blank($channel->credential)
            ? new AiGatewayHealth(false, 'Informe a credencial do canal.')
            : $this->registry->make($channel->driver, $channel->credential)->check($channel->model);
        $channel->recordCheck($health);

        return $health;
    }

    /** Avisa quem cadastrou a credencial antes de ela vencer, uma vez por marco. */
    public function warnExpiring(): int
    {
        $marks = collect((array) config('ai.credential_warnings'))->sort()->values();
        $sent = 0;

        AiChannel::query()->withoutTenancy()->with('credentialUser')
            ->where('is_active', true)->whereNotNull('credential_expires_at')
            ->where('credential_expires_at', '<=', now()->addDays((int) $marks->last()))
            ->each(function (AiChannel $channel) use ($marks, &$sent): void {
                $days = (int) ceil(now()->diffInDays($channel->credential_expires_at, false));
                $mark = $days <= 0 ? 0 : $marks->first(fn (int $mark): bool => $days <= $mark);
                if ($mark === null || ($channel->credential_warned_days !== null && $channel->credential_warned_days <= $mark)) {
                    return;
                }

                $user = $channel->credentialUser;
                $recipients = $user instanceof User && ! $user->trashed()
                    ? collect([$user])
                    : User::query()->withoutTenancy()->where('tenant_id', $channel->tenant_id)->get()
                        ->filter(fn (User $user): bool => $user->hasPermission(Permission::AI_MANAGE));

                $this->dispatcher->send($recipients, new NotificationMessage(
                    kind: 'ai_credential_expiring',
                    title: $days <= 0 ? "A credencial do canal {$channel->name} venceu" : "A credencial do canal {$channel->name} vence em {$days} dia(s)",
                    body: 'Gere uma nova e troque em Canais de IA. Sem ela, o SDR para de responder.',
                    actionUrl: config('notifications.frontend_url').'/ai-channels',
                    actionLabel: 'Abrir canais de IA',
                    data: ['channel_id' => $channel->uuid],
                    tenantId: $channel->tenant_id,
                ));
                $channel->update(['credential_warned_days' => $mark]);
                $sent++;
            });

        return $sent;
    }
}
