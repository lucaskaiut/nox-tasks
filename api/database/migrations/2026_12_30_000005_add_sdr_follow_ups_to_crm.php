<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Follow-ups que o SDR agenda e envia sozinho.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('crm_follow_ups', function (Blueprint $table): void {
            // Vazio: follow-up de uma pessoa.
            $table->string('kind', 20)->nullable()->after('notes');
            // De quando se contam os 3 e os 7 dias.
            $table->timestamp('anchor_at')->nullable()->after('due_at');
            $table->timestamp('sending_at')->nullable()->after('completed_at');
            $table->foreignId('message_id')->nullable()->after('sending_at')->constrained('crm_whatsapp_messages')->nullOnDelete();
            $table->index(['kind', 'due_at']);
        });
        Schema::table('crm_sdr_runs', fn (Blueprint $table) => $table->timestamp('call_back_at')->nullable()->after('closes'));
        Schema::table('crm_sdr_settings', fn (Blueprint $table) => $table->boolean('follow_ups')->default(true)->after('mode'));
    }

    public function down(): void
    {
        Schema::table('crm_sdr_settings', fn (Blueprint $table) => $table->dropColumn('follow_ups'));
        Schema::table('crm_sdr_runs', fn (Blueprint $table) => $table->dropColumn('call_back_at'));
        Schema::table('crm_follow_ups', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('message_id');
            $table->dropIndex(['kind', 'due_at']);
            $table->dropColumn(['kind', 'anchor_at', 'sending_at']);
        });
    }
};
