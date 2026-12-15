<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * How an integer division or a riel amount is rounded.
 * All modes are symmetric around zero, so refunds (negative amounts)
 * round to the mirror image of the matching sale.
 */
enum RoundingMode: string implements HasLabel
{
    /** Nearest; exact halves go away from zero (៛14,050 → ៛14,100). */
    case HalfUp = 'half_up';

    /** Always away from zero (៛14,001 → ៛14,100). */
    case Up = 'up';

    /** Always toward zero (៛14,099 → ៛14,000). */
    case Down = 'down';

    public function getLabel(): string
    {
        return __('enums.RoundingMode.'.$this->value);
    }
}
