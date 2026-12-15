<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Admin-Client / Admin-Support: offline changes a device sent that the server refused. Kept 30 days. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_errors', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('device_id')->nullable()->constrained()->nullOnDelete();
            $table->string('op', 32);
            $table->string('ref', 64)->nullable(); // order or shift id
            $table->string('code', 64);
            $table->string('message', 500);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['tenant_id', 'created_at']);
            $table->index(['device_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_errors');
    }
};
