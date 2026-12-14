<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Cash put into or taken out of the drawer during a shift. */
enum CashMovementType: string implements HasLabel
{
    case In = 'in';
    case Out = 'out';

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
