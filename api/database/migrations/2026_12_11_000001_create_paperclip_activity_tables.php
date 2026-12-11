<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('paperclip_agents', function (Blueprint $table): void {
            $table->id();
            $table->string('paperclip_id', 120)->unique();
            $table->string('name', 160);
            $table->string('role', 80)->nullable();
            $table->string('title', 160)->nullable();
            $table->string('status', 32)->default('idle')->index();
            $table->string('reports_to', 120)->nullable()->index();
            $table->json('current_task')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
        });

        Schema::create('paperclip_runs', function (Blueprint $table): void {
            $table->string('id', 120)->primary();
            $table->string('agent_id', 120)->index();
            $table->string('status', 32)->index();
            $table->string('source', 64)->nullable();
            $table->timestamp('created_at_source')->nullable()->index();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->string('task_identifier', 80)->nullable();
            $table->string('task_title', 500)->nullable();
            $table->unsignedBigInteger('input_tokens')->default(0);
            $table->unsignedBigInteger('output_tokens')->default(0);
            $table->text('summary')->nullable();
            $table->timestamps();

            $table->index(['agent_id', 'created_at_source']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('paperclip_runs');
        Schema::dropIfExists('paperclip_agents');
    }
};
