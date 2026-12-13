<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use App\Services\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

class RecordTenantJob implements ShouldQueue
{
    use Queueable;

    public function handle(TenantContext $tenancy): void
    {
        Cache::put('recorded_tenant', $tenancy->id());
        Cache::put('recorded_count', TenantItem::query()->count());
    }
}
