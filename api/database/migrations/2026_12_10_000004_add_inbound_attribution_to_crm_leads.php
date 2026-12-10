<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fatia 4: suporte a captação inbound via webhook assinado (external_ref idempotente e atribuição).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('crm_leads', function (Blueprint $table): void {
            $table->string('external_ref', 120)->nullable()->after('source');
            $table->json('attribution')->nullable()->after('notes');

            $table->unique(['tenant_id', 'external_ref'], 'crm_leads_tenant_external_ref_unique');
        });
    }

    public function down(): void
    {
        Schema::table('crm_leads', function (Blueprint $table): void {
            $table->dropUnique('crm_leads_tenant_external_ref_unique');
            $table->dropColumn(['external_ref', 'attribution']);
        });
    }
};
