<?php

namespace App\Modules\Crm\Http\Controllers;

use App\Modules\Crm\Http\Resources\CrmWhatsAppMessageResource;
use App\Modules\Crm\Models\CrmLead;
use App\Modules\Crm\Models\CrmWhatsAppSetting;
use App\Modules\Shared\Http\Controllers\ApiController;
use App\Modules\User\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CrmWhatsAppController extends ApiController
{
    /** As últimas 200 mensagens, da mais antiga para a mais nova. */
    public function messages(CrmLead $lead): JsonResponse
    {
        $messages = $lead->whatsappMessages()->orderByDesc('occurred_at')->orderByDesc('id')->limit(200)->get()->reverse()->values();

        return $this->success(CrmWhatsAppMessageResource::collection($messages));
    }

    public function settings(): JsonResponse
    {
        return $this->success($this->present(CrmWhatsAppSetting::query()->with('notifyUser')->first()));
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'phone_number_id' => ['nullable', 'string', 'regex:/^\d{5,64}$/'],
            'falow_account_id' => ['nullable', 'uuid'],
            // Ausente ou vazio mantém o token atual.
            'falow_token' => ['nullable', 'string', 'max:500'],
            'remove_falow_token' => ['sometimes', 'boolean'],
            'notify_user_id' => ['nullable', 'uuid'],
        ]);

        $notifyUserId = null;
        if (! empty($validated['notify_user_id'])) {
            $notifyUserId = User::query()->where('uuid', $validated['notify_user_id'])->value('id')
                ?? throw ValidationException::withMessages(['notify_user_id' => ['Pessoa não encontrada.']]);
        }

        $setting = CrmWhatsAppSetting::query()->firstOrNew();
        $setting->fill([
            'phone_number_id' => $validated['phone_number_id'] ?? null,
            'falow_account_id' => $validated['falow_account_id'] ?? null,
            'notify_user_id' => $notifyUserId,
        ]);

        if ($setting->isDirty('phone_number_id')) {
            $setting->active_since = $setting->phone_number_id !== null ? now()->subDay() : null;
        }
        if (! empty($validated['falow_token'])) {
            $setting->falow_token = $validated['falow_token'];
        } elseif ($validated['remove_falow_token'] ?? false) {
            $setting->falow_token = null;
        }
        if ($setting->isDirty(['falow_token', 'falow_account_id'])) {
            $setting->fill(['checked_at' => null, 'check_error' => null]);
        }
        $setting->save();

        return $this->success($this->present($setting->load('notifyUser')), 'WhatsApp do CRM salvo.');
    }

    /**
     * O token nunca volta para a tela.
     *
     * @return array<string, mixed>
     */
    private function present(?CrmWhatsAppSetting $setting): array
    {
        return [
            'phone_number_id' => $setting?->phone_number_id,
            'falow_account_id' => $setting?->falow_account_id,
            'has_falow_token' => filled($setting?->falow_token),
            'notify_user_id' => $setting?->notifyUser?->uuid,
            'checked_at' => $setting?->checked_at?->toIso8601String(),
            'check_error' => $setting?->check_error,
        ];
    }
}
