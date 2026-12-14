<?php

declare(strict_types=1);

use App\Models\Device;
use Illuminate\Support\Facades\Broadcast;

/*
| Private channels. Devices authenticate at POST /api/v1/broadcasting/auth with
| their device token and may listen to their own branch only.
|
| tenant.{tenantId}.branch.{branchId}: order.created, order.updated, payment.confirmed
*/

Broadcast::channel('tenant.{tenantId}.branch.{branchId}', fn (mixed $user, int $tenantId, int $branchId): bool => $user instanceof Device
    && ! $user->isRevoked()
    && $user->tenant_id === $tenantId
    && $user->branch_id === $branchId);
