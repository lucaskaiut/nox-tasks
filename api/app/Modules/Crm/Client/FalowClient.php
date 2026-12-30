<?php

namespace App\Modules\Crm\Client;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/** API do Falow, com o token de cada empresa. */
final class FalowClient
{
    /**
     * Da mais nova para a mais antiga.
     *
     * @return list<array<string, mixed>>
     */
    public function messages(string $token, string $accountId, int $page = 1): array
    {
        return $this->get($token, '/whatsapp/messages', ['account_id' => $accountId, 'per_page' => 100, 'page' => $page]);
    }

    /**
     * Da mais recente para a mais antiga.
     *
     * @return list<array<string, mixed>>
     */
    public function conversations(string $token, string $accountId, int $page = 1): array
    {
        return $this->get($token, '/whatsapp/conversations', ['account_id' => $accountId, 'per_page' => 100, 'page' => $page]);
    }

    /**
     * Põe a mensagem na fila de envio do Falow. A entrega chega depois, pelo webhook.
     *
     * @return array{id: int|string, meta_message_id?: ?string}
     */
    public function send(string $token, string $accountId, string $to, string $text): array
    {
        return $this->request($token)
            ->post('/whatsapp/messages/send', ['account_id' => $accountId, 'to' => $to, 'text' => $text])
            ->throw()
            ->json('data');
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<array<string, mixed>>
     */
    private function get(string $token, string $path, array $query): array
    {
        return array_values((array) $this->request($token)->get($path, $query)->throw()->json('data'));
    }

    private function request(string $token): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('services.falow.base_url'), '/'))
            ->withToken($token)
            ->acceptJson()
            ->withoutRedirecting()
            ->connectTimeout(10)
            ->timeout((int) config('services.falow.timeout'));
    }
}
