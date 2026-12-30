<?php

namespace Tests\Feature\Crm;

use App\Modules\Crm\Models\CrmLead;
use App\Modules\Crm\Models\CrmLeadActivity;
use App\Modules\Crm\Models\CrmPipelineStage;
use App\Modules\Crm\Models\CrmWhatsAppMessage;
use App\Modules\Crm\Models\CrmWhatsAppSetting;
use App\Modules\Tenant\Support\CurrentTenant;
use App\Modules\User\Models\User;
use App\Modules\Workspace\Enums\ColumnKind;
use App\Modules\Workspace\Models\Board;
use App\Modules\Workspace\Models\BoardColumn;
use App\Modules\Workspace\Models\Task;
use App\Modules\Workspace\Models\WhatsAppTriageThread;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithWorkspace;
use Tests\TestCase;

class CrmWhatsAppTest extends TestCase
{
    use InteractsWithWorkspace;
    use RefreshDatabase;

    private const SECRET = 'segredo';

    private const SALES = '1583961254793409';

    private const SUPPORT = '858190507384371';

    private const ACCOUNT = '87bb42cf-55c3-42ff-938e-777670b5c3d9';

    private User $admin;

    /** @var array<string, int> */
    private array $stages = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpWorkspace();
        Carbon::setTestNow('2026-12-30 12:00:00');
        config(['services.whatsapp_inbound.secret' => self::SECRET, 'services.whatsapp_inbound.default_tenant_uuid' => $this->tenant->uuid]);

