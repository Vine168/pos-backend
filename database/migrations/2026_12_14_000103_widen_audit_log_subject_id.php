<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Orders, payments, shifts... have UUID keys (made by the POS), so audit log
 * subjects can no longer be bigint-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table): void {
            $table->string('subject_id', 36)->nullable()->change();
        });
    }

    public function down(): void
    {
        // Only safe while every subject id is numeric.
        Schema::table('audit_logs', function (Blueprint $table): void {
            $table->unsignedBigInteger('subject_id')->nullable()->change();
        });
    }
};
