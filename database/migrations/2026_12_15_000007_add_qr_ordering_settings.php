<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * BO-QR-Settings / BO-QR-Codes: QR ordering on or off per branch; each code
 * is a table or the counter (take away) and remembers its last scan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table): void {
            $table->boolean('qr_ordering')->default(true);
        });

        Schema::table('qr_codes', function (Blueprint $table): void {
            $table->string('kind', 16)->default('table');
            $table->timestamp('last_scanned_at')->nullable();
        });

        // Codes made by onboarding before `kind` existed: the counter code has its own label.
        DB::table('qr_codes')->whereNull('table_id')
            ->whereIn('label', [trans('onboarding.qr.counter_label', [], 'en'), trans('onboarding.qr.counter_label', [], 'km')])
            ->update(['kind' => 'counter']);
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table): void {
            $table->dropColumn('qr_ordering');
        });

        Schema::table('qr_codes', function (Blueprint $table): void {
            $table->dropColumn(['kind', 'last_scanned_at']);
        });
    }
};
