<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Roles for staff who sign in to a POS device with a PIN. */
enum StaffRole: string implements HasLabel
{
    case Manager = 'manager';
    case Cashier = 'cashier';
    case Waiter = 'waiter';
    case Kitchen = 'kitchen';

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

    /** Sells and takes payment on a till or waiter device (BO-Staff). */
    public function canUsePos(): bool
    {
        return $this !== self::Kitchen;
    }

    /** Can close the shift and count the drawer (BO-Staff). */
    public function canCloseShift(): bool
    {
        return $this === self::Manager || $this === self::Cashier;
    }

    /**
     * Discount (basis points of the subtotal) above which a manager's PIN is
     * needed; a manager approves their own. Waiters need one for any discount.
     */
    public function discountLimitBp(int $cashierLimitBp): int
    {
        return match ($this) {
            self::Manager, self::Cashier => $cashierLimitBp,
            self::Waiter, self::Kitchen => 0,
        };
    }
}
