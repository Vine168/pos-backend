<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Exceptions\MissingTenantContextException;
use App\Exceptions\TenantMismatchException;
use App\Models\Scopes\TenantScope;
use App\Services\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;

/**
 * Use on every tenant-owned model (table has a `tenant_id` column).
 *
 *  - reads: a global scope limits queries to the current tenant (TenantScope)
 *  - create: tenant_id is filled from the context; a different explicit value is refused
 *  - update/delete: refused if the row belongs to another tenant, and tenant_id can never change
 *
 * Raw DB::table() queries are NOT scoped — always go through Eloquent for tenant data.
 *
 * @mixin Model
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function (Model $model): void {
            $context = app(TenantContext::class);
            $current = $model->getAttribute('tenant_id');

            if ($context->isBypassed()) {
                if ($current === null) {
                    throw new MissingTenantContextException;
                }

                return;
            }

            $tenantId = $context->idOrFail();

            if ($current === null) {
                $model->setAttribute('tenant_id', $tenantId);

                return;
            }

            if ((int) $current !== $tenantId) {
                throw TenantMismatchException::forModel($model::class, 'create');
            }
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('tenant_id')) {
                throw TenantMismatchException::forModel($model::class, 'move');
            }

            self::guardOwnedByCurrentTenant($model, 'update');
        });

        static::deleting(function (Model $model): void {
            self::guardOwnedByCurrentTenant($model, 'delete');
        });
    }

    private static function guardOwnedByCurrentTenant(Model $model, string $operation): void
    {
        $context = app(TenantContext::class);

        if ($context->isBypassed()) {
            return;
        }

        if ((int) $model->getOriginal('tenant_id') !== $context->idOrFail()) {
            throw TenantMismatchException::forModel($model::class, $operation);
        }
    }
}
