<?php

declare(strict_types=1);

use App\Filament\Office\Resources\Products\Pages\ListProducts;
use App\Models\AuditLog;
use App\Models\BranchProduct;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    $this->world = world();
    $this->menu = menu($this->world);
    $this->other = world();
    $this->theirs = menu($this->other);

    $this->owner = User::factory()->forTenant($this->world->tenant)->create();
    Filament::setCurrentPanel(Filament::getPanel('office'));
    $this->actingAs($this->owner);
    tenancy()->set($this->world->tenant->id);
});

it('lists the shop items with both names, riel and status', function () {
    $this->menu->croissant->update(['active' => false]);

    Livewire::test(ListProducts::class)
        ->assertOk()
        ->assertSee(__('office.nav.menu'))
        ->assertCanSeeTableRecords([$this->menu->latte, $this->menu->croissant])
        ->assertCanNotSeeTableRecords([$this->theirs->latte])
        ->assertSee('Iced latte')
        ->assertSee('$3.50')
        ->assertSee(__('products.statuses.on_sale'))
        ->assertSee(__('products.statuses.hidden'));
});

it('filters by status and finds items by barcode', function () {
    BranchProduct::query()->forceCreate([
        'tenant_id' => $this->world->tenant->id,
        'branch_id' => $this->world->branch->id,
        'product_id' => $this->menu->latte->id,
        'sold_out' => true,
    ]);
    $this->menu->croissant->update(['barcode' => '8850000000017']);

    Livewire::test(ListProducts::class)
        ->filterTable('status', 'sold_out')
        ->assertCanSeeTableRecords([$this->menu->latte])
        ->assertCanNotSeeTableRecords([$this->menu->croissant])
        ->removeTableFilters()
        ->searchTable('8850000000017')
        ->assertCanSeeTableRecords([$this->menu->croissant])
        ->assertCanNotSeeTableRecords([$this->menu->latte]);
});

it('changes the price of selected items and audits it', function () {
    $this->menu->latte->update(['price_khr' => 14000]);

    Livewire::test(ListProducts::class)
        ->callTableBulkAction('change_price', [$this->menu->latte, $this->menu->croissant], ['price_usd_cents' => '2.75'])
        ->assertHasNoTableBulkActionErrors();

    expect($this->menu->latte->fresh())->price_usd_cents->toBe(275)->price_khr->toBeNull()
        ->and($this->menu->croissant->fresh()->price_usd_cents)->toBe(275)
        ->and(AuditLog::query()->where('action', 'product.price_changed')->count())->toBe(2);
});

it('moves items to a category and marks them available', function () {
    $tea = Category::query()->create(['name' => ['en' => 'Tea', 'km' => 'តែ'], 'sort' => 9]);
    $this->menu->latte->update(['active' => false]);

    Livewire::test(ListProducts::class)
        ->callTableBulkAction('move_category', [$this->menu->latte], ['category_id' => $tea->id])
        ->callTableBulkAction('mark_available', [$this->menu->latte]);

    expect($this->menu->latte->fresh())->category_id->toBe($tea->id)->active->toBeTrue();
});

it('shows deleted items only under the deleted status', function () {
    $this->menu->croissant->delete();

    Livewire::test(ListProducts::class)
        ->assertCanNotSeeTableRecords([$this->menu->croissant])
        ->filterTable('status', 'deleted')
        ->assertCanSeeTableRecords([Product::withTrashed()->find($this->menu->croissant->id)])
        ->assertCanNotSeeTableRecords([$this->menu->latte]);
});
