<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Número comercial do CRM no WhatsApp e as conversas dos leads.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_whatsapp_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->string('phone_number_id', 64)->nullable();
            $table->uuid('falow_account_id')->nullable();
            $table->text('falow_token')->nullable();
            $table->foreignId('notify_user_id')->nullable()->constrained('users')->nullOnDelete();
            // Mensagens anteriores são ignoradas: ao conectar, o Falow repassa o histórico do aparelho.
            $table->timestamp('active_since')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->string('check_error', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('crm_whatsapp_messages', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('lead_id')->constrained('crm_leads')->cascadeOnDelete();
            $table->string('phone_number_id', 64);
            $table->string('external_id', 191);
            $table->string('falow_message_id', 64)->nullable();
            $table->string('author', 10); // lead|team|sdr
            $table->string('type', 40)->default('text');
            $table->text('body')->nullable();
            $table->text('transcription')->nullable();
            $table->string('status', 20)->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->unique(['tenant_id', 'external_id']);
            $table->index(['tenant_id', 'falow_message_id']);
            $table->index(['lead_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_whatsapp_messages');
        Schema::dropIfExists('crm_whatsapp_settings');
    }
};
