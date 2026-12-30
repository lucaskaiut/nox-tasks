<?php

namespace Tests\Feature\Crm;

use App\Modules\Ai\Enums\AiError;
use App\Modules\Ai\Gateways\FakeGateway;
use App\Modules\Ai\Models\AiChannel;
use App\Modules\Crm\Jobs\AnswerLead;
use App\Modules\Crm\Models\CrmLead;
use App\Modules\Crm\Models\CrmPipelineStage;
use App\Modules\Crm\Models\CrmSdrConversation;
use App\Modules\Crm\Models\CrmSdrRun;
use App\Modules\Crm\Models\CrmSdrSetting;
use App\Modules\Crm\Models\CrmWhatsAppMessage;
use App\Modules\Crm\Models\CrmWhatsAppSetting;
use App\Modules\Crm\Services\CrmWhatsAppSyncService;
use App\Modules\Tenant\Support\CurrentTenant;
use App\Modules\User\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithWorkspace;
use Tests\TestCase;

class CrmSdrTest extends TestCase
{
    use InteractsWithWorkspace;
    use RefreshDatabase;

    private const NUMBER = '1583961254793409';

    private const PHONE = '554399990000';

    private User $admin;

    private CrmLead $lead;

    /** @var array<string, CrmPipelineStage> */
    private array $stages = [];

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpWorkspace();
        Carbon::setTestNow('2026-12-30 12:00:00');
        config([
            'services.whatsapp_inbound.secret' => 'segredo',
            'services.whatsapp_inbound.default_tenant_uuid' => $this->tenant->uuid,
            'ai.drivers.falso' => ['class' => FakeGateway::class],
        ]);
        Queue::fake([AnswerLead::class]);
        Http::preventStrayRequests();
        Http::fake(['*/whatsapp/messages/send' => fn () => Http::response(['data' => ['id' => 9000 + ++$this->sequence, 'meta_message_id' => null, 'status' => 'pending']], 201)]);

