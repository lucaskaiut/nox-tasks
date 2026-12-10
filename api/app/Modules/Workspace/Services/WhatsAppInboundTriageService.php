<?php

namespace App\Modules\Workspace\Services;

use App\Modules\User\Models\User;
use App\Modules\Workspace\Enums\ColumnKind;
use App\Modules\Workspace\Enums\OperationSource;
use App\Modules\Workspace\Enums\TaskPriority;
use App\Modules\Workspace\Enums\Visibility;
use App\Modules\Workspace\Models\BoardColumn;
use App\Modules\Workspace\Models\Client;
use App\Modules\Workspace\Models\Project;
use App\Modules\Workspace\Models\Task;
use App\Modules\Workspace\Models\TaskAttachment;
use App\Modules\Workspace\Models\TaskComment;
use App\Modules\Workspace\Models\WhatsAppClientPhone;
use App\Modules\Workspace\Models\WhatsAppInboundEvent;
use App\Modules\Workspace\Models\WhatsAppTriageThread;
use Illuminate\Database\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class WhatsAppInboundTriageService
{
    public const EVENT_MESSAGE_RECEIVED = 'whatsapp.message.received';

    public const EVENT_MESSAGE_ECHO = 'whatsapp.message.echo';

    public const EVENT_MESSAGE_STATUS = 'whatsapp.message.status';

    public const EVENT_MEDIA_READY = 'whatsapp.media.ready';

    private const ATTACHMENT_DISK = 'local';

    /**
     * @param  array<string, mixed>  $data
     * @return array{idempotent: bool, action: string, task: ?Task, comment: ?TaskComment, attachment: ?TaskAttachment}
     */
    public function handleEvent(string $eventType, array $data): array
    {
        $messageId = trim((string) Arr::get($data, 'message.id', ''));
        $rawPhone = trim((string) Arr::get($data, 'contact.phone', ''));
        $phone = self::normalizePhone($rawPhone);
        $contactName = trim((string) Arr::get($data, 'contact.name', '')) ?: null;

        if ($eventType === self::EVENT_MESSAGE_STATUS) {
            return [
                'idempotent' => false,
                'action' => 'status_acknowledged',
                'task' => null,
                'comment' => null,
                'attachment' => null,
            ];
        }

        if ($messageId !== '') {
            $existing = WhatsAppInboundEvent::query()
                ->where('event_type', $eventType)
                ->where('external_message_id', $messageId)
                ->first();

            if ($existing !== null) {
                return [
                    'idempotent' => true,
                    'action' => 'duplicate_ignored',
                    'task' => $existing->task,
                    'comment' => $existing->comment,
                    'attachment' => null,
                ];
            }
        }

        if ($eventType === self::EVENT_MESSAGE_ECHO) {
            return $this->handleEcho($eventType, $messageId, $phone, $data);
        }

        if ($eventType === self::EVENT_MEDIA_READY) {
            return $this->handleMediaReady($eventType, $messageId, $phone, $contactName, $data);
        }

        return $this->handleMessageReceived($eventType, $messageId, $phone, $contactName, $data);
    }

    public static function normalizePhone(string $phone): string
    {
        return preg_replace('/\D+/', '', $phone) ?? '';
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{idempotent: bool, action: string, task: ?Task, comment: ?TaskComment, attachment: ?TaskAttachment}
     */
    private function handleMessageReceived(
        string $eventType,
        string $messageId,
        string $phone,
        ?string $contactName,
        array $data,
    ): array {
        $text = trim((string) Arr::get($data, 'message.text', ''));
        $messageType = trim((string) Arr::get($data, 'message.type', 'text')) ?: 'text';
        $media = is_array($data['media'] ?? null) ? $data['media'] : null;

        return DB::transaction(function () use ($eventType, $messageId, $phone, $contactName, $data, $text, $messageType, $media): array {
            $openTask = $this->findOpenTriageTask($phone);
            $actor = $this->resolveAssignee();
            $comment = null;
            $attachment = null;

            if ($openTask === null) {
                $openTask = $this->createTriageTask($phone, $contactName, $data, $actor);
                $action = 'task_created';

                if ($media !== null && filled($media['download_url'] ?? null)) {
                    $commentBody = $this->formatMediaComment($contactName, $phone, $text, $media);
                    $comment = $this->createComment($openTask, $actor, $commentBody);
                    $attachment = $this->downloadAndAttachMedia($openTask, $comment, $actor, $media);
                }
            } else {
                $body = $media !== null && filled($media['download_url'] ?? null)
                    ? $this->formatMediaComment($contactName, $phone, $text, $media)
                    : $this->formatInboundComment($contactName, $phone, $messageType, $text);

                $comment = $this->createComment($openTask, $actor, $body);
                $action = 'comment_added';

                if ($media !== null && filled($media['download_url'] ?? null)) {
                    $attachment = $this->downloadAndAttachMedia($openTask, $comment, $actor, $media);
                }
            }

            $this->recordIdempotency($eventType, $messageId, $openTask, $comment);

            return [
                'idempotent' => false,
                'action' => $action,
                'task' => $openTask->fresh(['project', 'assignee', 'column']),
                'comment' => $comment,
                'attachment' => $attachment,
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{idempotent: bool, action: string, task: ?Task, comment: ?TaskComment, attachment: ?TaskAttachment}
     */
    private function handleMediaReady(
        string $eventType,
        string $messageId,
        string $phone,
        ?string $contactName,
        array $data,
    ): array {
        $text = trim((string) Arr::get($data, 'message.text', ''));
        $media = is_array($data['media'] ?? null) ? $data['media'] : [];

        return DB::transaction(function () use ($eventType, $messageId, $phone, $contactName, $data, $text, $media): array {
            $openTask = $this->findOpenTriageTask($phone);
            $actor = $this->resolveAssignee();

            if ($openTask === null) {
                $openTask = $this->createTriageTask($phone, $contactName, $data, $actor);
            }

            $commentBody = $this->formatMediaComment($contactName, $phone, $text, $media);
            $comment = $this->createComment($openTask, $actor, $commentBody);
            $attachment = filled($media['download_url'] ?? null)
                ? $this->downloadAndAttachMedia($openTask, $comment, $actor, $media)
                : null;

            $this->recordIdempotency($eventType, $messageId, $openTask, $comment);

            return [
                'idempotent' => false,
                'action' => 'media_attached',
                'task' => $openTask->fresh(['project', 'assignee', 'column']),
                'comment' => $comment,
                'attachment' => $attachment,
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{idempotent: bool, action: string, task: ?Task, comment: ?TaskComment, attachment: ?TaskAttachment}
     */
    private function handleEcho(
        string $eventType,
        string $messageId,
        string $phone,
        array $data,
    ): array {
        $text = trim((string) Arr::get($data, 'message.text', ''));
        $messageType = trim((string) Arr::get($data, 'message.type', 'text')) ?: 'text';

        return DB::transaction(function () use ($eventType, $messageId, $phone, $text, $messageType): array {
            $openTask = $this->findOpenTriageTask($phone);

            if ($openTask === null) {
                $this->recordIdempotency($eventType, $messageId, null, null);

                return [
                    'idempotent' => false,
                    'action' => 'ignored_no_open_card',
                    'task' => null,
                    'comment' => null,
                    'attachment' => null,
                ];
            }

            $actor = $this->resolveAssignee();
            $content = $text !== '' ? $text : "*(mensagem {$messageType} enviada via WhatsApp)*";
            $comment = $this->createComment(
                $openTask,
                $actor,
                "**[WhatsApp · Enviada pela equipe]**\n\n{$content}",
            );

            $this->recordIdempotency($eventType, $messageId, $openTask, $comment);

            return [
                'idempotent' => false,
                'action' => 'echo_comment_added',
                'task' => $openTask->fresh(['project', 'assignee', 'column']),
                'comment' => $comment,
                'attachment' => null,
            ];
        });
    }

    private function findOpenTriageTask(string $phone): ?Task
    {
        $closedKinds = ColumnKind::closedValues();

        $thread = WhatsAppTriageThread::query()
            ->where('phone_normalized', $phone)
            ->whereHas('task', function ($query) use ($closedKinds): void {
                $query->whereNull('completed_at')
                    ->whereHas('column', fn ($c) => $c->whereNotIn('kind', $closedKinds));
            })
            ->latest('id')
            ->first();

        return $thread?->task;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function createTriageTask(
        string $phone,
        ?string $contactName,
        array $data,
        ?User $assignee,
    ): Task {
        $project = $this->resolveProject($phone);
        $column = $this->resolveOpenColumn();
        $lastPos = (int) Task::query()->withTrashed()->where('board_column_id', $column->getKey())->max('position');

        $label = $contactName ?: $phone;
        $text = trim((string) Arr::get($data, 'message.text', ''));
        $messageType = trim((string) Arr::get($data, 'message.type', 'text')) ?: 'text';

        $descriptionLines = [
            '**Atendimento via WhatsApp**',
            "- **Contato:** {$label}",
            "- **Telefone:** `{$phone}`",
            '',
            $text !== '' ? $text : "*(mensagem do tipo `{$messageType}` recebida)*",
        ];

        $task = new Task([
            'title' => Str::limit("WhatsApp: {$label}", 160, ''),
            'description' => implode("\n", $descriptionLines),
            'priority' => TaskPriority::NORMAL,
            'visibility' => Visibility::INTERNAL,
        ]);

        $task->project()->associate($project);
        $task->board_column_id = $column->getKey();
        $task->position = $lastPos + 1;
        if ($assignee !== null) {
            $task->assignee()->associate($assignee);
            $task->creator()->associate($assignee);
        }
        $task->save();

        WhatsAppTriageThread::query()->create([
            'phone_normalized' => $phone,
            'account_phone_number_id' => Arr::get($data, 'account.phone_number_id'),
            'task_id' => $task->getKey(),
            'contact_name' => $contactName,
        ]);

        return $task;
    }

    private function resolveProject(string $phone): Project
    {
        $mapping = WhatsAppClientPhone::query()
            ->with(['client', 'project'])
            ->where('phone_normalized', $phone)
            ->first();

        if ($mapping !== null) {
            if ($mapping->project !== null && ! $mapping->project->isArchived()) {
                return $mapping->project;
            }

            $clientProject = Project::query()
                ->where('client_id', $mapping->client_id)
                ->whereNull('archived_at')
                ->orderBy('id')
                ->first();

            if ($clientProject !== null) {
                return $clientProject;
            }
        }

        // Fallback: match normalized phone directly on Client.phone
        $matchedClient = Client::query()
            ->whereNotNull('phone')
            ->get()
            ->first(fn (Client $c) => self::normalizePhone((string) $c->phone) === $phone);

        if ($matchedClient !== null) {
            $clientProject = Project::query()
                ->where('client_id', $matchedClient->getKey())
                ->whereNull('archived_at')
                ->orderBy('id')
                ->first();

            if ($clientProject !== null) {
                return $clientProject;
            }
        }

        // Unknown client -> "Nox — Operação e Comercial" (or configured UUID)
        $unknownUuid = trim((string) config('services.whatsapp_inbound.unknown_client_project_uuid', ''));
        if ($unknownUuid !== '') {
            $byUuid = Project::query()->where('uuid', $unknownUuid)->first();
            if ($byUuid !== null) {
                return $byUuid;
            }
        }

        $unknownName = (string) config('services.whatsapp_inbound.unknown_client_project_name', 'Nox — Operação e Comercial');
        $byName = Project::query()->where('name', $unknownName)->first();
        if ($byName !== null) {
            return $byName;
        }

        $fallback = Project::query()->whereNull('archived_at')->orderBy('id')->first();
        if ($fallback !== null) {
            return $fallback;
        }

        throw new \RuntimeException('Nenhum projeto disponível para criar o card de triagem WhatsApp.');
    }

    private function resolveOpenColumn(): BoardColumn
    {
        $column = BoardColumn::query()
            ->where('kind', ColumnKind::OPEN->value)
            ->orderBy('position')
            ->orderBy('id')
            ->first()
            ?? BoardColumn::query()
                ->whereNotIn('kind', ColumnKind::closedValues())
                ->orderBy('position')
                ->first();

        if ($column === null) {
            throw new \RuntimeException('Nenhuma coluna aberta encontrada no board do tenant.');
        }

        return $column;
    }

    private function resolveAssignee(): ?User
    {
        $uuid = trim((string) config('services.whatsapp_inbound.triage_assignee_uuid', ''));
        if ($uuid !== '') {
            $user = User::query()->where('uuid', $uuid)->first();
            if ($user !== null) {
                return $user;
            }
        }

        return null;
    }

    private function createComment(Task $task, ?User $actor, string $body): TaskComment
    {
        $comment = new TaskComment([
            'body' => $body,
            'visibility' => Visibility::INTERNAL,
        ]);
        $comment->source = OperationSource::API;
        $comment->task()->associate($task);
        if ($actor !== null) {
            $comment->author()->associate($actor);
        }
        $comment->save();

        return $comment;
    }

    /**
     * @param  array<string, mixed>  $media
     */
    private function downloadAndAttachMedia(
        Task $task,
        TaskComment $comment,
        ?User $actor,
        array $media,
    ): ?TaskAttachment {
        $url = (string) ($media['download_url'] ?? '');
        if ($url === '') {
            return null;
        }

        $timeout = max(5, (int) config('services.whatsapp_inbound.media_download_timeout', 30));
        $response = Http::timeout($timeout)->get($url);

        if (! $response->successful()) {
            return null;
        }

        $bytes = $response->body();
        $mimeType = (string) ($media['mime_type'] ?? $response->header('Content-Type') ?: 'application/octet-stream');
        $mimeType = trim(explode(';', $mimeType)[0]);

        $originalName = trim((string) ($media['filename'] ?? ''));
        if ($originalName === '') {
            $ext = match ($mimeType) {
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
                'audio/ogg' => 'ogg',
                'audio/mpeg' => 'mp3',
                'application/pdf' => 'pdf',
                default => 'bin',
            };
            $originalName = 'whatsapp-' . ($media['type'] ?? 'media') . '-' . Str::random(8) . '.' . $ext;
        }

        $storagePath = sprintf(
            'attachments/%s/%s/%s-%s',
            $task->tenant_id,
            $task->uuid,
            Str::uuid()->toString(),
            preg_replace('/[^A-Za-z0-9._-]/', '_', $originalName),
        );

        Storage::disk(self::ATTACHMENT_DISK)->put($storagePath, $bytes);

        $attachment = new TaskAttachment([
            'original_name' => mb_substr($originalName, 0, 255),
        ]);
        $attachment->visibility = Visibility::INTERNAL;
        $attachment->disk = self::ATTACHMENT_DISK;
        $attachment->path = $storagePath;
        $attachment->mime_type = $mimeType;
        $attachment->size = strlen($bytes);
        $attachment->task()->associate($task);
        $attachment->comment()->associate($comment);
        if ($actor !== null) {
            $attachment->uploader()->associate($actor);
        }
        $attachment->save();

        return $attachment;
    }

    private function formatInboundComment(?string $contactName, string $phone, string $type, string $text): string
    {
        $sender = $contactName ? "{$contactName} (`{$phone}`)" : "`{$phone}`";
        $content = $text !== '' ? $text : "*(mensagem do tipo `{$type}` recebida)*";

        return "**[WhatsApp · {$sender}]**\n\n{$content}";
    }

    /**
     * @param  array<string, mixed>  $media
     */
    private function formatMediaComment(?string $contactName, string $phone, string $text, array $media): string
    {
        $sender = $contactName ? "{$contactName} (`{$phone}`)" : "`{$phone}`";
        $mediaType = (string) ($media['type'] ?? 'mídia');
        $lines = ["**[WhatsApp · {$sender} · {$mediaType}]**"];

        if ($text !== '') {
            $lines[] = '';
            $lines[] = $text;
        }

        $transcription = trim((string) ($media['transcription'] ?? ''));
        if ($transcription !== '') {
            $lines[] = '';
            $lines[] = '**Transcrição do áudio:**';
            $lines[] = '> ' . str_replace("\n", "\n> ", $transcription);
        }

        return implode("\n", $lines);
    }

    private function recordIdempotency(string $eventType, string $messageId, ?Task $task, ?TaskComment $comment): void
    {
        if ($messageId === '') {
            return;
        }

        WhatsAppInboundEvent::query()->firstOrCreate(
            [
                'event_type' => $eventType,
                'external_message_id' => $messageId,
            ],
            [
                'task_id' => $task?->getKey(),
                'comment_id' => $comment?->getKey(),
            ],
        );
    }
}
