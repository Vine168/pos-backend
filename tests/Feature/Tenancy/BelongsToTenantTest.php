<?php

declare(strict_types=1);

use App\Exceptions\MissingTenantContextException;
use App\Exceptions\TenantMismatchException;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\TenantItem;

const TENANT_A = 1;
const TENANT_B = 2;

beforeEach(function () {
    TenantItem::createTable();
    $this->tenancy = app(TenantContext::class);

    // Seed rows for both tenants directly, bypassing the model on purpose.
    DB::table('test_tenant_items')->insert([
        ['tenant_id' => TENANT_A, 'name' => 'A latte'],
        ['tenant_id' => TENANT_A, 'name' => 'A tea'],
        ['tenant_id' => TENANT_B, 'name' => 'B secret'],
    ]);
    $this->bItemId = (int) DB::table('test_tenant_items')->where('tenant_id', TENANT_B)->value('id');
});

describe('reading', function () {
    it('only returns the current tenant rows', function () {
        $this->tenancy->set(TENANT_A);

        expect(TenantItem::query()->pluck('name')->sort()->values()->all())->toBe(['A latte', 'A tea'])
            ->and(TenantItem::query()->count())->toBe(2);
    });

    it('cannot find another tenant row by id', function () {
        $this->tenancy->set(TENANT_A);

        expect(TenantItem::query()->find($this->bItemId))->toBeNull();
        expect(fn () => TenantItem::query()->findOrFail($this->bItemId))
            ->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);
    });

    it('cannot reach another tenant through where clauses', function () {
        $this->tenancy->set(TENANT_A);

        expect(TenantItem::query()->where('tenant_id', TENANT_B)->count())->toBe(0)
            ->and(TenantItem::query()->where('name', 'B secret')->orWhere('id', $this->bItemId)->count())->toBe(0);
    });

    it('fails closed when no tenant is set', function () {
        expect(fn () => TenantItem::query()->count())->toThrow(MissingTenantContextException::class);
    });

    it('sees every tenant only inside withoutTenancy', function () {
        $all = $this->tenancy->withoutTenancy(fn () => TenantItem::query()->count());

        expect($all)->toBe(3)
            ->and(fn () => TenantItem::query()->count())->toThrow(MissingTenantContextException::class);
    });
});

describe('creating', function () {
    it('fills tenant_id from the context', function () {
        $this->tenancy->set(TENANT_B);

        $item = TenantItem::query()->create(['name' => 'B new']);

        expect($item->tenant_id)->toBe(TENANT_B);
        $this->assertDatabaseHas('test_tenant_items', ['id' => $item->id, 'tenant_id' => TENANT_B]);
    });

    it('refuses to create a row for another tenant', function () {
        $this->tenancy->set(TENANT_A);

        expect(fn () => TenantItem::query()->create(['tenant_id' => TENANT_B, 'name' => 'sneaky']))
            ->toThrow(TenantMismatchException::class);
        $this->assertDatabaseMissing('test_tenant_items', ['name' => 'sneaky']);
    });

    it('accepts an explicit tenant_id equal to the context', function () {
        $this->tenancy->set(TENANT_A);

        expect(TenantItem::query()->create(['tenant_id' => TENANT_A, 'name' => 'ok'])->tenant_id)->toBe(TENANT_A);
    });

    it('refuses to create without a tenant', function () {
        expect(fn () => TenantItem::query()->create(['name' => 'orphan']))
            ->toThrow(MissingTenantContextException::class);
    });

    it('requires an explicit tenant_id when creating under withoutTenancy', function () {
        expect(fn () => $this->tenancy->withoutTenancy(fn () => TenantItem::query()->create(['name' => 'orphan'])))
            ->toThrow(MissingTenantContextException::class);

        $item = $this->tenancy->withoutTenancy(fn () => TenantItem::query()->create(['tenant_id' => TENANT_B, 'name' => 'admin made']));
        expect($item->tenant_id)->toBe(TENANT_B);
    });
});

