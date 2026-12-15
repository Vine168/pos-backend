<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Admin-Subscriptions "Remind": when the shop was last reminded of an unpaid invoice. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_invoices', function (Blueprint $table): void {
            $table->timestamp('reminded_at')->nullable();
            $table->unsignedSmallInteger('reminders_sent')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('subscription_invoices', function (Blueprint $table): void {
            $table->dropColumn(['reminded_at', 'reminders_sent']);
        });
    }
};
