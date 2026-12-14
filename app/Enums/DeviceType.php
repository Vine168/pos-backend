<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Kinds of paired devices. */
enum DeviceType: string implements HasLabel
{
    case Pos = 'pos';
    case Kitchen = 'kitchen';
    case CustomerDisplay = 'customer_display';
    case Waiter = 'waiter';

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
