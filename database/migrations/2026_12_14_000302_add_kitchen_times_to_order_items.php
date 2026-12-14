<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kitchen tickets: when a line went to the kitchen and when its kitchen status
 * last changed (lines are rewritten on every order save, so these are carried over).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table): void {
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('kitchen_updated_at')->nullable();
        });

        // The kitchen screen only ever looks at lines still being made.
        DB::statement("create index order_items_kitchen_active on order_items (order_id) where kitchen_status in ('sent', 'preparing', 'ready')");
    }

    public function down(): void
    {
        DB::statement('drop index if exists order_items_kitchen_active');

        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropColumn(['sent_at', 'kitchen_updated_at']);
        });
    }
};
