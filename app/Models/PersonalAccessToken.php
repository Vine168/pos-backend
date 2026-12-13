<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Laravel\Sanctum\PersonalAccessToken as SanctumToken;

/**
 * Sanctum token model. The token owner (a Device) is resolved before any tenant
 * is known, so the tenant scope is lifted for that single lookup only; the
 * EnsureDevice middleware then sets the tenant from the device.
 */
class PersonalAccessToken extends SanctumToken
{
    /** @return MorphTo<\Illuminate\Database\Eloquent\Model, $this> */
    public function tokenable(): MorphTo
    {
        return $this->morphTo('tokenable')->withoutGlobalScope(TenantScope::class);
    }
}
