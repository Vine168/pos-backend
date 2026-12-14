<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * E-invoicing readiness (CamInvoice): the shop's tax identity, and immutable,
 * gap-free tax documents (receipts, tax invoices, credit notes) holding full
 * snapshots of seller, buyer, lines and totals. Submission to the tax
 * authority goes through App\Services\EInvoicing\EInvoiceSubmitter; only the
 * einvoice_* columns change after a document is issued.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->string('vat_tin', 32)->nullable()->after('name');   // VAT TIN as registered with the GDT
            $table->jsonb('legal_name')->nullable()->after('vat_tin');  // {"km","en"} registered name
            $table->text('tax_address')->nullable()->after('legal_name');
        });

        Schema::create('tax_document_sequences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('type', 16);
            $table->unsignedBigInteger('last_number')->default(0);

            $table->unique(['tenant_id', 'type']);
        });

        Schema::create('tax_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('order_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('refund_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->foreignId('original_id')->nullable()->constrained('tax_documents')->restrictOnDelete(); // credit note → invoice
            $table->string('type', 16);                  // receipt, invoice, credit_note
            $table->unsignedBigInteger('sequence');
            $table->string('number', 32);                // e.g. INV-000042
            $table->timestamp('issued_at');
            $table->jsonb('seller');                     // legal name, VAT TIN, address, branch
            $table->jsonb('buyer')->nullable();          // name, VAT TIN, address, phone (B2B)
            $table->jsonb('lines');                      // name, qty, unit price, total (USD cents)
            $table->integer('subtotal_usd_cents');
            $table->integer('discount_usd_cents');
            $table->integer('service_usd_cents');
            $table->integer('tax_usd_cents');
            $table->integer('total_usd_cents');
            $table->integer('total_khr');
            $table->unsignedInteger('exchange_rate');    // riel per dollar used for the KHR amounts
            $table->unsignedInteger('tax_rate_bp');
            $table->boolean('tax_inclusive');
            $table->foreignId('issued_by_staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->foreignId('issued_by_user_id')->nullable()->constrained('users')->nullOnDelete();

            // E-invoicing (CamInvoice) submission state — the only mutable part.
            $table->string('einvoice_status', 16)->default('none');
            $table->string('einvoice_reference')->nullable();
            $table->timestamp('einvoice_submitted_at')->nullable();
            $table->text('einvoice_error')->nullable();
            $table->unsignedSmallInteger('einvoice_attempts')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'type', 'sequence']);
            $table->index(['tenant_id', 'issued_at']);
            $table->index('order_id');
            $table->index('einvoice_status');
        });

        // One receipt or tax invoice per order (credit notes are per refund).
        DB::statement("create unique index tax_documents_one_per_order on tax_documents (order_id) where type in ('receipt', 'invoice')");
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_documents');
        Schema::dropIfExists('tax_document_sequences');
        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropColumn(['vat_tin', 'legal_name', 'tax_address']);
        });
    }
};
