<?php

declare(strict_types=1);

use App\Enums\EInvoiceStatus;
use App\Filament\Office\Resources\Orders\Pages\ViewOrder;
use App\Models\Order;
use App\Models\TaxDocument;
use App\Models\User;
use App\Services\EInvoicing\EInvoiceResult;
use App\Services\EInvoicing\EInvoiceSubmitter;
use Filament\Facades\Filament;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->world = world(['tax_rate_bp' => 1000, 'tax_inclusive' => true]);
    $this->menu = menu($this->world);
    $this->headers = deviceHeaders($this->world->device, $this->world->manager);
});

/** A paid order: latte (+pearl) and croissant = $5.75, VAT 10% included. */
function paidSale(array $headers, $menu): array
{
    $order = test()->postJson('/api/v1/orders', orderPayload([
        line($menu->latte, 1, ['modifier_ids' => [$menu->pearl->id]]), line($menu->croissant),
    ]), $headers)->assertCreated()->json('data');

    test()->postJson("/api/v1/orders/{$order['id']}/payments", ['id' => (string) Str::uuid(), 'method' => 'card', 'amount_usd_cents' => $order['total_usd_cents']], $headers)->assertCreated();

    return $order;
}

function shopIsVatRegistered($tenant): void
{
    $tenant->update(['vat_tin' => 'K001-901234567', 'legal_name' => ['en' => 'Kafe Test Co., Ltd.', 'km' => 'ក្រុមហ៊ុន កាហ្វេតេស្ត'], 'tax_address' => 'St. 51, Phnom Penh']);
}

it('issues a receipt once per paid order, with everything snapshotted', function () {
    $order = paidSale($this->headers, $this->menu);

    $receipt = $this->postJson("/api/v1/orders/{$order['id']}/tax-documents", [], $this->headers)
        ->assertCreated()
        ->assertJsonPath('data.type', 'receipt')
        ->assertJsonPath('data.number', 'RCT-000001')
        ->assertJsonPath('data.total_usd_cents', 575)
        ->assertJsonPath('data.total_khr', 23000)
        ->assertJsonPath('data.exchange_rate', 4000)
        ->assertJsonPath('data.tax_usd_cents', $order['tax_usd_cents'])
        ->assertJsonPath('data.lines.0.unit_price_usd_cents', 375)
        ->assertJsonPath('data.lines.0.options.0.en', 'Pearl')
        ->assertJsonPath('data.einvoice.status', 'none')
        ->json('data');

    // Asking again gives the same document; the menu changing later changes nothing.
    asTenant($this->world->tenant, fn () => $this->menu->croissant->update(['name' => ['en' => 'Renamed']]));
    $this->postJson("/api/v1/orders/{$order['id']}/tax-documents", [], $this->headers)->assertOk()->assertJsonPath('data.id', $receipt['id']);
    $this->getJson("/api/v1/orders/{$order['id']}/tax-documents", $this->headers)->assertJsonCount(1, 'data')->assertJsonPath('data.0.lines.1.name.en', 'Croissant');

    $next = paidSale($this->headers, $this->menu);
    $this->postJson("/api/v1/orders/{$next['id']}/tax-documents", [], $this->headers)->assertJsonPath('data.number', 'RCT-000002');

    // Each shop numbers its own documents from 1.
    $other = world();
    $otherHeaders = deviceHeaders($other->device, $other->manager);
    $sale = paidSale($otherHeaders, menu($other));
    $this->postJson("/api/v1/orders/{$sale['id']}/tax-documents", [], $otherHeaders)->assertJsonPath('data.number', 'RCT-000001');
});

it('issues a tax invoice to a business customer, only when the shop has its VAT TIN', function () {
    $order = paidSale($this->headers, $this->menu);
    $buyer = ['buyer' => ['name' => 'ABC Trading Co., Ltd.', 'vat_tin' => 'L001-100200300', 'address' => 'Phnom Penh']];

    $this->postJson("/api/v1/orders/{$order['id']}/tax-documents", $buyer, $this->headers)
        ->assertStatus(422)->assertJsonPath('code', 'TAX_IDENTITY_MISSING');

    shopIsVatRegistered($this->world->tenant);

    $this->postJson("/api/v1/orders/{$order['id']}/tax-documents", $buyer, $this->headers)
        ->assertCreated()
        ->assertJsonPath('data.type', 'invoice')
        ->assertJsonPath('data.number', 'INV-000001')
        ->assertJsonPath('data.seller.vat_tin', 'K001-901234567')
        ->assertJsonPath('data.seller.legal_name.km', 'ក្រុមហ៊ុន កាហ្វេតេស្ត')
        ->assertJsonPath('data.buyer.vat_tin', 'L001-100200300');

    // It is a tax invoice now: a receipt cannot be issued for it as well.
    $this->postJson("/api/v1/orders/{$order['id']}/tax-documents", [], $this->headers)
        ->assertStatus(409)->assertJsonPath('code', 'TAX_DOCUMENT_EXISTS');
});

