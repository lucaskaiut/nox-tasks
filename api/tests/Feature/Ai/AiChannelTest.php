<?php

namespace Tests\Feature\Ai;

use App\Modules\Ai\Enums\AiError;
use App\Modules\Ai\Exceptions\AiGatewayException;
use App\Modules\Ai\Gateways\FakeGateway;
use App\Modules\Ai\Models\AiChannel;
use App\Modules\Ai\Services\AiChannelService;
use App\Modules\Tenant\Support\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithWorkspace;
use Tests\TestCase;

class AiChannelTest extends TestCase
{
    use InteractsWithWorkspace;
    use RefreshDatabase;

    private const PAYLOAD = ['name' => 'Principal', 'driver' => 'falso', 'model' => 'modelo-1', 'credential' => 'segredo-do-canal', 'is_active' => true];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpWorkspace();
        // Um segundo provedor entra só pela configuração.
        config(['ai.drivers.falso' => [
            'class' => FakeGateway::class, 'label' => 'Falso', 'models' => ['modelo-1'], 'default_model' => 'modelo-1',
            'credential_label' => 'Chave', 'credential_hint' => '', 'credential_days' => 365,
        ], 'ai.drivers.claude.tenants' => ['outra-empresa']]);
    }

    private function headers(): array
    {
        return ['X-Tenant' => $this->tenant->uuid];
    }

    public function test_credential_is_encrypted_and_never_returned(): void
    {
        Sanctum::actingAs($this->createAdmin($this->tenant));
        $response = $this->postJson('/api/ai-channels', self::PAYLOAD)->assertCreated()->assertJsonPath('data.has_credential', true);
        $id = $response->json('data.id');

        $this->assertStringNotContainsString('segredo-do-canal', $response->getContent().$this->getJson('/api/ai-channels')->getContent());
        $this->assertStringNotContainsString('segredo-do-canal', DB::table('ai_channels')->value('credential'));
        $this->assertStringNotContainsString('segredo-do-canal', (string) json_encode(DB::table('audit_logs')->get()));

        // Sem credencial nova, mantém a atual.
        $this->putJson("/api/ai-channels/{$id}", [...self::PAYLOAD, 'name' => 'Outro', 'credential' => ''])->assertOk();
        app(CurrentTenant::class)->set($this->tenant);
        $this->assertSame('segredo-do-canal', AiChannel::sole()->credential);

        $this->postJson("/api/ai-channels/{$id}/check")->assertOk()->assertJsonPath('data.check_ok', true);
        $this->putJson("/api/ai-channels/{$id}", [...self::PAYLOAD, 'credential' => 'invalida'])->assertJsonPath('data.check_ok', null);
        $this->postJson("/api/ai-channels/{$id}/check")->assertOk()->assertJsonPath('data.check_ok', false);
        $this->deleteJson("/api/ai-channels/{$id}")->assertOk();
    }

    public function test_only_administrators_and_allowed_companies(): void
    {
        Sanctum::actingAs($this->professional);
        $this->getJson('/api/ai-channels')->assertForbidden();
        $this->postJson('/api/ai-channels', self::PAYLOAD)->assertForbidden();

        Sanctum::actingAs($this->createAdmin($this->tenant));
        $this->assertSame(['falso'], array_column($this->getJson('/api/ai-channels/drivers')->json('data'), 'driver'));
        $this->postJson('/api/ai-channels', [...self::PAYLOAD, 'driver' => 'claude'])->assertUnprocessable();

        config(['ai.drivers.claude.tenants' => [$this->tenant->uuid]]);
        $this->postJson('/api/ai-channels', [...self::PAYLOAD, 'driver' => 'claude'])->assertCreated();

        // Mesmo já criado, não roda para quem saiu da lista.
        config(['ai.drivers.claude.tenants' => ['outra-empresa']]);
        app(CurrentTenant::class)->set($this->tenant);
        $this->assertFalse(app(AiChannelService::class)->isUsable(AiChannel::sole()));
    }

    public function test_service_refuses_an_answer_outside_the_schema(): void
    {
        app(CurrentTenant::class)->set($this->tenant);
        $channel = AiChannel::create([...self::PAYLOAD]);
        FakeGateway::reset(['outro' => 1], AiError::LIMIT_REACHED);

        foreach ([AiError::INVALID_RESPONSE, AiError::LIMIT_REACHED] as $expected) {
            try {
                app(AiChannelService::class)->generate($channel, 'x', [], ['type' => 'object', 'properties' => [], 'required' => ['texto']]);
                $this->fail('Deveria falhar.');
            } catch (AiGatewayException $e) {
                $this->assertSame($expected, $e->error);
            }
        }
        $this->assertFalse($channel->refresh()->check_ok);
    }

    public function test_warns_before_the_credential_expires_once_per_mark(): void
    {
        app(CurrentTenant::class)->set($this->tenant);
        $admin = $this->createAdmin($this->tenant);
        AiChannel::create([...self::PAYLOAD, 'credential_user_id' => $admin->id, 'credential_expires_at' => now()->addDays(365)]);
        $count = fn (): int => DB::table('notifications')->where('notifiable_id', $admin->id)->count();

        foreach ([[300, 0], [336, 1], [337, 1], [359, 2], [364, 3], [366, 4], [367, 4]] as [$day, $expected]) {
            Carbon::setTestNow(now()->startOfSecond());
            $this->travelTo(AiChannel::sole()->credential_expires_at->subDays(365 - $day));
            $this->artisan('ai:warn-expiring-credentials')->assertSuccessful();
            app(CurrentTenant::class)->set($this->tenant);
            $this->assertSame($expected, $count(), "dia {$day}");
        }
    }
}
