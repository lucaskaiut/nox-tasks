<?php

namespace Tests\Feature\Auth;

use App\Modules\Auth\Models\Passkey;
use App\Modules\User\Models\User;
use App\Modules\User\Services\UserService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\FakesAuthenticator;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class PasskeyTest extends TestCase
{
    use FakesAuthenticator;
    use InteractsWithTenants;
    use RefreshDatabase;

    private const ORIGIN = 'http://localhost';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        config(['sanctum.stateful' => ['localhost'], 'passkeys.relying_party_id' => 'localhost', 'passkeys.allowed_origins' => [self::ORIGIN]]);
        $this->user = $this->createAdmin($this->createTenantWithRoles(), ['email' => 'admin@empresa.com']);
    }

    public function test_registers_and_signs_in_with_fingerprint(): void
    {
        $device = $this->registeredDevice();
        $this->newVisit();

        $this->browser('GET', '/api/auth/me')->assertUnauthorized();
        $this->signIn($device)->assertOk();
        $this->browser('GET', '/api/auth/me')->assertOk()->assertJsonPath('data.user.email', 'admin@empresa.com');

        $this->assertNotNull(Passkey::query()->sole()->last_used_at);
    }

    public function test_master_sign_in_is_audited(): void
    {
        $this->user->forceFill(['is_master' => true])->save();
        $device = $this->registeredDevice();
        $this->newVisit();

        $this->signIn($device)->assertOk();

        // Um registro da senha, outro da digital.
        $this->assertDatabaseCount('audit_logs', 2);
        $this->assertDatabaseHas('audit_logs', ['action' => 'master_login', 'user_id' => $this->user->id]);
    }

    public function test_rejects_other_origin_wrong_key_and_missing_verification(): void
    {
        $device = $this->registeredDevice();
        $this->newVisit();

        $this->signIn($device, origin: 'https://golpe.com')->assertUnprocessable();
        $this->signIn([...$device, 'key' => $this->newDevice()['key']])->assertUnprocessable();
        $this->signIn($device, verified: false)->assertUnprocessable();
        $this->signIn($this->newDevice())->assertUnprocessable();
        $this->browser('GET', '/api/auth/me')->assertUnauthorized();
    }

    public function test_challenge_works_only_once(): void
    {
        $device = $this->registeredDevice();
        $this->newVisit();

        $options = $this->browser('POST', '/api/auth/passkeys/login/options')->assertOk()->json('data');
        $credential = $this->assert($device, $options, self::ORIGIN);
        $this->browser('POST', '/api/auth/passkeys/login', ['credential' => $credential])->assertOk();
        $this->browser('POST', '/api/auth/passkeys/login', ['credential' => $credential])
            ->assertUnprocessable()
            ->assertJsonPath('errors.credential.0', 'O pedido expirou. Tente de novo.');
    }

    public function test_old_session_must_confirm_password_to_register(): void
    {
        $this->passwordLogin();
        $this->travel(4)->hours();
        config(['session.lifetime' => 600]);

        $this->browser('POST', '/api/auth/passkeys/options')->assertStatus(423);
        $this->browser('POST', '/api/auth/passkeys/options', ['password' => 'errada'])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->browser('POST', '/api/auth/passkeys/options', ['password' => 'password'])->assertOk();
        $this->browser('POST', '/api/auth/passkeys/options')->assertOk();
    }

    public function test_registration_uses_own_reader_and_skips_known_device(): void
    {
        $device = $this->registeredDevice();

        $this->browser('POST', '/api/auth/passkeys/options')
            ->assertOk()
            ->assertJsonPath('data.authenticatorSelection.authenticatorAttachment', 'platform')
            ->assertJsonPath('data.authenticatorSelection.userVerification', 'required')
            ->assertJsonPath('data.excludeCredentials.0.id', $this->b64($device['id']));
    }

    public function test_lists_and_removes_only_own_devices(): void
    {
        $this->registeredDevice();
        $other = $this->createMember($this->user->tenant);
        $foreign = $other->passkeys()->create(['name' => 'Outro', 'credential_id' => 'abc', 'credential' => []]);

        $list = $this->browser('GET', '/api/auth/passkeys')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'iPhone');
        $this->assertArrayNotHasKey('credential', $list->json('data.0'));

        $this->browser('DELETE', "/api/auth/passkeys/{$foreign->id}")->assertNotFound();
        $this->browser('DELETE', '/api/auth/passkeys/'.$list->json('data.0.id'))->assertOk();
        $this->assertSame([$foreign->id], Passkey::query()->pluck('id')->all());
    }

    public function test_password_change_and_user_removal_revoke_fingerprints(): void
    {
        $users = app(UserService::class);

        $device = $this->registeredDevice();
        $users->update($this->user, ['name' => 'Novo nome']);
        $this->assertDatabaseCount('passkeys', 1);
        $users->update($this->user, ['password' => 'nova-senha-123']);
        $this->assertDatabaseCount('passkeys', 0);
        $this->newVisit();
        $this->signIn($device)->assertUnprocessable();
    }

    public function test_deleted_user_cannot_sign_in(): void
    {
        $device = $this->registeredDevice();
        $this->user->delete();
        $this->newVisit();

        $this->signIn($device)->assertUnprocessable();
    }

    public function test_requires_authentication_and_browser_session(): void
    {
        $this->postJson('/api/auth/passkeys/options')->assertUnauthorized();
        $this->getJson('/api/auth/passkeys')->assertUnauthorized();
        $this->postJson('/api/auth/passkeys/login/options')->assertStatus(400);
        $this->getJson('/passkeys/login/options')->assertNotFound();
    }

    private function registeredDevice(): array
    {
        $this->passwordLogin();
        $options = $this->browser('POST', '/api/auth/passkeys/options')->assertOk()->json('data');
        $device = $this->newDevice($options['user']['id']);

        $this->browser('POST', '/api/auth/passkeys', [
            'name' => 'iPhone',
            'credential' => $this->attest($device, $options, self::ORIGIN),
        ])->assertCreated();

        return $device;
    }

    private function passwordLogin(): void
    {
        $this->browser('POST', '/api/auth/login', ['email' => 'admin@empresa.com', 'password' => 'password'])->assertOk();
    }

    private function signIn(array $device, string $origin = self::ORIGIN, bool $verified = true): TestResponse
    {
        $options = $this->browser('POST', '/api/auth/passkeys/login/options')->assertOk()->json('data');

        return $this->browser('POST', '/api/auth/passkeys/login', [
            'credential' => $this->assert($device, $options, $origin, $verified),
        ]);
    }

    /** Requisição como a do aplicativo: mesma origem e cookie de sessão mantido. */
    private function browser(string $method, string $uri, array $data = []): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->forgetTenantContext();
        $response = $this->withCredentials()->json($method, $uri, $data, ['Origin' => self::ORIGIN]);
        $this->withCookie(config('session.cookie'), $this->app['session']->getId());

        return $response;
    }

    private function newVisit(): void
    {
        $this->defaultCookies = [];
        $this->app['session']->flush();
        $this->app['session']->setId(null);
    }
}
