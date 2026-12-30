<?php

namespace Tests\Feature\Crm;

use App\Modules\Ai\Enums\AiError;
use App\Modules\Ai\Gateways\FakeGateway;
use App\Modules\Ai\Models\AiChannel;
use App\Modules\Crm\Jobs\AnswerLead;
use App\Modules\Crm\Models\CrmFollowUp;
use App\Modules\Crm\Models\CrmLead;
use App\Modules\Crm\Models\CrmPipelineStage;
use App\Modules\Crm\Models\CrmSdrConversation;
use App\Modules\Crm\Models\CrmSdrSetting;
use App\Modules\Crm\Models\CrmWhatsAppSetting;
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
use Tests\Concerns\InteractsWithWorkspace;
use Tests\TestCase;

class CrmSdrFollowUpTest extends TestCase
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

    private string $templateStatus = 'APPROVED';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpWorkspace();
        // Terça, 12/01/2027, 11h em Brasília.
        Carbon::setTestNow('2027-01-12 14:00:00');
        config([
            'services.whatsapp_inbound.secret' => 'segredo',
            'services.whatsapp_inbound.default_tenant_uuid' => $this->tenant->uuid,
            'ai.drivers.falso' => ['class' => FakeGateway::class],
        ]);
        Queue::fake([AnswerLead::class]);
        Http::preventStrayRequests();
        Http::fake([
            '*/whatsapp/templates?*' => fn () => Http::response(['data' => array_map(fn (string $name): array => ['name' => $name, 'status' => $this->templateStatus], ['nox_retomada_3_dias', 'nox_retomada_7_dias', 'nox_retorno_combinado'])]),
            '*/whatsapp/messages/template' => fn () => Http::response(['data' => ['id' => 9000 + ++$this->sequence, 'meta_message_id' => null]], 201),
            '*/whatsapp/messages/send' => fn () => Http::response(['data' => ['id' => 9000 + ++$this->sequence, 'meta_message_id' => null, 'status' => 'pending']], 201),
        ]);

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

    /** O lead pergunta e o SDR responde. */
    private function talk(array $extra = [], string $action = 'responder', string $text = 'Fica R$ 697 por mês.'): void
    {
        FakeGateway::reset($this->decision($text, $action, $extra));
        $this->says('Quanto custa?');
        $this->work();
    }

    private function tick(string $at): void
    {
        Carbon::setTestNow(Carbon::parse($at, 'America/Sao_Paulo')->utc());
        $this->artisan('crm:send-sdr-follow-ups')->assertSuccessful();
        app(CurrentTenant::class)->set($this->tenant);
    }

    private function pending(): ?string
    {
        $item = CrmFollowUp::whereNull('completed_at')->first();

        return $item === null ? null : ($item->kind?->value ?? 'pessoa').' '.$item->due_at->setTimezone('America/Sao_Paulo')->format('d/m H:i');
    }

    /** @return list<array<string, mixed>> */
    private function templates(): array
    {
        return Http::recorded(fn (Request $request): bool => str_ends_with($request->url(), '/messages/template'))->map(fn (array $pair): array => $pair[0]->data())->values()->all();
    }

    public function test_whole_cadence_until_a_person_decides(): void
    {
        $this->talk();
        $this->assertSame('same_day 12/01 15:00', $this->pending());
        $this->tick('2027-01-12 14:55');
        $this->assertSame(1, $this->sent());

        FakeGateway::reset($this->decision('Ficou alguma dúvida sobre o valor?'));
        $this->tick('2027-01-12 15:05');
        $this->assertSame([2, 'three_days 15/01 11:00'], [$this->sent(), $this->pending()]);
        $this->assertStringContainsString('retomada', FakeGateway::$requests[0]->instructions);

        $this->tick('2027-01-15 11:05');
        $this->tick('2027-01-15 11:10');
        $this->assertCount(1, $this->templates());
        $this->assertSame(['nox_retomada_3_dias', 'pt_BR', 'atendimento com IA', self::PHONE], [
            $this->templates()[0]['template_name'], $this->templates()[0]['language_code'], $this->templates()[0]['components'][0]['parameters'][0]['text'], $this->templates()[0]['to'],
        ]);
        $this->assertSame('seven_days 19/01 11:00', $this->pending());

        $this->tick('2027-01-19 11:05');
        $this->assertSame([2, 'decision 22/01 11:05'], [count($this->templates()), $this->pending()]);
        $this->assertNotContains('crm_follow_up_due', $this->notices());

        Carbon::setTestNow(Carbon::parse('2027-01-22 11:10', 'America/Sao_Paulo')->utc());
        $this->artisan('crm:send-follow-up-reminders')->assertSuccessful();
        $this->artisan('crm:send-sdr-follow-ups')->assertSuccessful();
        $this->assertContains('crm_follow_up_due', $this->notices());
        $this->assertCount(2, $this->templates());
    }

    public function test_lead_answer_or_a_person_stops_the_cadence(): void
    {
        $this->talk();
        $this->says('Vou ver');
        $this->assertNull($this->pending());

        FakeGateway::reset($this->decision());
        $this->work();
        $this->assertNotNull($this->pending());
        $this->event('message.echo', ['text' => 'Aqui é o Lucas', 'direction' => 'outbound']);
        $this->assertSame([null, 'paused'], [$this->pending(), $this->state()]);
    }

    public function test_answer_while_the_model_writes_cancels_the_send(): void
    {
        $this->talk();
        FakeGateway::reset(function (): array {
            $this->event('message.received', ['text' => 'Voltei']);

            return $this->decision('Ficou alguma dúvida?');
        });
        $this->tick('2027-01-12 15:05');
        $this->assertSame([1, null], [$this->sent(), $this->pending()]);
    }

    public function test_button_to_stop_ends_everything_and_button_to_continue_is_answered(): void
    {
        $this->talk();
        $this->says('Quero continuar', ['type' => 'button']);
        FakeGateway::reset($this->decision());
        $this->work();
        $this->assertSame([2, 'active'], [$this->sent(), $this->state()]);

        $this->says('Parar mensagens', ['type' => 'button']);
        $this->work();
        $this->assertSame(['opted_out', null], [$this->state(), $this->pending()]);
    }

    public function test_date_asked_by_the_lead(): void
    {
        // Sábado: vai para segunda.
        $this->talk(['retomar_em' => '2027-02-20 10:00'], text: 'Combinado, te chamo nesse dia.');
        $this->assertSame('agreed 22/02 09:00', $this->pending());
        $this->assertDatabaseHas('crm_lead_activities', ['type' => 'follow_up']);

        $this->says('Obrigado');
        FakeGateway::reset($this->decision('Até lá!'));
        $this->work();
        $this->assertSame('agreed 22/02 09:00', $this->pending());

        $this->tick('2027-02-22 09:05');
        $this->assertSame('nox_retorno_combinado', $this->templates()[0]['template_name']);
        $this->assertSame('three_days 25/02 09:05', $this->pending());
    }

    public function test_date_after_a_goodbye_and_invalid_dates(): void
    {
        $this->talk(['retomar_em' => '2027-03-01 10:00'], 'encerrar', 'Tudo bem, até lá.');
        $this->assertSame(['closed', 'agreed 01/03 10:00'], [$this->state(), $this->pending()]);
        $this->tick('2027-03-01 10:05');
        $this->assertSame(['active', 1], [$this->state(), count($this->templates())]);

        CrmFollowUp::query()->delete();
        foreach (['2020-01-01 10:00', 'amanhã cedo?', '2099-01-01 10:00'] as $date) {
            $this->talk(['retomar_em' => $date]);
            $this->assertStringNotContainsString('agreed', (string) $this->pending());
        }
    }

    public function test_agreed_for_later_today_is_written_by_the_ai(): void
    {
        $this->talk(['retomar_em' => '2027-01-12 16:00'], text: 'Combinado.');
        FakeGateway::reset($this->decision('Oi! Podemos continuar?'));
        $this->tick('2027-01-12 16:00');
        $this->assertSame([2, 0], [$this->sent(), count($this->templates())]);
    }

    public function test_goodbye_has_no_cadence_and_the_model_can_refuse_to_insist(): void
    {
        $this->talk(action: 'encerrar', text: 'Sem problema.');
        $this->assertNull($this->pending());

        $this->talk();
        FakeGateway::reset($this->decision('', 'nao_responder'));
        $this->tick('2027-01-12 15:05');
        $this->assertSame(null, $this->pending());
    }

    public function test_before_the_weekend_goes_straight_to_the_template(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-01-15 16:00', 'America/Sao_Paulo')->utc());
        $this->talk();
        $this->assertSame('three_days 18/01 16:00', $this->pending());
    }

    public function test_what_the_sdr_cannot_send_goes_to_a_person_with_the_text(): void
    {
        $this->templateStatus = 'PENDING';
        $this->talk();
        FakeGateway::reset($this->decision('Ficou alguma dúvida?'));
        $this->tick('2027-01-12 15:05');
        $this->tick('2027-01-15 11:05');
        $item = CrmFollowUp::whereNull('completed_at')->sole();
        $this->assertSame([0, null, $this->admin->id], [count($this->templates()), $item->kind, $item->assigned_to]);
        $this->assertStringContainsString('Oi! Aqui é da Nox.', $item->notes);
        $this->artisan('crm:send-follow-up-reminders');
        $this->assertContains('crm_follow_up_due', $this->notices());
    }

    public function test_invented_price_or_ai_failure_skips_to_the_template(): void
    {
        $this->talk();
        FakeGateway::reset($this->decision('Faço por R$ 100 hoje?'));
        $this->tick('2027-01-12 15:05');
        $this->assertSame([1, 'three_days 15/01 11:00'], [$this->sent(), $this->pending()]);

        CrmFollowUp::query()->delete();
        Carbon::setTestNow('2027-01-19 14:00:00');
        $this->talk();
        FakeGateway::reset(AiError::UNAVAILABLE);
        $this->tick('2027-01-19 15:05');
        $this->assertSame('same_day 19/01 15:15', $this->pending());
    }

    public function test_switches_lost_lead_and_draft_mode(): void
    {
        $this->talk();
        CrmSdrSetting::sole()->update(['mode' => 'draft']);
        $this->tick('2027-01-12 15:05');
        $this->assertStringStartsWith('pessoa', $this->pending());

        CrmFollowUp::query()->delete();
        CrmSdrSetting::sole()->update(['mode' => 'auto', 'follow_ups' => false]);
        $this->talk();
        $this->assertNull($this->pending());

        CrmSdrSetting::sole()->update(['follow_ups' => true]);
        $this->talk();
        $this->lead->refresh()->update(['status' => 'lost', 'stage_id' => $this->stages['Perdido']->id]);
        $this->tick('2027-01-13 10:00');
        $this->assertSame([null, 3], [$this->pending(), $this->sent()]);
    }

    public function test_uncertain_or_failed_delivery_goes_to_the_team_once(): void
    {
        $this->talk();
        Http::swap(new Factory);
        Http::fake(['*' => Http::failedConnection()]);
        FakeGateway::reset($this->decision('Ficou alguma dúvida?'));
        $this->tick('2027-01-12 15:05');
        $this->assertSame(['handed_off', null], [$this->state(), $this->pending()]);
        $this->travel(20)->minutes();
        $this->artisan('crm:rescue-sdr');
        $this->artisan('crm:rescue-sdr')->expectsOutput('0 conversa(s) passada(s) para a equipe.');
    }

    public function test_reopened_follow_up_is_not_sent_again(): void
    {
        $this->talk();
        FakeGateway::reset($this->decision('Ficou alguma dúvida?'));
        $this->tick('2027-01-12 15:05');
        $done = CrmFollowUp::whereNotNull('completed_at')->sole();
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/crm/follow-ups?pending=1')->assertOk()->assertJsonPath('data.0.sent_by_sdr', true);
        $this->putJson("/api/crm/follow-ups/{$done->uuid}", ['completed' => false])->assertOk()->assertJsonPath('data.sent_by_sdr', false);
        $this->tick('2027-01-12 15:15');
        $this->assertSame(2, $this->sent());
    }
}
