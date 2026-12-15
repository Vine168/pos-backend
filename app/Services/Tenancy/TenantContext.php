<?php

declare(strict_types=1);

namespace App\Services\Tenancy;

use App\Exceptions\MissingTenantContextException;
use Illuminate\Support\Facades\Context;

/**
 * The tenant the current request/job/command is acting for.
 *
 * Set once per request by authentication middleware (device token or office
 * user, Phase 1). The id is stored as hidden Laravel Context data, so jobs
 * dispatched while it is set run for the same tenant automatically.
 *
 * Tenant-owned models refuse to query or write without it. Code that must
 * see every tenant (super_admin panel, platform jobs) wraps itself in
 * withoutTenancy(); that bypass is local to this process and never propagates.
 */
final class TenantContext
{
    private const string KEY = 'tenancy.tenant_id';

    private int $bypassDepth = 0;

    public function set(int $tenantId): void
    {
        Context::addHidden(self::KEY, $tenantId);
    }

    public function forget(): void
    {
        Context::forgetHidden(self::KEY);
    }

    public function id(): ?int
    {
        $id = Context::getHidden(self::KEY);

        return is_int($id) ? $id : null;
    }

    public function has(): bool
    {
        return $this->id() !== null;
    }

    /**
     * @throws MissingTenantContextException
     */
    public function idOrFail(): int
    {
        return $this->id() ?? throw new MissingTenantContextException;
    }

    public function isBypassed(): bool
    {
        return $this->bypassDepth > 0;
    }

    /**
     * Run a callback as the given tenant, restoring the previous tenant afterwards.
     * Scoping is on inside the callback even when called from withoutTenancy().
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function run(int $tenantId, callable $callback): mixed
    {
        $previous = $this->id();
        $previousBypass = $this->bypassDepth;
        $this->set($tenantId);
        $this->bypassDepth = 0;

        try {
            return $callback();
        } finally {
            $this->bypassDepth = $previousBypass;
            $previous === null ? $this->forget() : $this->set($previous);
        }
    }

    /**
     * Every tenant, for the rest of this request (the instance is scoped to the request).
     * Only for /admin's Livewire updates: see AdminWithoutTenancy.
     */
    public function bypassForRequest(): void
    {
        $this->bypassDepth++;
    }

    /**
     * Run a callback with tenant scoping switched off. Only for platform-level
     * code (super_admin, cross-tenant jobs); never in tenant-facing requests.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function withoutTenancy(callable $callback): mixed
    {
        $this->bypassDepth++;

        try {
            return $callback();
        } finally {
            $this->bypassDepth--;
        }
    }
}
