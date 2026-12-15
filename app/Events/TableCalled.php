<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\QrCode;

/**
 * QR menu "Call staff" / "Request bill" (`table.called`): the registers and
 * waiter phones of the branch show who is asking. Not kept: a device that is
 * offline at that moment doesn't get it.
 */
final class TableCalled extends BranchBroadcast
{
    public const string STAFF = 'staff';

    public const string BILL = 'bill';

    public static function from(QrCode $qr, string $kind): self
    {
        return new self($qr->tenant_id, $qr->branch_id, [
            'kind' => $kind,
            'qr_code_id' => $qr->id,
            'table_id' => $qr->table_id,
            'place' => $qr->diningTable->name ?? $qr->label,
            'at' => now()->toIso8601String(),
        ]);
    }

    public function broadcastAs(): string
    {
        return 'table.called';
    }
}
