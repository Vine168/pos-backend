<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Kind of shop a tenant runs. */
enum BusinessType: string implements HasLabel
{
    case Cafe = 'cafe';
    case BubbleTea = 'bubble_tea';
    case Restaurant = 'restaurant';
    case MiniMart = 'minimart';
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
