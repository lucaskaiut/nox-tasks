<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_client_phones', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('phone_normalized', 32);
            $table->string('label', 120)->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'phone_normalized']);
            $table->index(['tenant_id', 'client_id']);
        });

        Schema::create('whatsapp_triage_threads', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('phone_normalized', 32);
            $table->string('account_phone_number_id', 64)->nullable();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->string('contact_name', 160)->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'phone_normalized']);
        });

        Schema::create('whatsapp_inbound_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('event_type', 64);
            $table->string('external_message_id', 191);
            $table->foreignId('task_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('comment_id')->nullable()->constrained('task_comments')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'event_type', 'external_message_id'], 'wa_inbound_events_tenant_event_msg_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_inbound_events');
        Schema::dropIfExists('whatsapp_triage_threads');
        Schema::dropIfExists('whatsapp_client_phones');
    }
};
