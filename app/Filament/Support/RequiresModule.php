<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Enums\Module;
use App\Models\User;

/**
 * Office resources/pages of an optional module: hidden unless the signed-in
 * user's shop has the module in its plan.
 */
trait RequiresModule
{
    abstract protected static function requiredModule(): Module;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && $user->tenant !== null
            && $user->tenant->hasModule(static::requiredModule())
            && parent::canAccess();
    }
}
