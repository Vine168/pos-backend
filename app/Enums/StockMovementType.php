<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Why a stock quantity changed. */
enum StockMovementType: string implements HasLabel
{
    case Sale = 'sale';
    case Receive = 'receive';
    case Adjust = 'adjust';
    case Count = 'count';
    case Return = 'return';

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
