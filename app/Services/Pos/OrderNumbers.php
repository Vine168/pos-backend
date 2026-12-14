<?php

declare(strict_types=1);

namespace App\Services\Pos;

use Illuminate\Support\Facades\DB;

/** Order numbers: 1, 2, 3… per branch and business day. */
final class OrderNumbers
{
    /**
     * Next order number for the branch's business day, atomically (the row lock
     * is held until the transaction commits, so numbers never repeat).
     */
    public static function next(int $tenantId, int $branchId, string $businessDate): int
    {
        $row = DB::selectOne(
            'insert into order_number_sequences (tenant_id, branch_id, business_date, last_number) values (?, ?, ?, 1)
             on conflict (branch_id, business_date) do update set last_number = order_number_sequences.last_number + 1
             returning last_number',
            [$tenantId, $branchId, $businessDate],
        );

        return (int) $row->last_number;
    }
}
