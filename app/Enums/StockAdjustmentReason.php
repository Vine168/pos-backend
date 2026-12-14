<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** The reason picked on BO-Stock-Adjust. */
enum StockAdjustmentReason: string implements HasLabel
{
    case Received = 'received';
    case Waste = 'waste';
    case Count = 'count';
    case Transfer = 'transfer';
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
