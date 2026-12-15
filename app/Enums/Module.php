<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Feature modules enabled per tenant. */
enum Module: string implements HasLabel
{
    case Core = 'core';
    case Cafe = 'cafe';
    case Restaurant = 'restaurant';
    case Retail = 'retail';
    case QrMenu = 'qr_menu';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $case): string => $case->value, self::cases());
    }

    public function label(?string $locale = null): string
    {
        return __('enums.'.class_basename(self::class).'.'.$this->value, [], $locale);
    }

    public function getLabel(): string
    {
        return $this->label();
    }
}
