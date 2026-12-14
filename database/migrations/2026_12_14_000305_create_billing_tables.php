<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SaaS billing: platform plans, one subscription per shop, and the platform's
 * invoices to shops (paid by bank transfer etc. and marked paid by an admin;
 * no online collection). Amounts are USD cents.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 32)->unique();
            $table->jsonb('name');                       // {"en","km"}
            $table->integer('price_usd_cents');          // per interval
            $table->string('interval', 8)->default('month');
            $table->jsonb('modules');                    // modules the plan includes (core always)
            $table->unsignedInteger('max_branches')->nullable(); // null = unlimited
            $table->unsignedInteger('max_devices')->nullable();
            $table->unsignedInteger('trial_days')->default(0);
            $table->boolean('active')->default(true);
            $table->integer('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->string('status', 16);                // trialing, active, past_due, suspended, cancelled
            $table->date('current_period_start');
            $table->date('current_period_end');          // exclusive: the next period starts on this day
            $table->date('trial_ends_at')->nullable();
            $table->boolean('cancel_at_period_end')->default(false);
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index('status');
        });

        Schema::create('subscription_invoices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->nullable()->constrained()->nullOnDelete();
            $table->string('number', 32)->unique();      // platform-wide, e.g. SUB-000123
            $table->jsonb('plan_name');                  // snapshot
            $table->date('period_start');
            $table->date('period_end');
            $table->integer('amount_usd_cents');
            $table->string('status', 8)->default('open'); // open, paid, void
            $table->date('issued_on');
            $table->date('due_on');
            $table->timestamp('paid_at')->nullable();
            $table->string('paid_method', 32)->nullable();
            $table->string('paid_reference')->nullable();
            $table->foreignId('marked_paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['subscription_id', 'period_start']);
            $table->index(['tenant_id', 'status']);
        });

        // Invoice numbers, platform-wide; owned by the table so it goes when the table does.
        DB::statement('create sequence if not exists subscription_invoice_number_seq owned by subscription_invoices.number');

        Schema::table('tenants', function (Blueprint $table): void {
            // Why a shop is suspended: billing (lifted when paid), cancelled, or manual (by an admin).
            $table->string('suspension_reason', 16)->nullable()->after('suspended_at');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropColumn('suspension_reason');
        });
        Schema::dropIfExists('subscription_invoices');
        DB::statement('drop sequence if exists subscription_invoice_number_seq');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('plans');
    }
};
