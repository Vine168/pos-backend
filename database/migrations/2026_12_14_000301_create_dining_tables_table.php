<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Restaurant tables ("dining_tables": `tables` would clash with SQL and Filament naming).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dining_tables', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->string('name', 64);          // e.g. "T1", "Terrace 3"
            $table->string('floor', 64)->nullable();
            $table->unsignedSmallInteger('seats')->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->boolean('active')->default(true);
            $table->softDeletes();
            $table->timestamps();

            $table->index(['tenant_id', 'branch_id']);
        });

        // A name is unique per branch among tables that are not deleted.
        DB::statement('create unique index dining_tables_branch_name_unique on dining_tables (branch_id, lower(name)) where deleted_at is null');

        Schema::table('orders', function (Blueprint $table): void {
            $table->foreign('table_id')->references('id')->on('dining_tables')->nullOnDelete();
            $table->index(['table_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropForeign(['table_id']);
            $table->dropIndex(['table_id', 'status']);
        });

        Schema::dropIfExists('dining_tables');
    }
};
