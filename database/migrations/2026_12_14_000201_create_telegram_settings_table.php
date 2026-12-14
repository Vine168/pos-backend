<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->string('chat_id', 64);                 // Telegram chat / group / channel id
            $table->boolean('enabled')->default(true);
            $table->time('daily_summary_time')->default('22:00:00'); // branch local time
            $table->date('last_summary_for')->nullable();   // business date of the last summary sent
            $table->timestamps();

            $table->unique('branch_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_settings');
    }
};
