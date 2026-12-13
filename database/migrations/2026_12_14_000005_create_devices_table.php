<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('devices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('type', 32)->default('pos');
            // sha256 of the one-time pairing code shown in /office (the code itself is never stored)
            $table->string('pairing_code_hash', 64)->nullable()->unique();
            $table->timestamp('pairing_code_expires_at')->nullable();
            $table->timestamp('paired_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->jsonb('meta')->nullable(); // user agent / app version reported when pairing
            $table->timestamps();

            $table->index(['tenant_id', 'branch_id']);
        });

        Schema::create('staff_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('device_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('started_at');
            $table->timestamp('last_activity_at');
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->index(['device_id', 'ended_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_sessions');
        Schema::dropIfExists('devices');
    }
};
