<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Módulo Finance (Fatia 2): contratos, regras de recorrência e controle
 * gerencial de cobrança nos lançamentos financeiros.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_contracts', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('client_id')->constrained('clients')->restrictOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->foreignId('account_id')->nullable()->constrained('finance_accounts')->nullOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('finance_categories')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 200);
            $table->decimal('amount', 14, 2);
            $table->string('billing_cycle', 20)->default('monthly');
            $table->string('status', 20)->default('active');
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->unsignedTinyInteger('due_day')->default(10);
            $table->timestamp('cancelled_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'client_id']);
            $table->index(['tenant_id', 'project_id']);
        });

        Schema::create('finance_recurrences', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('contract_id')->nullable()->constrained('finance_contracts')->nullOnDelete();
            $table->foreignId('account_id')->nullable()->constrained('finance_accounts')->nullOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('finance_categories')->nullOnDelete();
            $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 20);
            $table->string('description', 200);
            $table->decimal('amount', 14, 2);
            $table->string('frequency', 20)->default('monthly');
            $table->unsignedTinyInteger('due_day')->default(10);
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('last_generated_competence', 7)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tenant_id', 'is_active', 'type']);
            $table->index(['tenant_id', 'contract_id']);
        });

        Schema::table('finance_transactions', function (Blueprint $table): void {
            $table->foreignId('contract_id')->nullable()->after('project_id')->constrained('finance_contracts')->nullOnDelete();
            $table->foreignId('recurrence_id')->nullable()->after('contract_id')->constrained('finance_recurrences')->nullOnDelete();
            $table->string('competence_key', 7)->nullable()->after('competence_date');
            $table->string('billing_status', 20)->nullable()->after('status');
            $table->timestamp('billing_sent_at')->nullable()->after('billing_status');

            $table->unique(['tenant_id', 'recurrence_id', 'competence_key'], 'finance_tx_tenant_recurrence_competence_unique');
            $table->index(['tenant_id', 'contract_id']);
            $table->index(['tenant_id', 'billing_status']);
        });
    }

    public function down(): void
    {
        Schema::table('finance_transactions', function (Blueprint $table): void {
            $table->dropUnique('finance_tx_tenant_recurrence_competence_unique');
            $table->dropIndex(['tenant_id', 'contract_id']);
            $table->dropIndex(['tenant_id', 'billing_status']);
            $table->dropConstrainedForeignId('recurrence_id');
            $table->dropConstrainedForeignId('contract_id');
            $table->dropColumn(['competence_key', 'billing_status', 'billing_sent_at']);
        });

        Schema::dropIfExists('finance_recurrences');
        Schema::dropIfExists('finance_contracts');
    }
};
