<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Modules\Auth\Http\Requests\PasskeyRequest;
use App\Modules\Auth\Models\Passkey;
use App\Modules\Auth\Services\PasskeyService;
use App\Modules\Shared\Http\Controllers\ApiController;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Entrada com digital/rosto: cada pessoa cuida só dos próprios aparelhos.
 */
class PasskeyController extends ApiController
{
    public function __construct(private readonly PasskeyService $service) {}

    public function index(Request $request): JsonResponse
    {
        return $this->success($this->service->list($request->user())->map($this->payload(...))->values());
    }

    public function registrationOptions(Request $request): JsonResponse
    {
        $data = $request->validate(['password' => ['nullable', 'string']]);
        $session = $this->session($request);

        if (filled($data['password'] ?? null)) {
            $this->service->confirmPassword($request->user(), $session, $data['password']);
        }

        abort_if($this->service->needsPassword($session), 423, 'Confirme sua senha para continuar.');

        return $this->success($this->service->startRegistration($request->user(), $session));
    }

    public function store(PasskeyRequest $request): JsonResponse
    {
        $passkey = $this->service->register(
            $request->user(),
            $this->session($request),
            $request->validated('name') ?? 'Aparelho',
            $request->credential(),
        );

        return $this->created($this->payload($passkey), 'Entrada com digital ativada.');
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        abort_unless($this->service->delete($request->user(), $id), 404, 'Recurso não encontrado.');

        return $this->success(null, 'Aparelho removido.');
    }

    public function loginOptions(Request $request): JsonResponse
    {
        return $this->success($this->service->startLogin($this->session($request)));
    }

    public function login(PasskeyRequest $request): JsonResponse
    {
        $this->service->login($this->session($request), $request->credential());

        // Os dados da conta vêm de /auth/me, como no login com senha.
        return $this->success(null, 'Login realizado com sucesso.');
    }

    private function session(Request $request): Session
    {
        abort_unless($request->hasSession(), 400, 'Disponível apenas no aplicativo.');

        return $request->session();
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Passkey $passkey): array
    {
        return [
            'id' => $passkey->getKey(),
            'name' => $passkey->name,
            'credential_id' => $passkey->credential_id,
            'last_used_at' => $passkey->last_used_at?->toIso8601String(),
            'created_at' => $passkey->created_at?->toIso8601String(),
        ];
    }
}
