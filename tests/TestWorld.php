<?php

declare(strict_types=1);

namespace Tests;

use App\Models\Branch;
use App\Models\Device;
use App\Models\ExchangeRate;
use App\Models\Staff;
use App\Models\Tenant;

final readonly class TestWorld
{
    public function __construct(
        public Tenant $tenant,
        public Branch $branch,
        public Device $device,
        public Staff $cashier,
        public Staff $manager,
        public ExchangeRate $rate,
    ) {}
}
