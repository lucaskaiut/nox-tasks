<?php

namespace Tests\Feature\Crm;

use App\Modules\Crm\Models\CrmLead;
use App\Modules\Crm\Support\BrazilianPhone;
use App\Modules\Workspace\Models\Client;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithWorkspace;
use Tests\TestCase;

class CrmProspectTest extends TestCase
{
    use InteractsWithWorkspace;
    use RefreshDatabase;

    /** @var array<string, string> */
    private array $stages = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpWorkspace();

        Sanctum::actingAs($this->createAdmin($this->tenant));

        foreach ([['Novo', 'open'], ['Contatado', 'open'], ['Respondeu', 'open'], ['Perdido', 'lost']] as $i => [$name, $outcome]) {
            $this->stages[$name] = $this->postJson('/api/crm/stages', ['name' => $name, 'outcome' => $outcome, 'position' => $i + 1])
                ->assertCreated()->json('data.id');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function prospect(array $data = []): array
    {
        return [
            'company_name' => 'Padaria do Zé',
            'phone' => '(41) 99876-5432',
            'segment' => 'padaria',
            'city' => 'Curitiba',
            'source_url' => 'https://www.openstreetmap.org/node/1',
            'whatsapp_message' => 'Olá! Tudo bem?',
            ...$data,
        ];
    }

    private function add(array $data = []): string
    {
        return $this->postJson('/api/crm/prospects', ['prospects' => [$this->prospect($data)]])
            ->assertCreated()->assertJsonCount(1, 'data.created')->json('data.created.0.id');
    }

    #[DataProvider('phones')]
    public function test_phone_key(?string $phone, ?string $key): void
    {
        $this->assertSame($key, BrazilianPhone::key($phone));
    }

    public static function phones(): array
    {
        return [
            'celular' => ['(41) 99876-5432', '41998765432'],
            'com país' => ['+55 41 99876-5432', '41998765432'],
            'com zero e país' => ['+55 (041) 99876-5432', '41998765432'],
            'sem nono dígito' => ['41 9876-5432', '41998765432'],
            'fixo' => ['(41) 3222-1000', '4132221000'],
            'fixo com país' => ['554132221000', '4132221000'],
            'DDD 55' => ['55 99876-5432', '55998765432'],
            '0800' => ['0800 123 4567', null],
            'sem DDD' => ['99876-5432', null],
            'vazio' => [null, null],
        ];
    }

    public function test_import_creates_pending_prospects_in_first_stage(): void
    {
        $this->postJson('/api/crm/prospects', ['prospects' => [$this->prospect()]])
            ->assertCreated()
            ->assertJsonPath('data.created.0.name', 'Padaria do Zé')
            ->assertJsonPath('data.created.0.whatsapp_number', '5541998765432')
            ->assertJsonPath('data.created.0.source', CrmLead::SOURCE_WHATSAPP_PROSPECTING);

        $this->getJson('/api/crm/prospects')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.stage.name', 'Novo')
            ->assertJsonPath('data.0.segment', 'padaria')
            ->assertJsonPath('data.0.whatsapp_message', 'Olá! Tudo bem?');
    }

    public function test_import_skips_duplicates_clients_and_invalid_phones(): void
    {
        $this->postJson('/api/crm/leads', ['name' => 'Já no funil', 'phone' => '41 98888-7777'])->assertCreated();
        Client::factory()->for($this->tenant)->create(['phone' => '+55 41 3333-2222']);
        $removed = $this->add(['phone' => '41 97777-1111']);
        $this->deleteJson("/api/crm/leads/{$removed}")->assertOk();

        $response = $this->postJson('/api/crm/prospects', ['prospects' => [
            $this->prospect(),
            $this->prospect(['phone' => '+55 41 9876-5432']),
            $this->prospect(['phone' => '5541988887777']),
            $this->prospect(['phone' => '4133332222']),
            $this->prospect(['phone' => '0800 123 4567']),
            $this->prospect(['phone' => '(41) 97777-1111']),
        ]])->assertCreated()->assertJsonCount(1, 'data.created');

        $this->assertSame(
            [[1, 'duplicate'], [2, 'duplicate'], [3, 'client'], [4, 'invalid_phone'], [5, 'duplicate']],
            array_map(fn (array $s) => [$s['index'], $s['reason']], $response->json('data.skipped')),
        );
    }

    public function test_import_requires_source_url(): void
    {
        $this->postJson('/api/crm/prospects', ['prospects' => [$this->prospect(['source_url' => null])]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('prospects.0.source_url');
    }

    public function test_mark_sent_moves_to_contacted_once_and_can_be_undone(): void
    {
        $id = $this->add();

        $this->postJson("/api/crm/prospects/{$id}/sent")->assertOk()->assertJsonPath('data.stage.name', 'Contatado');
        $this->postJson("/api/crm/prospects/{$id}/sent")->assertOk();

        $activities = collect($this->getJson("/api/crm/leads/{$id}")->json('data.activities'))->pluck('type');
        $this->assertCount(1, $activities->filter(fn ($type) => $type === 'whatsapp'));
        $this->getJson('/api/crm/prospects')->assertJsonCount(0, 'data');
        $this->getJson('/api/crm/prospects?queue=sent')->assertJsonCount(1, 'data');
        $this->getJson('/api/crm/prospects/summary')
            ->assertJsonPath('data.sent_today', 1)
            ->assertJsonPath('data.pending', 0)
            ->assertJsonPath('data.segments', ['padaria']);

        $this->deleteJson("/api/crm/prospects/{$id}/sent")->assertOk()->assertJsonPath('data.stage.name', 'Novo');
        $this->getJson('/api/crm/prospects')->assertJsonCount(1, 'data');
    }

    public function test_mark_sent_does_not_pull_back_a_lead_that_already_advanced(): void
    {
        $id = $this->add();
        $this->patchJson("/api/crm/leads/{$id}", ['stage_id' => $this->stages['Respondeu']])->assertOk();

        $this->postJson("/api/crm/prospects/{$id}/sent")->assertOk()->assertJsonPath('data.stage.name', 'Respondeu');
    }

    public function test_discard_moves_to_lost_with_reason(): void
    {
        $id = $this->add();

        $this->postJson("/api/crm/prospects/{$id}/discard", ['reason' => 'Número sem WhatsApp'])
            ->assertOk()
            ->assertJsonPath('data.status', 'lost')
            ->assertJsonPath('data.stage.name', 'Perdido')
            ->assertJsonPath('data.lost_reason', 'Número sem WhatsApp');

        $this->getJson('/api/crm/prospects?queue=discarded')->assertJsonCount(1, 'data');
        $this->getJson('/api/crm/prospects')->assertJsonCount(0, 'data');
    }

    public function test_prospect_actions_ignore_other_leads_and_other_tenants(): void
    {
        $lead = $this->postJson('/api/crm/leads', ['name' => 'Lead comum'])->assertCreated()->json('data.id');
        $this->postJson("/api/crm/prospects/{$lead}/sent")->assertNotFound();

        $id = $this->add();
        Sanctum::actingAs($this->createAdmin($this->createTenantWithRoles()));

        $this->postJson("/api/crm/prospects/{$id}/sent")->assertNotFound();
        $this->getJson('/api/crm/prospects')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_lead_search_finds_phone_in_any_format(): void
    {
        $id = $this->add();

        foreach (['5541998765432', '+55 41 9876-5432', '(41) 99876-5432'] as $term) {
            $this->getJson('/api/crm/leads?search='.urlencode($term))
                ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id);
        }
        $this->getJson('/api/crm/leads?search=5541999990000')->assertJsonCount(0, 'data');
    }

    public function test_message_can_be_edited(): void
    {
        $id = $this->add();

        $this->patchJson("/api/crm/leads/{$id}", ['whatsapp_message' => 'Nova mensagem'])
            ->assertOk()->assertJsonPath('data.whatsapp_message', 'Nova mensagem');
    }
}