        app(CurrentTenant::class)->set($this->tenant);
        $this->admin = $this->createAdmin($this->tenant);
        foreach ([['Novo', 'open'], ['Contatado', 'open'], ['Respondeu', 'open'], ['Proposta enviada', 'open'], ['Ganho', 'won'], ['Perdido', 'lost']] as $i => [$name, $outcome]) {
            $this->stages[$name] = CrmPipelineStage::create(['name' => $name, 'outcome' => $outcome, 'position' => $i + 1]);
        }
        CrmWhatsAppSetting::create([
            'phone_number_id' => self::NUMBER, 'falow_account_id' => '87bb42cf-55c3-42ff-938e-777670b5c3d9', 'falow_token' => 'api_token',
            'notify_user_id' => $this->admin->id, 'active_since' => now()->subDays(3),
        ]);
        $channel = AiChannel::create(['name' => 'Canal', 'driver' => 'falso', 'model' => 'm', 'credential' => 'x', 'is_active' => true]);
        CrmSdrSetting::create([
            'enabled' => true, 'mode' => 'auto', 'ai_channel_id' => $channel->id, 'instructions' => 'Venda.',
            'offers' => [['name' => 'Atendimento com IA', 'price' => 'R$ 697 por mês', 'details' => 'Sem fidelidade.']],
        ]);
        $this->lead = $this->makeLead('Contatado', ['notes' => 'Anotação do lead']);
        FakeGateway::reset();
    }

    private function makeLead(string $stage, array $data = []): CrmLead
    {
        return CrmLead::create([
            'name' => 'Solar Teste', 'phone' => '(43) 99999-0000', 'stage_id' => $this->stages[$stage]->id,
            'status' => $this->stages[$stage]->outcome, 'whatsapp_sent_at' => now()->subDay(), ...$data,
        ]);
    }

    /** @param  array<string, mixed>  $message */
    private function event(string $event, array $message = [], string $phone = self::PHONE, array $extra = []): void
    {
        $id = ++$this->sequence;
        $body = json_encode(['event' => "whatsapp.{$event}", 'data' => [
            'account' => ['phone_number_id' => self::NUMBER], 'contact' => ['phone' => $phone, 'name' => 'Fulano'],
            'message' => ['id' => "wamid.{$id}", 'internal_id' => $id, 'type' => 'text', 'text' => 'Oi', 'timestamp' => now()->toIso8601String(), ...$message],
            ...$extra,
        ]]);
        $this->call('POST', '/api/integrations/whatsapp/events', server: [
            'HTTP_X-Webhook-Signature' => 'sha256='.hash_hmac('sha256', $body, 'segredo'), 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
        ], content: $body)->assertOk();
        app(CurrentTenant::class)->set($this->tenant);
    }

    private function says(string $text, array $message = []): void
    {
        $this->event('message.received', ['text' => $text, ...$message]);
        $this->travel(32)->seconds();
    }

    private function work(?CrmLead $lead = null): void
    {
        app()->call([new AnswerLead(($lead ?? $this->lead)->id), 'handle']);
        app(CurrentTenant::class)->set($this->tenant);
    }

    /** @return array<string, mixed> */
    private function decision(string $text = 'Fica R$ 697 por mês.', string $action = 'responder', array $extra = []): array
    {
        return ['acao' => $action, 'texto' => $text, 'motivo' => 'Motivo', 'resumo' => 'Resumo', 'nao_contatar' => false, 'retomar_em' => '', ...$extra];
    }

    private function draftMode(): void
    {
        CrmSdrSetting::sole()->update(['mode' => 'draft']);
    }

    private function sent(): int
    {
        return Http::recorded(fn (Request $request): bool => str_ends_with($request->url(), '/send'))->count();
    }

    private function state(?CrmLead $lead = null): ?string
    {
        return CrmSdrConversation::where('lead_id', ($lead ?? $this->lead)->id)->first()?->state->value;
    }

    /** @return list<string> */
    private function notices(): array
    {
        return DB::table('notifications')->where('notifiable_id', $this->admin->id)->pluck('data')->map(fn (string $data): string => json_decode($data, true)['kind'])->all();
    }

    public function test_answers_grouped_messages_once_in_the_number_the_lead_used(): void
    {
        FakeGateway::reset($this->decision());
        $this->event('message.received', ['text' => 'Oi']);
        $this->travel(10)->seconds();
        $this->event('message.received', ['text' => 'Quanto custa?']);
        Queue::assertPushed(AnswerLead::class, 2);

        // A tarefa da primeira mensagem vê que ainda está chegando mais.
        $this->travel(22)->seconds();
        $this->work();
        $this->assertCount(0, FakeGateway::$requests);
        $this->travel(10)->seconds();
        $this->work();
        $this->work();

        $this->assertSame(1, $this->sent());
        Http::assertSent(fn (Request $request): bool => $request['to'] === self::PHONE && $request['text'] === 'Fica R$ 697 por mês.');
        $request = FakeGateway::$requests[0];
        $this->assertSame(['Oi', 'Quanto custa?'], array_column($request->messages, 'text'));
        $this->assertStringContainsString('R$ 697 por mês', $request->instructions);
        $this->assertStringContainsString('Anotação do lead', $request->instructions);
        $this->assertSame('sdr', CrmWhatsAppMessage::latest('id')->first()->author->value);
        $this->assertSame([], $this->notices());
    }

    public function test_repeated_webhook_and_delivery_status(): void
    {
        FakeGateway::reset($this->decision(), $this->decision());
        $this->says('Quanto custa?', ['id' => 'wamid.r', 'internal_id' => 77]);
        $this->work();
        $this->says('Quanto custa?', ['id' => 'wamid.r', 'internal_id' => 77]);
        $this->work();
        $this->assertSame(1, $this->sent());

        $message = CrmWhatsAppMessage::where('author', 'sdr')->sole();
        $this->event('message.status', ['id' => 'wamid.meta', 'internal_id' => $message->falow_message_id, 'status' => 'delivered']);
        $this->assertSame('delivered', $message->refresh()->status->value);
        $this->assertSame('active', $this->state());
    }

    public function test_failed_delivery_goes_to_the_team(): void
    {
        FakeGateway::reset($this->decision(), $this->decision());
        $this->says('Quanto custa?');
        $this->work();
        $id = CrmWhatsAppMessage::where('author', 'sdr')->sole()->falow_message_id;
        $this->event('message.status', ['id' => $id, 'internal_id' => $id, 'status' => 'failed', 'error' => 'Número bloqueado']);

        $this->assertSame('handed_off', $this->state());
        $this->assertSame(['crm_sdr_handoff'], $this->notices());

        // Retomar permite responder à mesma mensagem.
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/crm/leads/{$this->lead->uuid}/sdr/resume")->assertOk()->assertJsonPath('data.state', 'active');
        app(CurrentTenant::class)->set($this->tenant);
        $this->work();
        $this->assertSame(2, $this->sent());
    }

    public function test_draft_waits_for_approval_and_accepts_edits(): void
    {
        $this->draftMode();
        FakeGateway::reset($this->decision('Sai por R$ 10.'));
        $this->says('Quanto custa?');
        $this->work();
        $this->assertSame(0, $this->sent());
        $this->assertSame(['crm_sdr_draft'], $this->notices());

        Sanctum::actingAs($this->admin);
        $draft = $this->getJson("/api/crm/leads/{$this->lead->uuid}/sdr")->assertJsonPath('data.draft.text', 'Sai por R$ 10.')->json('data.draft');
        $this->assertStringContainsString('R$ 10', $draft['warning']);
        $this->assertSame('draft', $this->getJson('/api/crm/sdr/queue')->json('data.0.kind'));

        $this->postJson("/api/crm/sdr/runs/{$draft['id']}/approve", ['text' => 'Fica R$ 697.'])->assertOk()->assertJsonPath('data.draft', null);
        $this->postJson("/api/crm/sdr/runs/{$draft['id']}/approve", ['text' => 'Fica R$ 697.'])->assertUnprocessable();
        $this->assertSame(1, $this->sent());
        Http::assertSent(fn (Request $request): bool => $request['text'] === 'Fica R$ 697.');
    }

    public function test_new_message_or_team_answer_invalidates_the_draft(): void
    {
        $this->draftMode();
        Sanctum::actingAs($this->admin);
        FakeGateway::reset($this->decision(), $this->decision('Outra.'));
        $this->says('Quanto custa?');
        $this->work();
        $first = CrmSdrRun::sole();
        $this->says('E tem fidelidade?');
        $this->postJson("/api/crm/sdr/runs/{$first->uuid}/approve", ['text' => 'x'])->assertUnprocessable();
        app(CurrentTenant::class)->set($this->tenant);
        $this->work();
        $this->assertSame('superseded', $first->refresh()->status->value);

        $second = CrmSdrRun::latest('id')->first();
        $this->event('message.echo', ['text' => 'Deixa comigo']);
        $this->assertSame('superseded', $second->refresh()->status->value);
        $this->assertSame('paused', $this->state());
        $this->postJson("/api/crm/sdr/runs/{$second->uuid}/approve", ['text' => 'x'])->assertUnprocessable();
        $this->assertSame(0, $this->sent());
    }

    public function test_team_answer_pauses_until_resumed(): void
    {
        $this->says('Oi');
        $this->event('message.echo', ['text' => 'Oi, aqui é o Lucas']);
        $this->travel(1)->minutes();
        $this->says('Quanto custa?');
        $this->work();
        $this->assertCount(0, FakeGateway::$requests);
        // Pausado, volta a valer o aviso comum.
        $this->assertSame('paused', $this->state());

        FakeGateway::reset($this->decision());
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/crm/leads/{$this->lead->uuid}/sdr/resume")->assertOk();
        app(CurrentTenant::class)->set($this->tenant);
        $this->work();
        $this->assertSame(1, $this->sent());
    }

    public function test_team_answer_or_new_message_while_the_model_thinks_cancels_the_reply(): void
    {
        FakeGateway::reset(function (): array {
            $this->event('message.echo', ['text' => 'Já respondi']);

            return $this->decision();
        });
        $this->says('Quanto custa?');
        $this->work();
        $this->assertSame(0, $this->sent());
        $this->assertSame('superseded', CrmSdrRun::sole()->status->value);

        $other = $this->makeLead('Contatado', ['phone' => '(43) 98888-0000']);
        FakeGateway::reset(function (): array {
            $this->event('message.received', ['text' => 'Espera'], '5543988880000');

            return $this->decision();
        });
        $this->event('message.received', ['text' => 'Oi'], '5543988880000');
        $this->travel(32)->seconds();
        $this->work($other);
        $this->assertSame(0, $this->sent());
    }

    public function test_opt_out_ends_everything_even_in_another_lead(): void
    {
        $this->says('Não quero mais receber mensagens');
        $this->work();

        $this->assertCount(0, FakeGateway::$requests);
        $this->assertSame('opted_out', $this->state());
        $this->assertSame('Perdido', $this->lead->refresh()->stage->name);
        Sanctum::actingAs($this->admin);
        $this->postJson("/api/crm/leads/{$this->lead->uuid}/sdr/resume")->assertUnprocessable();
        app(CurrentTenant::class)->set($this->tenant);

        $again = $this->makeLead('Contatado');
        FakeGateway::reset($this->decision());
        $this->says('Oi');
        $this->work($again);
        $this->event('message.echo', ['text' => 'Oi']);
        $this->assertSame(0, $this->sent());
    }

    public function test_model_can_recognize_the_opt_out(): void
    {
        FakeGateway::reset($this->decision('Tudo bem, não escrevo mais.', 'encerrar', ['nao_contatar' => true]));
        $this->says('Olha, me esquece');
        $this->work();
        $this->assertSame('opted_out', $this->state());
        $this->assertSame(0, $this->sent());
    }

    public function test_closing_says_goodbye_and_reopens_if_the_lead_returns(): void
    {
        FakeGateway::reset($this->decision('Sem problema, obrigado.', 'encerrar'), $this->decision());
        $this->says('Agora não');
        $this->work();
        $this->assertSame([1, 'closed'], [$this->sent(), $this->state()]);

        $this->says('Mudei de ideia, quanto custa?');
        $this->work();
        $this->assertSame([2, 'active'], [$this->sent(), $this->state()]);
    }

    public function test_hand_off_and_skip(): void
    {
        FakeGateway::reset($this->decision('', 'nao_responder'), $this->decision('Sugestão', 'passar'));
        $this->says('ok');
        $this->work();
        $this->assertSame([0, 'active', []], [$this->sent(), $this->state(), $this->notices()]);

        $this->says('Quero falar com uma pessoa');
        $this->work();
        $this->assertSame([0, 'handed_off', ['crm_sdr_handoff']], [$this->sent(), $this->state(), $this->notices()]);
        Sanctum::actingAs($this->admin);
        $this->getJson("/api/crm/leads/{$this->lead->uuid}/sdr")->assertJsonPath('data.suggestion', 'Sugestão');
    }

    public function test_invented_price_is_never_sent(): void
    {
        FakeGateway::reset($this->decision('Consigo por R$ 300 por mês.'));
        $this->says('Faz por 300?');
        $this->work();
        $this->assertSame([0, 'handed_off'], [$this->sent(), $this->state()]);
    }

    /**
     * @return array<string, array{AiError, int}>
     */
    public static function aiErrors(): array
    {
        return array_combine(array_column(AiError::cases(), 'value'), array_map(fn (AiError $error): array => [$error, $error->isTemporary() ? 3 : 1], AiError::cases()));
    }

    #[DataProvider('aiErrors')]
    public function test_every_ai_failure_ends_with_a_person(AiError $error, int $attempts): void
    {
        FakeGateway::reset($error, $error, $error, $error);
        $this->says('Oi');
        for ($i = 1; $i <= $attempts; $i++) {
            $this->assertNull($i > 1 && $this->state() !== 'active' ? 'parou cedo' : null);
            $this->work();
        }
        $this->work();

        $this->assertCount($attempts, FakeGateway::$requests);
        $this->assertSame([0, 'handed_off', ['crm_sdr_handoff']], [$this->sent(), $this->state(), $this->notices()]);
    }

    public function test_media_without_text_and_reactions(): void
    {
        $this->says('', ['type' => 'reaction']);
        $this->work();
        $this->assertNull($this->state());

        FakeGateway::reset($this->decision());
        $this->says('', ['type' => 'audio', 'id' => 'wamid.a', 'internal_id' => 500]);
        $this->work();
        $this->assertSame('active', $this->state());
        $this->event('media.ready', ['type' => 'audio', 'text' => null, 'id' => 'wamid.a', 'internal_id' => 500, 'direction' => 'inbound'], extra: ['media' => ['transcription' => 'Quanto custa?']]);
        $this->work();
        $this->assertSame(1, $this->sent());
        $this->assertSame('Quanto custa?', FakeGateway::$requests[0]->messages[0]->text);

        $this->travel(1)->minutes();
        $this->says('', ['type' => 'image']);
        $this->work();
        $this->assertSame('handed_off', $this->state());
    }

    public function test_audio_that_is_never_transcribed_goes_to_the_team(): void
    {
        $this->says('', ['type' => 'audio']);
        $this->travel(4)->minutes();
        $this->work();
        $this->assertSame('handed_off', $this->state());
    }

    public function test_who_the_sdr_does_not_start_with(): void
    {
        $proposal = $this->makeLead('Proposta enviada', ['phone' => '(43) 97777-0000']);
        $this->event('message.received', phone: '5543977770000');
        $client = $this->makeLead('Contatado', ['phone' => '(43) 96666-0000']);
        $this->clientA->update(['phone' => '43966660000']);
        $this->event('message.received', phone: '5543966660000');
        $this->travel(32)->seconds();
        $this->work($proposal);
        $this->work($client);

        $this->assertCount(0, FakeGateway::$requests);
        $this->assertNull($this->state($proposal));
        $this->assertSame('handed_off', $this->state($client));
        // Um aviso comum para a proposta e uma passagem para o cliente.
        $this->assertSame(['crm_whatsapp_reply', 'crm_sdr_handoff'], $this->notices());
    }

    public function test_unknown_person_becomes_a_lead_and_is_answered(): void
    {
        FakeGateway::reset($this->decision());
        $this->event('message.received', phone: '5541988887777');
        $this->travel(32)->seconds();
        $this->work(CrmLead::latest('id')->first());
        $this->assertSame(1, $this->sent());
    }

    public function test_limits_window_and_general_switch(): void
    {
        CrmSdrSetting::sole()->update(['max_replies_per_lead' => 1]);
        FakeGateway::reset($this->decision(), $this->decision());
        $this->says('Oi');
        $this->work();
        $this->says('E aí?');
        $this->work();
        $this->assertSame([1, 'handed_off'], [$this->sent(), $this->state()]);

        CrmSdrSetting::sole()->update(['max_replies_per_lead' => 10]);
        $old = $this->makeLead('Contatado', ['phone' => '(43) 95555-0000']);
        $this->event('message.received', phone: '5543955550000');
        $this->travel(25)->hours();
        $this->work($old);
        $this->assertSame([1, 'handed_off'], [$this->sent(), $this->state($old)]);

        CrmSdrSetting::sole()->update(['enabled' => false]);
        $off = $this->makeLead('Contatado', ['phone' => '(43) 94444-0000']);
        $this->event('message.received', phone: '5543944440000');
        $this->travel(32)->seconds();
        $this->work($off);
        $this->assertSame([1, null], [$this->sent(), $this->state($off)]);
        $this->assertContains('crm_whatsapp_reply', $this->notices());
    }

    public function test_uncertain_send_is_not_repeated_and_is_recognized_later(): void
    {
        Http::swap(new Factory);
        Http::fake(['*/whatsapp/messages/send' => Http::failedConnection()]);
        FakeGateway::reset($this->decision(), $this->decision());
        $this->says('Quanto custa?');
        $this->work();
        $this->work();
        $this->assertSame('handed_off', $this->state());
        $this->assertCount(1, FakeGateway::$requests);

        // A mensagem tinha saído: a conferência a reconhece como do SDR, não como uma pessoa.
        Http::swap(new Factory);
        Http::fake([
            '*/whatsapp/messages?*' => Http::response(['data' => [[
                'id' => 800, 'conversation_id' => 'c', 'meta_message_id' => 'wamid.x', 'direction' => 'outbound', 'type' => 'text',
                'payload' => ['body' => 'Fica R$ 697 por mês.'], 'status' => 'delivered', 'sent_at' => now()->toIso8601String(), 'created_at' => now()->toIso8601String(),
            ]]]),
            '*/whatsapp/conversations?*' => Http::response(['data' => [['id' => 'c', 'contact_phone' => self::PHONE, 'last_message_at' => now()->toIso8601String()]]]),
        ]);
        app(CrmWhatsAppSyncService::class)->syncAll();
        app(CurrentTenant::class)->set($this->tenant);
        $message = CrmWhatsAppMessage::where('author', '!=', 'lead')->sole();
        $this->assertSame(['sdr', 'delivered', 'wamid.x'], [$message->author->value, $message->status->value, $message->external_id]);
        $this->assertSame('handed_off', $this->state());
    }

    public function test_refused_send_and_stuck_runs_go_to_the_team(): void
    {
        Http::swap(new Factory);
        Http::fake(['*' => Http::response([], 403)]);
        FakeGateway::reset($this->decision());
        $this->says('Quanto custa?');
        $this->work();
        $this->assertSame(['failed', 'handed_off'], [CrmWhatsAppMessage::where('author', 'sdr')->sole()->status->value, $this->state()]);

        foreach (['processing', 'sending'] as $i => $status) {
            $lead = $this->makeLead('Contatado', ['phone' => "(43) 9333{$i}-0000"]);
            $this->event('message.received', phone: '554393330000');
            $trigger = CrmWhatsAppMessage::latest('id')->first();
            CrmSdrRun::create(['lead_id' => $lead->id, 'trigger_message_id' => $trigger->id, 'round' => 1, 'status' => $status]);
        }
        $this->travel(11)->minutes();
        $this->artisan('crm:rescue-sdr')->assertSuccessful();
        app(CurrentTenant::class)->set($this->tenant);
        $this->assertSame(0, CrmSdrRun::whereIn('status', ['processing', 'sending'])->count());
        $this->artisan('crm:rescue-sdr')->expectsOutput('0 conversa(s) passada(s) para a equipe.');
    }

    public function test_settings_and_permissions(): void
    {
        $payload = ['enabled' => true, 'mode' => 'draft', 'channel_id' => AiChannel::sole()->uuid, 'instructions' => 'Novo texto', 'offers' => [['name' => 'A', 'price' => 'R$ 1']], 'max_replies_per_lead' => 5, 'max_replies_per_day' => 50];
        Sanctum::actingAs($this->admin);
        $this->putJson('/api/crm/sdr/settings', $payload)->assertOk()->assertJsonPath('data.offers.0.price', 'R$ 1')->assertJsonPath('data.mode', 'draft');
        $this->putJson('/api/crm/sdr/settings', [...$payload, 'channel_id' => null])->assertUnprocessable();
        $this->assertStringNotContainsString('credential', $this->getJson('/api/crm/sdr/settings')->getContent());

        Sanctum::actingAs($this->professional);
        $this->getJson('/api/crm/sdr/settings')->assertForbidden();
        $this->postJson("/api/crm/leads/{$this->lead->uuid}/sdr/pause")->assertForbidden();
    }
}
