<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin-Plans module add-ons: a monthly price per module a shop can add on top
 * of its plan; the shop's add-ons; and the lines of a subscription invoice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('module_prices', function (Blueprint $table): void {
            $table->id();
            $table->string('module', 32)->unique();
            $table->unsignedInteger('price_usd_cents');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::table('tenants', function (Blueprint $table): void {
            $table->json('addon_modules')->default('[]');
        });

        Schema::table('subscription_invoices', function (Blueprint $table): void {
            $table->json('lines')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('subscription_invoices', function (Blueprint $table): void {
            $table->dropColumn('lines');
        });
        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropColumn('addon_modules');
        });
        Schema::dropIfExists('module_prices');
    }
};
