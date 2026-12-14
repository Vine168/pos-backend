<?php

declare(strict_types=1);

use App\Actions\Billing\StartSubscription;
use App\Enums\Module;
use App\Enums\StockMovementType;
use App\Models\DiningTable;
use App\Models\Plan;
use App\Models\QrCode;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\Subscription;
use App\Models\SubscriptionInvoice;
use App\Services\Stock\StockLedger;

/*
| Tables, QR codes, stock and billing of one shop are invisible to another.
*/

beforeEach(function () {
    $this->a = world(['modules' => Module::values()]);
    $this->b = world(['modules' => Module::values()]);
    $menu = menu($this->a);

    asTenant($this->a->tenant, function () use ($menu) {
        $table = DiningTable::factory()->create(['branch_id' => $this->a->branch->id]);
        QrCode::factory()->create(['branch_id' => $this->a->branch->id, 'table_id' => $table->id]);
        app(StockLedger::class)->move($this->a->branch->id, $menu->latte->id, null, 5, StockMovementType::Receive);
    });
    app(StartSubscription::class)->handle($this->a->tenant, Plan::factory()->create());
});

it('scopes every Phase 5 model to its tenant', function (string $model) {
    expect(asTenant($this->a->tenant, fn () => $model::query()->count()))->toBeGreaterThan(0)
        ->and(asTenant($this->b->tenant, fn () => $model::query()->count()))->toBe(0);
})->with([DiningTable::class, QrCode::class, StockLevel::class, StockMovement::class, Subscription::class, SubscriptionInvoice::class]);

it('does not show another shop its tables, stock or QR menu orders', function () {
    $b = deviceHeaders($this->b->device);

    $this->getJson('/api/v1/tables', $b)->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/stock', $b)->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/kitchen/tickets', $b)->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/bootstrap', $b)->assertOk()->assertJsonCount(0, 'tables')->assertJsonCount(0, 'stock');
});
