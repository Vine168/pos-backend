<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('business_type', 32)->default('cafe');
            $table->string('default_currency', 3)->default('usd');
            // KHR rounding rule for display and cash change (unit ៛1/100/500/1000, mode half_up/up/down)
            $table->unsignedInteger('khr_rounding_unit')->default(100);
            $table->string('khr_rounding_mode', 16)->default('half_up');
            // Percentages in basis points (10% = 1000). Prices are tax-inclusive when tax_inclusive is true.
            $table->unsignedInteger('tax_rate_bp')->default(0);
            $table->boolean('tax_inclusive')->default(true);
            $table->unsignedInteger('service_charge_bp')->default(0);
            // Discounts above this need manager role or manager PIN approval.
            $table->unsignedInteger('cashier_discount_limit_bp')->default(1000);
            $table->jsonb('modules');
            $table->string('status', 16)->default('active')->index();
            $table->string('timezone', 64)->default('Asia/Phnom_Penh');
            $table->string('locale', 5)->default('km');
            $table->timestamp('suspended_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};
