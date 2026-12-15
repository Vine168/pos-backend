<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Requests from shops to the platform team (Admin-Support inbox): plan
 * changes asked for in Subscription & billing, and later in-app / Telegram help.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_tickets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 32)->default('question');
            $table->string('source', 16)->default('app');
            $table->string('subject');
            $table->text('body')->nullable();
            $table->string('status', 16)->default('open');
            $table->json('meta')->nullable();
            $table->timestamp('solved_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_tickets');
    }
};
