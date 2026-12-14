<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Self sign-up and the setup wizard: owners sign in with a phone number, one-time codes,
 * shop details the wizard collects, and receipt / kitchen printers per branch.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            // E.164, e.g. +85512345678. Owners who signed up themselves have a phone, maybe no email.
            $table->string('phone', 20)->nullable()->unique()->after('email');
            $table->timestamp('phone_verified_at')->nullable()->after('phone');
            $table->string('email')->nullable()->change();
        });

        Schema::table('tenants', function (Blueprint $table): void {
            $table->string('name_km')->nullable()->after('name');
            $table->string('logo_path')->nullable()->after('name_km');
            $table->boolean('vat_registered')->default(false);
            // Cash change: suggest riel first (and a $ + ៛ mix when it uses fewer notes).
            $table->boolean('change_khr_first')->default(true);
            // How the shop receives KHQR: {method, account_id, merchant_name, currencies[], expiry_minutes}.
            $table->jsonb('khqr')->nullable();
            // QR menu ordering: {pay_mode: counter|now, accept_mode: manual|auto}.
            $table->jsonb('qr_settings')->nullable();
            // Setup wizard progress: {done: [...], skipped: [...]}; onboarded_at when finished.
            $table->jsonb('onboarding')->nullable();
            $table->timestamp('onboarded_at')->nullable();
        });

        // Shops created before self sign-up never see the wizard.
        DB::table('tenants')->update(['onboarded_at' => now()]);

        Schema::table('branches', function (Blueprint $table): void {
            $table->string('province', 64)->nullable()->after('address');
        });

        Schema::create('otp_codes', function (Blueprint $table): void {
            $table->id();
            $table->string('phone', 20);
            $table->string('purpose', 16);   // signup, login, reset
            $table->string('channel', 16);   // sms, telegram
            $table->string('code_hash', 64); // HMAC of the code: the code itself is never stored
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamps();
            $table->index(['phone', 'purpose', 'created_at']);
        });

        Schema::create('printers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->string('name', 64);
            $table->string('connection', 16);           // wifi, bluetooth, usb, builtin
            $table->string('address', 128)->nullable(); // IP (wifi) or device address
            $table->unsignedSmallInteger('paper_width')->default(58); // mm: 58 or 80
            $table->string('prints', 16)->default('receipts');        // receipts, kitchen, both
            $table->boolean('auto_print')->default(true);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->index(['tenant_id', 'branch_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('printers');
        Schema::dropIfExists('otp_codes');
        Schema::table('branches', fn (Blueprint $table) => $table->dropColumn('province'));
        Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn([
            'name_km', 'logo_path', 'vat_registered', 'change_khr_first', 'khqr', 'qr_settings', 'onboarding', 'onboarded_at',
        ]));
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['phone', 'phone_verified_at']);
        });
    }
};
