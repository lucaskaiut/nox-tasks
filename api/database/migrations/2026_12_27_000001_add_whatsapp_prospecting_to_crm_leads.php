<?php

use App\Modules\Crm\Support\BrazilianPhone;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lista de prospecção por WhatsApp: dados do estabelecimento, mensagem sugerida e registro do envio.
 * `phone_key` é o telefone normalizado (DDD + número), usado para não repetir contato.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('crm_leads', function (Blueprint $table): void {
            $table->string('phone_key', 11)->nullable()->after('phone');
            $table->string('segment', 80)->nullable()->after('source');
            $table->string('city', 80)->nullable()->after('segment');
            $table->string('website', 255)->nullable()->after('city');
            $table->string('source_url', 500)->nullable()->after('website');
            $table->text('whatsapp_message')->nullable()->after('notes');
            $table->timestamp('whatsapp_sent_at')->nullable()->after('last_activity_at');

            $table->index(['tenant_id', 'phone_key']);
            $table->index(['tenant_id', 'source', 'whatsapp_sent_at']);
        });

        DB::table('crm_leads')->whereNotNull('phone')->orderBy('id')->each(function (object $lead): void {
            DB::table('crm_leads')->where('id', $lead->id)->update(['phone_key' => BrazilianPhone::key($lead->phone)]);
        });
    }

    public function down(): void
    {
        Schema::table('crm_leads', function (Blueprint $table): void {
            $table->dropIndex(['tenant_id', 'phone_key']);
            $table->dropIndex(['tenant_id', 'source', 'whatsapp_sent_at']);
            $table->dropColumn(['phone_key', 'segment', 'city', 'website', 'source_url', 'whatsapp_message', 'whatsapp_sent_at']);
        });
    }
};
