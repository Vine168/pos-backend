<?php

declare(strict_types=1);

namespace App\Actions\QrMenu;

use App\Events\TableCalled;
use App\Models\QrCode;
use App\Services\QrMenu\QrOrdering;
use Illuminate\Support\Facades\RateLimiter;
use InvalidArgumentException;

/**
 * QR-Journey-3 "Call staff" / "Request bill" from a table's QR code. Against
 * abuse: one call of each kind per table every two minutes (staff are already
 * told), and at most 10 calls an hour from one phone network address.
 */
final class CallTable
{
    public const int TABLE_SECONDS = 120;

    public const int IP_PER_HOUR = 10;

    /** @return bool true when staff were told now, false when they already were a moment ago */
    public function handle(QrCode $qr, string $kind, string $ip): bool
    {
        if (! in_array($kind, [TableCalled::STAFF, TableCalled::BILL], true) || $qr->kind !== QrCode::KIND_TABLE) {
            throw new InvalidArgumentException('Only a table can call staff.');
        }
        if (! QrOrdering::isTakingOrders($qr->branch)) {
            throw new InvalidArgumentException('The shop is not taking orders.');
        }

        $table = "qr-call:{$qr->id}:{$kind}";
        if (RateLimiter::tooManyAttempts($table, 1)) {
            return false;
        }

        $address = 'qr-call-ip:'.sha1($ip);
        if (RateLimiter::tooManyAttempts($address, self::IP_PER_HOUR)) {
            return false;
        }

        RateLimiter::hit($table, self::TABLE_SECONDS);
        RateLimiter::hit($address, 3600);
        event(TableCalled::from($qr, $kind));

        return true;
    }
}