        app(CurrentTenant::class)->set($this->tenant);
        $this->admin = $this->createAdmin($this->tenant);
        foreach ([['Novo', 'open'], ['Contatado', 'open'], ['Respondeu', 'open'], ['Proposta enviada', 'open'], ['Ganho', 'won'], ['Perdido', 'lost']] as $i => [$name, $outcome]) {
            $this->stages[$name] = CrmPipelineStage::create(['name' => $name, 'outcome' => $outcome, 'position' => $i + 1])->id;
        }
        CrmWhatsAppSetting::create([
            'phone_number_id' => self::SALES,
            'falow_account_id' => self::ACCOUNT,
            'falow_token' => 'api_token',
            'notify_user_id' => $this->admin->id,
            'active_since' => now()->subDay(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $message
     * @param  array<string, mixed>  $extra
     */
    private function event(string $event, array $message = [], string $phone = '554399990000', string $number = self::SALES, array $extra = []): TestResponse
    {
        $body = json_encode(['event' => "whatsapp.{$event}", 'data' => [
            'account' => ['phone_number_id' => $number],
            'contact' => ['phone' => $phone, 'name' => 'Fulano'],
            'message' => ['id' => 'wamid.1', 'internal_id' => 10, 'type' => 'text', 'text' => 'Oi', 'timestamp' => now()->toIso8601String(), ...$message],
            ...$extra,
        ]]);

        $response = $this->call('POST', '/api/integrations/whatsapp/events', server: [
            'HTTP_X-Webhook-Signature' => 'sha256='.hash_hmac('sha256', $body, self::SECRET),
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ], content: $body);
        app(CurrentTenant::class)->set($this->tenant);

        return $response->assertOk();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function lead(array $data = [], string $stage = 'Novo'): CrmLead
    {
        return CrmLead::create([
            'name' => 'Solar Teste', 'phone' => '(43) 99999-0000', 'source' => CrmLead::SOURCE_WHATSAPP_PROSPECTING,
            'stage_id' => $this->stages[$stage], 'status' => CrmPipelineStage::find($this->stages[$stage])->outcome, ...$data,
        ]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function phoneFormats(): array
    {
        return [
            'com 55 e nono dígito' => ['5543999990000'],
            'com 55, sem nono dígito' => ['554399990000'],
            'sem 55, com nono dígito' => ['43999990000'],
            'sem 55 e sem nono dígito' => ['4399990000'],
        ];
    }

    #[DataProvider('phoneFormats')]
    public function test_message_sent_from_the_app_marks_the_right_lead_once(string $phone): void
    {
        $lead = $this->lead();
        $other = $this->lead(['phone' => '(43) 98888-0000']);

        $this->event('message.echo', phone: $phone)->assertJsonPath('data.action', 'team_message_stored')->assertJsonPath('data.lead_id', $lead->uuid);
        $sentAt = $lead->refresh()->whatsapp_sent_at;
        Carbon::setTestNow(now()->addMinutes(5));
        $this->event('message.echo', phone: $phone)->assertJsonPath('meta.idempotent', true);
        $this->event('message.echo', ['id' => 'wamid.2', 'internal_id' => 11], $phone);

        $lead->refresh();
        $this->assertEquals($sentAt, $lead->whatsapp_sent_at);
        $this->assertSame($this->stages['Contatado'], $lead->stage_id);
        $this->assertSame(1, CrmLeadActivity::where('body', 'Primeira mensagem enviada pelo WhatsApp.')->count());
        $this->assertSame(2, $lead->whatsappMessages()->count());
        $this->assertNull($other->refresh()->whatsapp_sent_at);
        $this->assertSame(2, CrmLead::count());
    }

    public function test_reply_moves_the_lead_without_creating_a_triage_card(): void
    {
        $lead = $this->lead(['whatsapp_sent_at' => now()->subHour()], 'Contatado');
        $cards = Task::count();

        $this->event('message.received')->assertJsonPath('data.action', 'lead_message_stored');
        $this->event('message.received');
        $this->event('message.received', ['id' => 'wamid.2', 'internal_id' => 11, 'text' => 'Quanto custa?']);

        $this->assertSame($this->stages['Respondeu'], $lead->refresh()->stage_id);
        $this->assertSame(['Oi', 'Quanto custa?'], $lead->whatsappMessages()->orderBy('id')->pluck('body')->all());
        $this->assertSame($cards, Task::count());
        $this->assertSame(0, WhatsAppTriageThread::count());
        // Um aviso só para mensagens seguidas.
        $this->assertSame(1, DB::table('notifications')->where('notifiable_id', $this->admin->id)->count());

        Carbon::setTestNow(now()->addHours(3));
        $this->event('message.received', ['id' => 'wamid.3', 'internal_id' => 12]);
        $this->assertSame(2, DB::table('notifications')->where('notifiable_id', $this->admin->id)->count());
    }

    public function test_reply_never_moves_the_lead_backwards(): void
    {
        foreach (['Proposta enviada', 'Ganho', 'Perdido'] as $i => $stage) {
            $lead = $this->lead(['phone' => "(43) 9777{$i}-0000"], $stage);
            $this->event('message.received', ['id' => "wamid.{$stage}", 'internal_id' => 100 + $i], "55439777{$i}0000");
            $this->assertSame($this->stages[$stage], $lead->refresh()->stage_id);
            $this->assertSame(1, $lead->whatsappMessages()->count());
        }
    }

    public function test_whoever_writes_becomes_a_lead_and_team_answer_is_not_a_first_contact(): void
    {
        $this->event('message.received', phone: '5541988887777');
        $lead = CrmLead::sole();

        $this->assertSame(['Fulano', 'whatsapp', $this->stages['Respondeu'], '41988887777'], [$lead->name, $lead->source, $lead->stage_id, $lead->phone_key]);

        Carbon::setTestNow(now()->addMinute());
        $this->event('message.echo', ['id' => 'wamid.2', 'internal_id' => 11], '5541988887777');
        $this->assertNull($lead->refresh()->whatsapp_sent_at);
        $this->assertSame($this->stages['Respondeu'], $lead->stage_id);

        // Telefone de fora do Brasil também não se perde nem se repete.
        $this->event('message.received', ['id' => 'wamid.3', 'internal_id' => 12], '14155550100');
        $this->event('message.received', ['id' => 'wamid.4', 'internal_id' => 13], '14155550100');
        $this->assertSame(2, CrmLead::where('phone', '+14155550100')->sole()->whatsappMessages()->count());
    }

    public function test_removed_lead_comes_back_instead_of_being_duplicated(): void
    {
        $lead = $this->lead(stage: 'Contatado');
        $lead->delete();

        $this->event('message.received');

        $this->assertFalse($lead->refresh()->trashed());
        $this->assertSame(1, CrmLead::withTrashed()->count());
    }

    public function test_late_echo_still_marks_the_lead_as_sent(): void
    {
        $lead = $this->lead();
        $this->event('message.received');
        $this->event('message.echo', ['id' => 'wamid.0', 'internal_id' => 9, 'timestamp' => now()->subHour()->toIso8601String()]);

        $this->assertNotNull($lead->refresh()->whatsapp_sent_at);
        $this->assertSame($this->stages['Respondeu'], $lead->stage_id);
    }

    public function test_delivery_status_only_advances(): void
    {
        $this->lead();
        $this->event('message.echo');
        foreach (['delivered', 'sent', 'read', 'delivered'] as $status) {
            $this->event('message.status', ['status' => $status]);
        }

        $this->assertSame('read', CrmWhatsAppMessage::sole()->status->value);
        $this->event('message.status', ['id' => 'wamid.x', 'internal_id' => 99, 'status' => 'read'])->assertJsonPath('data.action', 'status_unknown_message');
    }

    public function test_transcription_completes_the_audio_message(): void
    {
        $this->event('message.received', ['type' => 'audio', 'text' => null]);
        $this->event('media.ready', ['type' => 'audio', 'text' => null, 'direction' => 'inbound'], extra: ['media' => ['type' => 'audio', 'transcription' => 'Quero saber o preço']]);

        $this->assertSame('Quero saber o preço', CrmWhatsAppMessage::sole()->transcription);
    }

    public function test_phone_history_is_ignored(): void
    {
        $this->event('message.received', ['timestamp' => now()->subMonth()->toIso8601String()])->assertJsonPath('data.action', 'ignored_history');

        $this->assertSame(0, CrmLead::count());
    }

    public function test_support_number_keeps_creating_triage_cards(): void
    {
        config(['services.whatsapp_inbound.unknown_client_project_uuid' => $this->projectA->uuid]);
        if (BoardColumn::count() === 0) {
            Board::create(['name' => 'Quadro', 'is_default' => true])->columns()->create(['name' => 'A fazer', 'color' => '#000000', 'kind' => ColumnKind::OPEN, 'position' => 0]);
        }
        $lead = $this->lead(stage: 'Contatado');

        $this->event('message.received', number: self::SUPPORT)->assertJsonPath('data.action', 'task_created')->assertJsonPath('data.lead_id', null);

        $this->assertSame(1, WhatsAppTriageThread::count());
        $this->assertSame(0, CrmWhatsAppMessage::count());
        $this->assertSame($this->stages['Contatado'], $lead->refresh()->stage_id);
    }

    public function test_sync_recovers_lost_messages_without_duplicating(): void
    {
        $lead = $this->lead();
        $this->event('message.echo', ['id' => 'wamid.1', 'internal_id' => 10]);
        $at = now()->toIso8601String();
        Http::preventStrayRequests();
        Http::fake([
            '*/whatsapp/messages*' => Http::response(['data' => [
                ['id' => 12, 'conversation_id' => 'c1', 'meta_message_id' => 'wamid.3', 'direction' => 'outbound', 'type' => 'text', 'payload' => ['text' => ['body' => 'Falhou']], 'status' => 'failed', 'created_at' => $at],
                ['id' => 11, 'conversation_id' => 'c1', 'meta_message_id' => 'wamid.2', 'direction' => 'inbound', 'type' => 'text', 'payload' => ['text' => ['body' => 'Me interessa']], 'status' => 'delivered', 'delivered_at' => $at, 'created_at' => $at],
                ['id' => 10, 'conversation_id' => 'c1', 'meta_message_id' => 'wamid.1', 'direction' => 'outbound', 'type' => 'text', 'payload' => ['text' => ['body' => 'Oi']], 'status' => 'read', 'sent_at' => $at, 'created_at' => $at],
            ]]),
            '*/whatsapp/conversations*' => Http::response(['data' => [['id' => 'c1', 'contact_phone' => '554399990000', 'contact_name' => 'Fulano', 'last_message_at' => $at]]]),
        ]);

        $this->artisan('crm:sync-whatsapp')->expectsOutput('1 mensagem(ns) recuperada(s).')->assertSuccessful();
        $this->artisan('crm:sync-whatsapp')->expectsOutput('0 mensagem(ns) recuperada(s).')->assertSuccessful();

        app(CurrentTenant::class)->set($this->tenant);
        $this->assertSame(['Oi', 'Me interessa'], $lead->whatsappMessages()->orderBy('id')->pluck('body')->all());
        $this->assertSame('read', $lead->whatsappMessages()->where('author', 'team')->sole()->status->value);
        $this->assertSame($this->stages['Respondeu'], $lead->refresh()->stage_id);
        $this->assertNotNull(CrmWhatsAppSetting::sole()->checked_at);
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer api_token') && str_contains($request->url(), self::ACCOUNT));
    }

    public function test_sync_reports_a_refused_token(): void
    {
        Http::fake(['*' => Http::response([], 401)]);

        $this->artisan('crm:sync-whatsapp')->assertSuccessful();

        app(CurrentTenant::class)->set($this->tenant);
        $this->assertStringContainsString('recusou o token', CrmWhatsAppSetting::sole()->check_error);
    }

    public function test_settings_never_return_the_token_and_require_permission(): void
    {
        Sanctum::actingAs($this->admin);
        $body = $this->getJson('/api/crm/whatsapp-settings')->assertOk()->assertJsonPath('data.has_falow_token', true)->content();
        $this->assertStringNotContainsString('api_token', $body);
        $this->assertStringNotContainsString('api_token', (string) DB::table('crm_whatsapp_settings')->value('falow_token'));

        $payload = ['phone_number_id' => self::SALES, 'falow_account_id' => self::ACCOUNT, 'falow_token' => '', 'notify_user_id' => $this->admin->uuid];
        $this->putJson('/api/crm/whatsapp-settings', $payload)->assertOk()->assertJsonPath('data.has_falow_token', true);
        $this->putJson('/api/crm/whatsapp-settings', [...$payload, 'remove_falow_token' => true])->assertOk()->assertJsonPath('data.has_falow_token', false);

        Sanctum::actingAs($this->clientUserA);
        $this->getJson('/api/crm/whatsapp-settings')->assertForbidden();
    }

    public function test_lead_conversation_is_listed_in_order(): void
    {
        $lead = $this->lead();
        $this->event('message.echo');
        Carbon::setTestNow(now()->addMinute());
        $this->event('message.received', ['id' => 'wamid.2', 'internal_id' => 11, 'text' => 'Olá']);

        Sanctum::actingAs($this->admin);
        $this->getJson("/api/crm/leads/{$lead->uuid}/whatsapp-messages")->assertOk()
            ->assertJsonPath('data.0.author', 'team')->assertJsonPath('data.1.author', 'lead')->assertJsonPath('data.1.body', 'Olá');
    }
}
