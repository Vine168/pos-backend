<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Kitchen progress of an order line. */
enum KitchenStatus: string implements HasLabel
{
    case Pending = 'pending';
    case Sent = 'sent';
    case Preparing = 'preparing';
    case Ready = 'ready';
    case Served = 'served';
    case Cancelled = 'cancelled';

    /**
     * Statuses of a line the kitchen has received (it may then change only by a void).
     *
     * @return list<self>
     */
    public static function withKitchen(): array
    {
        return [self::Sent, self::Preparing, self::Ready, self::Served];
    }

    /**
     * Statuses shown on the kitchen screen.
     *
     * @return list<self>
     */
    public static function onTicket(): array
    {
        return [self::Sent, self::Preparing, self::Ready];
    }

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