describe('updating and deleting', function () {
    it('bulk updates and deletes only touch the current tenant', function () {
        $this->tenancy->set(TENANT_A);

        expect(TenantItem::query()->update(['name' => 'renamed']))->toBe(2);
        expect(TenantItem::query()->delete())->toBe(2);

        $this->assertDatabaseHas('test_tenant_items', ['id' => $this->bItemId, 'name' => 'B secret']);
    });

    it('cannot move a row to another tenant', function () {
        $this->tenancy->set(TENANT_A);
        $item = TenantItem::query()->firstOrFail();

        $item->tenant_id = TENANT_B;

        expect(fn () => $item->save())->toThrow(TenantMismatchException::class);
        $this->assertDatabaseHas('test_tenant_items', ['id' => $item->id, 'tenant_id' => TENANT_A]);
    });

    it('cannot save or delete a model loaded for another tenant', function () {
        $bItem = $this->tenancy->withoutTenancy(fn () => TenantItem::query()->findOrFail($this->bItemId));
        $this->tenancy->set(TENANT_A);

        $bItem->name = 'hacked';

        expect(fn () => $bItem->save())->toThrow(TenantMismatchException::class)
            ->and(fn () => $bItem->delete())->toThrow(TenantMismatchException::class);
        $this->assertDatabaseHas('test_tenant_items', ['id' => $this->bItemId, 'name' => 'B secret']);
    });

    it('can update own rows', function () {
        $this->tenancy->set(TENANT_A);
        $item = TenantItem::query()->firstOrFail();

        $item->update(['name' => 'iced latte']);

        expect($item->fresh()?->name)->toBe('iced latte');
    });
});

describe('TenantContext', function () {
    it('run() switches tenant and restores the previous one, even on failure', function () {
        $this->tenancy->set(TENANT_A);

        expect($this->tenancy->run(TENANT_B, fn () => TenantItem::query()->pluck('name')->all()))->toBe(['B secret']);
        expect($this->tenancy->id())->toBe(TENANT_A);

        expect(fn () => $this->tenancy->run(TENANT_B, fn () => throw new RuntimeException('x')))->toThrow(RuntimeException::class);
        expect($this->tenancy->id())->toBe(TENANT_A);
    });

    it('run() without a previous tenant leaves none behind', function () {
        $this->tenancy->run(TENANT_B, fn () => null);

        expect($this->tenancy->has())->toBeFalse();
    });

    it('withoutTenancy() restores scoping even on failure and supports nesting', function () {
        $this->tenancy->withoutTenancy(function () {
            $this->tenancy->withoutTenancy(fn () => null);
            expect($this->tenancy->isBypassed())->toBeTrue();
        });
        expect($this->tenancy->isBypassed())->toBeFalse();

        expect(fn () => $this->tenancy->withoutTenancy(fn () => throw new RuntimeException('x')))->toThrow(RuntimeException::class);
        expect($this->tenancy->isBypassed())->toBeFalse();
    });

    it('stores the tenant as hidden context so queued jobs inherit it', function () {
        $this->tenancy->set(TENANT_A);

        expect(Illuminate\Support\Facades\Context::getHidden('tenancy.tenant_id'))->toBe(TENANT_A)
            ->and(Illuminate\Support\Facades\Context::get('tenancy.tenant_id'))->toBeNull();
    });
});

it('runs queued jobs for the tenant that dispatched them', function () {
    config(['queue.default' => 'database']);
    $this->tenancy->set(TENANT_B);

    Tests\Fixtures\RecordTenantJob::dispatch();

    // Simulate a fresh worker process: no tenant in memory.
    $this->tenancy->forget();
    $this->artisan('queue:work', ['--once' => true, '--queue' => 'default'])->assertSuccessful();

    expect(Illuminate\Support\Facades\Cache::get('recorded_tenant'))->toBe(TENANT_B)
        ->and(Illuminate\Support\Facades\Cache::get('recorded_count'))->toBe(1);
});

it('run() inside withoutTenancy() acts as that tenant, then restores the bypass', function () {
    $this->tenancy->withoutTenancy(function () {
        expect($this->tenancy->run(TENANT_A, fn () => TenantItem::query()->count()))->toBe(2)
            ->and($this->tenancy->run(TENANT_A, fn () => TenantItem::query()->create(['name' => 'x'])->tenant_id))->toBe(TENANT_A)
            ->and($this->tenancy->isBypassed())->toBeTrue()
            ->and(TenantItem::query()->count())->toBe(4);
    });
});
