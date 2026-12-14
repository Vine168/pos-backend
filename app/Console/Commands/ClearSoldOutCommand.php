<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\BranchProduct;
use App\Services\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Date;

/**
 * "Sold out today" turns back on at the branch's next business day
 * (BO-Product-Edit). Saving each row bumps the product, so registers pick the
 * change up on their next sync.
 */
class ClearSoldOutCommand extends Command
{
    protected $signature = 'pos:clear-sold-out';

    protected $description = 'Put items marked "sold out today" back on sale once their day is over';

    public function handle(TenantContext $tenancy): int
    {
        $cleared = $tenancy->withoutTenancy(function (): int {
            $rows = BranchProduct::query()
                ->where('sold_out', true)
                ->whereNotNull('sold_out_until')
                ->where('sold_out_until', '<=', Date::now())
                ->get();

            foreach ($rows as $row) {
                $row->update(['sold_out' => false, 'sold_out_until' => null]);
            }

            return $rows->count();
        });

        $this->info("Back on sale: {$cleared}");

        return self::SUCCESS;
    }
}
