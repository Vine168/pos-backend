<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BO-Settings / BO-Receipt:
 * - tenants.preferences: languages (back office default, which name shows first);
 * - tenants.receipt: the receipt template (paper, language, what to show, footer);
 * - telegram_settings.include: the parts the daily summary contains (list).
 * Null everywhere means the defaults.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->json('preferences')->nullable();
            $table->json('receipt')->nullable();
        });

        Schema::table('telegram_settings', function (Blueprint $table): void {
            $table->json('include')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropColumn(['preferences', 'receipt']);
        });

        Schema::table('telegram_settings', function (Blueprint $table): void {
            $table->dropColumn('include');
        });
    }
};
