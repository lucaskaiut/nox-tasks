<?php

namespace App\Modules\Crm\Services;

use App\Modules\Crm\Client\FalowClient;
use App\Modules\Crm\Models\CrmWhatsAppSetting;
use App\Modules\Tenant\Support\CurrentTenant;
use App\Modules\Workspace\Services\WhatsAppInboundTriageService as Falow;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Arr;
use Throwable;

/**
 * Recupera mensagens cujo aviso se perdeu: o Falow não repete um webhook que falhou.
 */
class CrmWhatsAppSyncService
{
    private const HOURS = 24;

    private const MAX_PAGES = 5;

    public function __construct(
        private readonly FalowClient $falow,
        private readonly CrmWhatsAppInboundService $inbound,
        private readonly CurrentTenant $currentTenant,
    ) {}

    public function syncAll(): int
    {
        $recovered = 0;

        CrmWhatsAppSetting::query()->withoutTenancy()->with('tenant')
            ->whereNotNull(['phone_number_id', 'falow_account_id', 'falow_token'])
            ->get()
            ->each(function (CrmWhatsAppSetting $setting) use (&$recovered): void {
                $previous = $this->currentTenant->tenant();
                $this->currentTenant->set($setting->tenant);

                try {
                    $recovered += $this->sync($setting);
                    $setting->update(['checked_at' => now(), 'check_error' => null]);
                } catch (Throwable $e) {
                    $setting->update(['checked_at' => now(), 'check_error' => $this->explain($e)]);
                    report($e);
                } finally {
                    $previous === null ? $this->currentTenant->forget() : $this->currentTenant->set($previous);
                }
            });

        return $recovered;
    }

    private function sync(CrmWhatsAppSetting $setting): int
    {
        $since = CarbonImmutable::now()->subHours(self::HOURS);
        $messages = $this->pages(
            fn (int $page): array => $this->falow->messages($setting->falow_token, $setting->falow_account_id, $page),
            'created_at',
            $since,
        );
        if ($messages === []) {
            return 0;
        }

        $contacts = array_column($this->pages(
            fn (int $page): array => $this->falow->conversations($setting->falow_token, $setting->falow_account_id, $page),
            'last_message_at',
            $since,
        ), null, 'id');

        $recovered = 0;
        $failure = null;
        // Da mais antiga para a mais nova, como aconteceu.
        foreach (array_reverse($messages) as $message) {
            $contact = $contacts[$message['conversation_id'] ?? ''] ?? null;
            if ($contact === null) {
                continue;
            }

            try {
                $recovered += $this->import($setting, $message, $contact) ? 1 : 0;
            } catch (Throwable $e) {
                // Uma mensagem com problema não segura as demais.
                $failure = $e;
            }
        }

        return $failure === null ? $recovered : throw $failure;
    }

    /**
     * @param  array<string, mixed>  $message
     * @param  array<string, mixed>  $contact
     */
    private function import(CrmWhatsAppSetting $setting, array $message, array $contact): bool
    {
        $outbound = ($message['direction'] ?? null) === 'outbound';
        $data = [
            'account' => ['phone_number_id' => $setting->phone_number_id],
            'contact' => ['phone' => $contact['contact_phone'] ?? null, 'name' => $contact['contact_name'] ?? null],
            'message' => [
                'id' => $message['meta_message_id'] ?? (string) $message['id'],
                'internal_id' => $message['id'],
                'direction' => $message['direction'] ?? null,
                'type' => $message['type'] ?? 'text',
                'text' => $this->text($message),
                'status' => $message['status'] ?? null,
                'timestamp' => ($outbound ? $message['sent_at'] ?? null : $message['delivered_at'] ?? null) ?? $message['created_at'] ?? null,
            ],
            'media' => ['transcription' => Arr::get($message, 'media.transcript')],
        ];

        if ($outbound) {
            $known = $this->inbound->handleEvent(Falow::EVENT_MESSAGE_STATUS, $data)['action'] !== 'status_unknown_message';
            if ($known || in_array($message['status'] ?? null, ['pending', 'failed'], true)) {
                return false;
            }
        }

        $action = $this->inbound->handleEvent($outbound ? Falow::EVENT_MESSAGE_ECHO : Falow::EVENT_MESSAGE_RECEIVED, $data)['action'];

        return in_array($action, ['lead_message_stored', 'team_message_stored', 'message_completed'], true);
    }

    /**
     * @param  callable(int): list<array<string, mixed>>  $fetch
     * @return list<array<string, mixed>>
     */
    private function pages(callable $fetch, string $dateField, CarbonImmutable $since): array
    {
        $items = [];

        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            $batch = $fetch($page);
            $recent = array_filter($batch, fn (array $item): bool => filled($item[$dateField] ?? null) && CarbonImmutable::parse($item[$dateField])->gte($since));
            array_push($items, ...array_values($recent));

            if (count($recent) < 100) {
                break;
            }
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function text(array $message): ?string
    {
        $payload = (array) ($message['payload'] ?? []);
        $type = (string) ($message['type'] ?? '');
        $text = match ($type) {
            'text' => Arr::get($payload, 'text.body') ?? Arr::get($payload, 'body'),
            'image', 'document', 'video' => Arr::get($payload, "{$type}.caption"),
            'button' => Arr::get($payload, 'button.text'),
            'interactive' => Arr::get($payload, 'interactive.button_reply.title') ?? Arr::get($payload, 'interactive.list_reply.title'),
            default => null,
        };

        return is_string($text) ? $text : null;
    }

    private function explain(Throwable $e): string
    {
        return match (true) {
            $e instanceof RequestException && in_array($e->response->status(), [401, 403], true) => 'O Falow recusou o token. Confira se ele está ativo e com as permissões de leitura.',
            $e instanceof RequestException => "O Falow respondeu com erro ({$e->response->status()}).",
            $e instanceof ConnectionException => 'Não foi possível falar com o Falow.',
            default => 'Falha ao gravar as mensagens recuperadas.',
        };
    }
}
