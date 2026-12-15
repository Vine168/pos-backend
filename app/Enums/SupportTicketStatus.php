<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Where a shop's request to the platform team stands (Admin-Support). */
enum SupportTicketStatus: string implements HasColor, HasLabel
{
    case Open = 'open';
    case Waiting = 'waiting';
    case Solved = 'solved';

    public function getLabel(): string
    {
        return __('enums.SupportTicketStatus.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Open => 'warning',
            self::Waiting => 'info',
            self::Solved => 'success',
        };
    }
}
