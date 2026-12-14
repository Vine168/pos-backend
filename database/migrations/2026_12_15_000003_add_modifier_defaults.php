<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The shop's default option in a modifier group (BO-Menu-Structure "Default",
 * POS-Modifiers "shop default 70%"): picked already when the sheet opens.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('modifiers', function (Blueprint $table): void {
            $table->boolean('is_default')->default(false)->after('price_khr');
        });
    }

    public function down(): void
    {
        Schema::table('modifiers', fn (Blueprint $table) => $table->dropColumn('is_default'));
    }
};
