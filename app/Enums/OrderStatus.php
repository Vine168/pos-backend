<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Order lifecycle. Only the server moves an order to paid. */
enum OrderStatus: string implements HasLabel
{
    case Open = 'open';
    case Sent = 'sent';
    case Paid = 'paid';
    case Voided = 'voided';
    case Refunded = 'refunded';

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
