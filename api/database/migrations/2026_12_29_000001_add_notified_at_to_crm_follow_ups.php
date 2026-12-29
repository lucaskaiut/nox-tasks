<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('crm_follow_ups', function (Blueprint $table): void {
            $table->timestamp('notified_at')->nullable()->after('completed_at');
            $table->index(['notified_at', 'due_at']);
        });

        // Os que já venceram não geram aviso retroativo.
        DB::table('crm_follow_ups')->where('due_at', '<', now())->update(['notified_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('crm_follow_ups', function (Blueprint $table): void {
            $table->dropIndex(['notified_at', 'due_at']);
            $table->dropColumn('notified_at');
        });
    }
};
