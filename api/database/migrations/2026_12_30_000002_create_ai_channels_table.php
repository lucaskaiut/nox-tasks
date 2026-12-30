<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Canais de IA: cada um aponta para um gateway (driver) com a própria credencial.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_channels', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('driver', 40);
            $table->string('model', 80);
            $table->text('credential')->nullable();
            $table->timestamp('credential_expires_at')->nullable();
            $table->unsignedSmallInteger('credential_warned_days')->nullable();
            $table->foreignId('credential_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamp('checked_at')->nullable();
            $table->boolean('check_ok')->nullable();
            $table->string('check_message', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_channels');
    }
};
