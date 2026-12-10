<?php

namespace Tests\Feature\Workspace;

use App\Modules\Tenant\Models\Tenant;
use App\Modules\Tenant\Support\Facades\TenantContext;
use App\Modules\User\Models\User;
use App\Modules\Workspace\Enums\ColumnKind;
use App\Modules\Workspace\Models\Board;
use App\Modules\Workspace\Models\BoardColumn;
use App\Modules\Workspace\Models\Client;
use App\Modules\Workspace\Models\Project;
use App\Modules\Workspace\Models\Task;
use App\Modules\Workspace\Models\TaskAttachment;
use App\Modules\Workspace\Models\TaskComment;
use App\Modules\Workspace\Models\WhatsAppClientPhone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WhatsAppInboundTriageTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'test-whatsapp-hmac-secret';

    private const IRIS_UUID = '14fafe03-a834-4566-9542-5410245f475b';

    private Tenant $tenant;

    private User $iris;

    private BoardColumn $openColumn;

    private BoardColumn $doneColumn;

    private Project $unknownProject;

    private Client $knownClient;

    private Project $knownClientProject;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.whatsapp_inbound.secret' => self::SECRET,
            'services.whatsapp_inbound.default_tenant_uuid' => null,
            'services.whatsapp_inbound.triage_assignee_uuid' => self::IRIS_UUID,
            'services.whatsapp_inbound.unknown_client_project_name' => 'Nox — Operação e Comercial',
        ]);

        $this->tenant = Tenant::factory()->create();
        TenantContext::set($this->tenant);

        $this->iris = User::factory()->create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Íris · Atendimento ao Cliente',
        ]);
        $this->iris->forceFill(['uuid' => self::IRIS_UUID])->save();

        $board = Board::query()->create([
            'name' => 'Default Board',
            'is_default' => true,
        ]);

        $this->openColumn = $board->columns()->create([
            'name' => 'A fazer',
            'color' => '#71717a',
            'kind' => ColumnKind::OPEN,
            'position' => 0,
        ]);

        $this->doneColumn = $board->columns()->create([
            'name' => 'Concluído',
            'color' => '#16a34a',
            'kind' => ColumnKind::DONE,
            'position' => 1,
        ]);

        $internalClient = Client::factory()->create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Nox Tecnologias (interno)',
        ]);
        $this->unknownProject = Project::factory()->create([
            'tenant_id' => $this->tenant->id,
            'client_id' => $internalClient->id,
            'name' => 'Nox — Operação e Comercial',
            'created_by' => $this->iris->id,
        ]);

        $this->knownClient = Client::factory()->create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Cliente Acme',
        ]);
        $this->knownClientProject = Project::factory()->create([
            'tenant_id' => $this->tenant->id,
            'client_id' => $this->knownClient->id,
            'name' => 'Acme — Suporte',
            'created_by' => $this->iris->id,
        ]);

        WhatsAppClientPhone::query()->create([
            'client_id' => $this->knownClient->id,
            'project_id' => $this->knownClientProject->id,
            'phone_normalized' => '5511999991111',
            'label' => 'Contato Principal Acme',
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function postSigned(array $payload, ?string $signatureOverride = null)
    {
        $raw = json_encode($payload, JSON_THROW_ON_ERROR);
        $sig = $signatureOverride ?? ('sha256=' . hash_hmac('sha256', $raw, self::SECRET));

        return $this->call(
            'POST',
            '/api/integrations/whatsapp/events',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_WEBHOOK_SIGNATURE' => $sig,
                'HTTP_X_NOX_TENANT' => $this->tenant->uuid,
            ],
            $raw,
        );
    }

    public function test_rejects_missing_or_invalid_hmac_signature(): void
    {
        $payload = [
            'event' => 'whatsapp.message.received',
            'data' => [
                'contact' => ['phone' => '5511999991111', 'name' => 'Maria'],
                'message' => ['id' => 'wamid.unauth.1', 'type' => 'text', 'text' => 'Oi'],
            ],
        ];

        $this->postJson('/api/integrations/whatsapp/events', $payload, [
            'X-Nox-Tenant' => $this->tenant->uuid,
        ])->assertUnauthorized();

        $this->postSigned($payload, 'sha256=invalid-signature')->assertUnauthorized();
    }

    public function test_known_client_message_creates_card_in_client_project_assigned_to_iris_and_is_idempotent(): void
    {
        $payload = [
            'event' => 'whatsapp.message.received',
            'data' => [
                'account' => ['phone_number_id' => '100200'],
                'contact' => ['phone' => '+55 (11) 99999-1111', 'name' => 'Maria Acme'],
                'message' => ['id' => 'wamid.known.001', 'type' => 'text', 'text' => 'Preciso de ajuda com o sistema'],
            ],
        ];

        $res = $this->postSigned($payload);
        $res->assertOk()
            ->assertJsonPath('data.action', 'task_created')
            ->assertJsonPath('data.project_id', $this->knownClientProject->uuid)
            ->assertJsonPath('data.assignee_id', self::IRIS_UUID)
            ->assertJsonPath('meta.idempotent', false);

        $this->assertSame(1, Task::query()->count());

        // Retry with same message.id must be idempotent
        $retry = $this->postSigned($payload);
        $retry->assertOk()
            ->assertJsonPath('data.action', 'duplicate_ignored')
            ->assertJsonPath('meta.idempotent', true);

        $this->assertSame(1, Task::query()->count());
        $this->assertSame(0, TaskComment::query()->count());

        // Follow-up message from same phone becomes a comment on the open card
        $followUp = $this->postSigned([
            'event' => 'whatsapp.message.received',
            'data' => [
                'contact' => ['phone' => '5511999991111', 'name' => 'Maria Acme'],
                'message' => ['id' => 'wamid.known.002', 'type' => 'text', 'text' => 'Segue mais um detalhe'],
            ],
        ]);

        $followUp->assertOk()->assertJsonPath('data.action', 'comment_added');
        $this->assertSame(1, Task::query()->count());
        $this->assertSame(1, TaskComment::query()->count());
        $this->assertStringContainsString('Segue mais um detalhe', TaskComment::query()->first()->body);
    }

    public function test_unknown_client_message_creates_card_in_nox_operacao_e_comercial_assigned_to_iris(): void
    {
        $res = $this->postSigned([
            'event' => 'whatsapp.message.received',
            'data' => [
                'contact' => ['phone' => '5541988887777', 'name' => 'Lead Novo'],
                'message' => ['id' => 'wamid.unknown.001', 'type' => 'text', 'text' => 'Quero um orçamento'],
            ],
        ]);

        $res->assertOk()
            ->assertJsonPath('data.action', 'task_created')
            ->assertJsonPath('data.project_id', $this->unknownProject->uuid)
            ->assertJsonPath('data.assignee_id', self::IRIS_UUID);
    }

    public function test_media_ready_downloads_attachment_and_includes_audio_transcription(): void
    {
        Storage::fake('local');
        Http::fake([
            'https://falow.api.br/api/whatsapp/media/42/download*' => Http::response('FAKE_AUDIO_BYTES', 200, [
                'Content-Type' => 'audio/ogg',
            ]),
        ]);

        $res = $this->postSigned([
            'event' => 'whatsapp.media.ready',
            'data' => [
                'contact' => ['phone' => '5511999991111', 'name' => 'Maria Acme'],
                'message' => ['id' => 'wamid.audio.001', 'type' => 'audio', 'text' => null],
                'media' => [
                    'type' => 'audio',
                    'mime_type' => 'audio/ogg',
                    'filename' => 'voz.ogg',
                    'download_url' => 'https://falow.api.br/api/whatsapp/media/42/download?expires=9999999999&signature=abc',
                    'transcription' => 'Olá, pode atualizar o boleto de dezembro?',
                ],
            ],
        ]);

        $res->assertOk()
            ->assertJsonPath('data.action', 'media_attached')
            ->assertJsonPath('data.assignee_id', self::IRIS_UUID);

        $attachment = TaskAttachment::query()->first();
        $this->assertNotNull($attachment);
        $this->assertSame('voz.ogg', $attachment->original_name);
        $this->assertSame('audio/ogg', $attachment->mime_type);
        Storage::disk('local')->assertExists($attachment->path);

        $comment = TaskComment::query()->first();
        $this->assertNotNull($comment);
        $this->assertStringContainsString('Transcrição do áudio', $comment->body);
        $this->assertStringContainsString('Olá, pode atualizar o boleto de dezembro?', $comment->body);
    }

    public function test_echo_adds_context_comment_to_open_card_and_does_not_reopen_done_card(): void
    {
        // Open card first
        $this->postSigned([
            'event' => 'whatsapp.message.received',
            'data' => [
                'contact' => ['phone' => '5511999991111', 'name' => 'Maria Acme'],
                'message' => ['id' => 'wamid.echo.base', 'type' => 'text', 'text' => 'Dúvida inicial'],
            ],
        ])->assertOk();

        // Echo on open card adds context comment
        $echoOpen = $this->postSigned([
            'event' => 'whatsapp.message.echo',
            'data' => [
                'contact' => ['phone' => '5511999991111'],
                'message' => ['id' => 'wamid.echo.1', 'type' => 'text', 'text' => 'Já estou vendo isso!'],
            ],
        ]);

        $echoOpen->assertOk()->assertJsonPath('data.action', 'echo_comment_added');
        $this->assertSame(1, TaskComment::query()->count());
        $this->assertStringContainsString('Já estou vendo isso!', TaskComment::query()->first()->body);

        // Mark card as DONE
        $task = Task::query()->firstOrFail();
        $task->board_column_id = $this->doneColumn->id;
        $task->completed_at = now();
        $task->save();

        // Echo after card is DONE must NOT reopen or create a new card
        $echoClosed = $this->postSigned([
            'event' => 'whatsapp.message.echo',
            'data' => [
                'contact' => ['phone' => '5511999991111'],
                'message' => ['id' => 'wamid.echo.2', 'type' => 'text', 'text' => 'Obrigado, bom fim de semana!'],
            ],
        ]);

        $echoClosed->assertOk()->assertJsonPath('data.action', 'ignored_no_open_card');
        $this->assertSame(1, Task::query()->count());
        $this->assertSame(1, TaskComment::query()->count());
        $this->assertNotNull($task->fresh()->completed_at);
        $this->assertSame($this->doneColumn->id, $task->fresh()->board_column_id);
    }

    public function test_import_phone_mappings_command_imports_json_file(): void
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'wa_map_');
        file_put_contents($tmpFile, json_encode([
            [
                'phone' => '+55 (11) 98888-2222',
                'client_uuid' => $this->knownClient->uuid,
                'project_uuid' => $this->knownClientProject->uuid,
                'label' => 'Importado do Falow',
            ],
        ], JSON_THROW_ON_ERROR));

        try {
            $this->artisan('whatsapp:import-phone-mappings', [
                'path' => $tmpFile,
                '--tenant' => $this->tenant->uuid,
            ])->expectsOutputToContain('1 importados')->assertSuccessful()->execute();

            $this->assertDatabaseHas('whatsapp_client_phones', [
                'tenant_id' => $this->tenant->id,
                'client_id' => $this->knownClient->id,
                'project_id' => $this->knownClientProject->id,
                'phone_normalized' => '5511988882222',
                'label' => 'Importado do Falow',
            ]);
        } finally {
            @unlink($tmpFile);
        }
    }
}
