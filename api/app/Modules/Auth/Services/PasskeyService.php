<?php

namespace App\Modules\Auth\Services;

use App\Modules\Auth\Actions\GeneratePlatformRegistrationOptions;
use App\Modules\Auth\DTOs\AuthenticatedUser;
use App\Modules\Auth\Models\Passkey;
use App\Modules\User\Models\User;
use Illuminate\Contracts\Session\Session;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Passkeys\Actions\GenerateVerificationOptions;
use Laravel\Passkeys\Actions\StorePasskey;
use Laravel\Passkeys\Actions\VerifyPasskey;
use Laravel\Passkeys\Exceptions\InvalidPasskeyException;
use Laravel\Passkeys\Support\WebAuthn;
use Throwable;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialRequestOptions;

/**
 * Entrada com digital/rosto. O desafio fica na sessão e vale para uma tentativa.
 */
class PasskeyService
{
    private const REGISTRATION_KEY = 'passkey.registration_options';

    private const LOGIN_KEY = 'passkey.login_options';

    public function __construct(
        private readonly AuthService $auth,
        private readonly GeneratePlatformRegistrationOptions $registrationOptions,
        private readonly GenerateVerificationOptions $loginOptions,
        private readonly StorePasskey $store,
        private readonly VerifyPasskey $verify,
    ) {}

    /**
     * @return Collection<int, Passkey>
     */
    public function list(User $user): Collection
    {
        return $user->passkeys()->latest('id')->get();
    }

    /**
     * Uma sessão esquecida aberta não pode virar acesso permanente: depois de
     * algum tempo do login, ativar a digital pede a senha de novo.
     */
    public function needsPassword(Session $session): bool
    {
        $confirmedAt = (int) $session->get('auth.password_confirmed_at', 0);

        return now()->getTimestamp() - $confirmedAt > (int) config('auth.password_timeout', 10800);
    }

    /**
     * @throws ValidationException
     */
    public function confirmPassword(User $user, Session $session, string $password): void
    {
        if (! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages(['password' => ['Senha incorreta.']]);
        }

        $session->put('auth.password_confirmed_at', now()->getTimestamp());
    }

    /**
     * @return array<string, mixed>
     */
    public function startRegistration(User $user, Session $session): array
    {
        $options = ($this->registrationOptions)($user);
        $session->put(self::REGISTRATION_KEY, WebAuthn::toJson($options));

        return WebAuthn::toBrowserArray($options);
    }

    /**
     * @param  array<string, mixed>  $credential
     *
     * @throws ValidationException
     */
    public function register(User $user, Session $session, string $name, array $credential): Passkey
    {
        $options = $this->pullOptions($session, self::REGISTRATION_KEY, PublicKeyCredentialCreationOptions::class);

        try {
            /** @var Passkey */
            return ($this->store)($user, $name, $this->parse($credential), $options);
        } catch (InvalidPasskeyException) {
            $this->fail('Não foi possível ativar neste aparelho. Tente de novo.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function startLogin(Session $session): array
    {
        $options = ($this->loginOptions)();
        $session->put(self::LOGIN_KEY, WebAuthn::toJson($options));

        return WebAuthn::toBrowserArray($options);
    }

    /**
     * @param  array<string, mixed>  $credential
     *
     * @throws ValidationException
     */
    public function login(Session $session, array $credential): AuthenticatedUser
    {
        $options = $this->pullOptions($session, self::LOGIN_KEY, PublicKeyCredentialRequestOptions::class);
        $parsed = $this->parse($credential);

        try {
            // Usuário excluído: a relação vem vazia e a passkey não vale mais.
            if ($this->verify->getPasskey($parsed)->user === null) {
                $this->fail('Esta digital não está mais ativada. Entre com e-mail e senha.');
            }

            /** @var User $user */
            $user = ($this->verify)($parsed, $options)->user;
        } catch (InvalidPasskeyException) {
            $this->fail('Não reconhecemos esta digital. Entre com e-mail e senha e ative de novo.');
        }

        return $this->auth->signIn($user);
    }

    public function delete(User $user, int $id): bool
    {
        return $user->passkeys()->whereKey($id)->delete() > 0;
    }

    /**
     * @template T of object
     *
     * @param  class-string<T>  $class
     * @return T
     */
    private function pullOptions(Session $session, string $key, string $class): object
    {
        $serialized = $session->pull($key);

        if (! is_string($serialized)) {
            $this->fail('O pedido expirou. Tente de novo.');
        }

        return WebAuthn::fromJson($serialized, $class);
    }

    /**
     * @param  array<string, mixed>  $credential
     */
    private function parse(array $credential): PublicKeyCredential
    {
        try {
            return WebAuthn::fromJson(json_encode($credential, JSON_THROW_ON_ERROR), PublicKeyCredential::class);
        } catch (Throwable) {
            $this->fail('Resposta inválida do aparelho. Tente de novo.');
        }
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['credential' => [$message]]);
    }
}
