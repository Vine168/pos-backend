<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Retail stock (retail module), per branch, for products with `track_stock`.
 * Quantities are whole units. stock_movements is the ledger (append-only);
 * stock_levels holds the running quantity, changed only by App\Services\Stock\StockLedger.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_levels', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->cascadeOnDelete();
            $table->integer('qty')->default(0);              // may go below 0 (sold before it was received)
            $table->unsignedInteger('low_stock_threshold')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'branch_id']);
        });

        // One level per branch + product + variant (no variant = 0).
        DB::statement('create unique index stock_levels_item_unique on stock_levels (branch_id, product_id, (coalesce(variant_id, 0)))');

        Schema::create('stock_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->cascadeOnDelete();
            $table->string('type', 16);                     // sale, receive, adjust, count, return
            $table->integer('qty_change');
            $table->integer('qty_after');
            $table->integer('unit_cost_usd_cents')->nullable(); // receiving
            $table->string('note')->nullable();
            $table->foreignUuid('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('order_item_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamp('created_at');

            $table->index(['tenant_id', 'branch_id', 'created_at']);
            $table->index(['product_id', 'variant_id']);
            $table->index('order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_levels');
    }
};