it('only issues documents for paid orders of the branch', function () {
    $open = $this->postJson('/api/v1/orders', orderPayload([line($this->menu->croissant)]), $this->headers)->json('data');
    $this->postJson("/api/v1/orders/{$open['id']}/tax-documents", [], $this->headers)->assertStatus(409)->assertJsonPath('code', 'ORDER_NOT_PAID');

    $other = world();
    $otherHeaders = deviceHeaders($other->device, $other->manager);
    $this->postJson("/api/v1/orders/{$open['id']}/tax-documents", [], $otherHeaders)->assertNotFound();
});

it('issues a credit note for a refund of a documented sale, with its VAT share', function () {
    $order = paidSale($this->headers, $this->menu);
    $noDocument = paidSale($this->headers, $this->menu);
    $this->postJson("/api/v1/orders/{$order['id']}/tax-documents", [], $this->headers)->assertCreated();

    $refund = fn (string $orderId) => $this->postJson("/api/v1/orders/{$orderId}/refunds", ['id' => (string) Str::uuid(), 'amount_usd_cents' => 220, 'method' => 'other', 'reason' => 'cold coffee'], $this->headers)->assertCreated();
    $refund($order['id']);
    $refund($noDocument['id']);

    $notes = asTenant($this->world->tenant, fn () => TaxDocument::query()->where('type', 'credit_note')->get());
    expect($notes)->toHaveCount(1)
        ->and($notes[0]->number)->toBe('CN-000001')
        ->and($notes[0]->order_id)->toBe($order['id'])
        ->and($notes[0]->total_usd_cents)->toBe(220)
        ->and($notes[0]->tax_usd_cents)->toBe(20) // 220 × 52 / 575 → 19.9
        ->and($notes[0]->total_khr)->toBe(8800)
        ->and($notes[0]->lines[0]['reason'])->toBe('cold coffee')
        ->and($notes[0]->original->type->value)->toBe('receipt');
});

it('never changes or deletes an issued document, except its e-invoicing state', function () {
    $order = paidSale($this->headers, $this->menu);
    $id = $this->postJson("/api/v1/orders/{$order['id']}/tax-documents", [], $this->headers)->json('data.id');

    asTenant($this->world->tenant, function () use ($id) {
        $document = TaxDocument::query()->findOrFail($id);

        expect(fn () => $document->update(['total_usd_cents' => 1]))->toThrow(LogicException::class)
            ->and(fn () => $document->fresh()->delete())->toThrow(LogicException::class);

        $document->fresh()->update(['einvoice_status' => EInvoiceStatus::Pending]);
        expect($document->fresh()->einvoice_status)->toBe(EInvoiceStatus::Pending)->and($document->fresh()->total_usd_cents)->toBe(575);
    });
});

it('hands documents to the e-invoicing driver when one is enabled', function () {
    app()->instance(EInvoiceSubmitter::class, new class implements EInvoiceSubmitter
    {
        public function enabled(): bool
        {
            return true;
        }

        public function submit(TaxDocument $document): EInvoiceResult
        {
            return new EInvoiceResult(EInvoiceStatus::Accepted, 'CAM-'.$document->number);
        }
    });

    $order = paidSale($this->headers, $this->menu);
    $id = $this->postJson("/api/v1/orders/{$order['id']}/tax-documents", [], $this->headers)->assertCreated()->json('data.id');

    $document = asTenant($this->world->tenant, fn () => TaxDocument::query()->findOrFail($id));
    expect($document->einvoice_status)->toBe(EInvoiceStatus::Accepted)
        ->and($document->einvoice_reference)->toBe('CAM-RCT-000001')
        ->and($document->einvoice_attempts)->toBe(1);
});

it('lets the office issue and print tax invoices, for its own shop only', function () {
    shopIsVatRegistered($this->world->tenant);
    $sale = paidSale($this->headers, $this->menu);
    $owner = User::factory()->forTenant($this->world->tenant)->create(['locale' => 'en']);

    Filament::setCurrentPanel(Filament::getPanel('office'));
    $this->actingAs($owner);
    tenancy()->set($this->world->tenant->id);

    Livewire::test(ViewOrder::class, ['record' => $sale['id']])
        ->callAction('issueTaxDocument', ['name' => 'ABC Trading', 'vat_tin' => 'L001-100200300'])
        ->assertHasNoActionErrors();

    $invoice = TaxDocument::query()->sole();
    expect($invoice->type->value)->toBe('invoice')->and($invoice->issued_by_user_id)->toBe($owner->id);
    tenancy()->forget();

    $this->get("/print/tax-documents/{$invoice->id}")
        ->assertOk()->assertSee('INV-000001')->assertSee('វិក្កយបត្រអាករ / Tax invoice')->assertSee('ABC Trading')->assertSee('៛23,000');

    $stranger = User::factory()->forTenant(world()->tenant)->create();
    $this->actingAs($stranger)->get("/print/tax-documents/{$invoice->id}")->assertNotFound();

    auth()->logout();
    $this->get("/print/tax-documents/{$invoice->id}")->assertForbidden();
});

it('works with any e-invoicing setting an .env may hold', function (?string $value) {
    config(['einvoice.driver' => $value]);
    app()->forgetInstance(EInvoiceSubmitter::class);

    expect(app(EInvoiceSubmitter::class)->enabled())->toBeFalse();
})->with([null, '', 'none']);
