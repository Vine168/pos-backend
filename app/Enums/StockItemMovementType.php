<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Why a stock item changed (ingredient inventory ledger). */
enum StockItemMovementType: string implements HasLabel
{
    case Sale = 'sale';
    case Received = 'received';
    case Waste = 'waste';
    case Count = 'count';
    case TransferOut = 'transfer_out';
    case TransferIn = 'transfer_in';
    case StaffUse = 'staff_use';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }

    public function label(): string
    {
        return __('enums.'.class_basename(self::class).'.'.$this->value);
    }

    public function getLabel(): string
    {
        return $this->label();
    }
}
