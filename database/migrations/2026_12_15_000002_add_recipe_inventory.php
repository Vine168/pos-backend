<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ingredient inventory (BO-Inventory, BO-Stock-Adjust, BO-PO, BO-Product-Edit):
 * stock items in a base unit (ml, g, pcs …), their level per branch, a ledger of
 * every change, adjustments, suppliers, purchase orders, and recipes that take
 * stock items out when an item sells. Product-level stock (retail) is unchanged.
 * Also the per-item switches on BO-Product-Edit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('contact_name')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('telegram', 64)->nullable();      // @username or phone used on Telegram
            $table->string('payment_terms')->nullable();     // e.g. "cash on delivery"
            $table->unsignedSmallInteger('lead_time_days')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tenant_id', 'name']);
        });

        Schema::create('stock_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->jsonb('name');
            $table->string('unit', 8);                         // base unit: ml, g, pcs, can, bottle, bag, box, pack
            $table->integer('unit_cost_usd_cents')->nullable(); // last purchase cost per display unit (L, kg, pcs …)
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('reorder_point')->nullable(); // base units; a branch may override
            $table->boolean('made_in_house')->default(false);
            $table->boolean('active')->default(true);
            $table->integer('sort')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tenant_id', 'active']);
        });

        Schema::create('stock_item_levels', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stock_item_id')->constrained()->cascadeOnDelete();
            $table->bigInteger('qty')->default(0);             // base units; may go below 0 (sold before counted)
            $table->unsignedInteger('reorder_point')->nullable();
            $table->date('expires_on')->nullable();            // the soonest expiry on hand
            $table->timestamp('counted_at')->nullable();
            $table->foreignId('counted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['branch_id', 'stock_item_id']);
            $table->index(['tenant_id', 'branch_id']);
        });

        Schema::create('stock_adjustments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->string('reason', 16);                      // received, waste, count, transfer, staff_use
            $table->foreignId('to_branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->text('note')->nullable();
            $table->integer('value_usd_cents')->default(0);    // signed: stock value added or written off
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at');

            $table->index(['tenant_id', 'branch_id', 'created_at']);
        });

        Schema::create('purchase_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('number');                 // PO-0032, per shop
            $table->string('status', 16)->default('draft');    // draft, sent, received, cancelled
            $table->date('expected_on')->nullable();
            $table->integer('total_usd_cents')->default(0);
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'number']);
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('purchase_order_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stock_item_id')->constrained()->restrictOnDelete();
            $table->bigInteger('qty');                         // base units ordered
            $table->integer('unit_cost_usd_cents');            // per display unit
            $table->integer('line_total_usd_cents');
            $table->bigInteger('received_qty')->nullable();
            $table->integer('sort')->default(0);
        });

        Schema::create('stock_item_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stock_item_id')->constrained()->cascadeOnDelete();
            $table->string('type', 16);                        // sale, received, waste, count, transfer_out, transfer_in, staff_use
            $table->bigInteger('qty_change');
            $table->bigInteger('qty_after');
            $table->integer('value_usd_cents')->default(0);    // signed, at the item's cost then
            $table->foreignId('stock_adjustment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('purchase_order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('order_item_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamp('created_at');

            $table->index(['tenant_id', 'branch_id', 'created_at']);
            $table->index(['stock_item_id', 'type', 'created_at']);
            $table->index('order_id');
        });

        Schema::create('recipe_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->cascadeOnDelete(); // null: every size
            $table->foreignId('stock_item_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('qty');                     // base units per one sold
            $table->integer('sort')->default(0);
            $table->timestamps();

            $table->index(['product_id', 'variant_id']);
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->boolean('send_to_kitchen')->default(true)->after('show_on_qr_menu');
            $table->boolean('show_on_customer_display')->default(true)->after('send_to_kitchen');
        });

        Schema::table('branch_product', function (Blueprint $table): void {
            // "Sold out today": the flag clears itself once this passes (the branch's next business day).
            $table->timestamp('sold_out_until')->nullable()->after('sold_out');
        });
    }

    public function down(): void
    {
        Schema::table('branch_product', fn (Blueprint $table) => $table->dropColumn('sold_out_until'));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['send_to_kitchen', 'show_on_customer_display']));
        Schema::dropIfExists('recipe_lines');
        Schema::dropIfExists('stock_item_movements');
        Schema::dropIfExists('purchase_order_lines');
        Schema::dropIfExists('purchase_orders');
        Schema::dropIfExists('stock_adjustments');
        Schema::dropIfExists('stock_item_levels');
        Schema::dropIfExists('stock_items');
        Schema::dropIfExists('suppliers');
    }
};
