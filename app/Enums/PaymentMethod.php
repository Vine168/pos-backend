<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** How a payment is made. */
enum PaymentMethod: string implements HasLabel
{
    case Cash = 'cash';
    case Khqr = 'khqr';
    case Card = 'card';
    case Other = 'other';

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
