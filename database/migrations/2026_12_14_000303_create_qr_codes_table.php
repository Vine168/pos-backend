<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Printed QR codes of the QR menu (qr_menu module): one per branch, or per table.
 * The code is the only secret in the public URL /m/{code}; regenerate it to
 * retire a printed sticker.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qr_codes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('table_id')->nullable()->constrained('dining_tables')->nullOnDelete();
            $table->string('code', 32)->unique(); // globally unique: the menu URL has no tenant in it
            $table->string('label', 64)->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index(['tenant_id', 'branch_id']);
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->foreignId('qr_code_id')->nullable()->after('table_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('qr_code_id');
        });

        Schema::dropIfExists('qr_codes');
    }
};
