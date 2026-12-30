<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SDR automático: configuração, situação de cada conversa e registro de cada decisão da IA.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_sdr_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('ai_channel_id')->nullable()->constrained('ai_channels')->nullOnDelete();
            $table->boolean('enabled')->default(false);
            $table->string('mode', 10)->default('draft'); // draft|auto
            $table->text('instructions')->nullable();
            $table->json('offers')->nullable();
            $table->unsignedSmallInteger('max_replies_per_lead')->default(15);
            $table->unsignedSmallInteger('max_replies_per_day')->default(100);
            $table->timestamps();
        });

        Schema::create('crm_sdr_conversations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('lead_id')->unique()->constrained('crm_leads')->cascadeOnDelete();
            $table->string('state', 20); // active|paused|handed_off|closed|opted_out
            $table->string('reason', 500)->nullable();
            $table->text('summary')->nullable();
            // Muda a cada retomada: permite responder de novo a uma mensagem que tinha parado.
            $table->unsignedInteger('round')->default(1);
            $table->timestamps();

            $table->index(['tenant_id', 'state']);
        });

        Schema::create('crm_sdr_runs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('lead_id')->constrained('crm_leads')->cascadeOnDelete();
            $table->foreignId('trigger_message_id')->constrained('crm_whatsapp_messages')->cascadeOnDelete();
            $table->unsignedInteger('round');
            $table->string('status', 20); // processing|draft|sending|sent|skipped|handed_off|discarded|superseded|failed
            $table->string('action', 20)->nullable();
            $table->text('text')->nullable();
            $table->string('reason', 500)->nullable();
            $table->boolean('closes')->default(false);
            $table->string('warning', 500)->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('model', 80)->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->foreignId('message_id')->nullable()->constrained('crm_whatsapp_messages')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // Uma resposta por mensagem, mesmo com aviso repetido ou nova tentativa.
            $table->unique(['lead_id', 'trigger_message_id', 'round']);
            $table->index(['tenant_id', 'status']);
        });

        Schema::table('crm_whatsapp_messages', function (Blueprint $table): void {
            // Número como o WhatsApp conhece, com ou sem o nono dígito: a resposta volta para ele.
            $table->string('contact_phone', 32)->nullable()->after('phone_number_id');
        });
    }

    public function down(): void
    {
        Schema::table('crm_whatsapp_messages', fn (Blueprint $table) => $table->dropColumn('contact_phone'));
        Schema::dropIfExists('crm_sdr_runs');
        Schema::dropIfExists('crm_sdr_conversations');
        Schema::dropIfExists('crm_sdr_settings');
    }
};
