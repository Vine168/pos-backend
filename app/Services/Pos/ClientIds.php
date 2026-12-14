<?php

declare(strict_types=1);

namespace App\Services\Pos;

use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Services\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;

/**
 * POS-generated UUIDs are idempotency keys. One that is not visible to this
 * tenant but exists anyway belongs to another shop (or another parent): refuse
 * it without revealing anything about that record.
 */
final class ClientIds
{
    /**
     * @param  class-string<Model>  $model
     */
    public static function assertFree(string $model, string $id): void
    {
        $taken = app(TenantContext::class)->withoutTenancy(fn (): bool => $model::query()->whereKey($id)->exists());

        if ($taken) {
            throw new ApiException(ErrorCode::IdConflict);
        }
    }
}
