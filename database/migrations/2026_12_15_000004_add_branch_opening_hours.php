<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Opening hours per branch and weekday (BO-Branches), e.g.
 * {"mon": {"open": "06:30", "close": "21:30"}, "sun": null}. A null day is
 * closed; no hours at all means the branch never closes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table): void {
            $table->json('opening_hours')->nullable()->after('business_day_cutoff');
        });
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table): void {
            $table->dropColumn('opening_hours');
        });
    }
};
