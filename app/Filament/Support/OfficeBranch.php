<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Models\Branch;

/**
 * The branch the back office is looking at, picked in the sidebar and kept in
 * the session. Null means all branches. Read inside tenancy only: a branch id
 * from another shop is not found and counts as "all".
 */
final class OfficeBranch
{
    public const string SESSION_KEY = 'office.branch_id';

    public static function id(): ?int
    {
        $id = session(self::SESSION_KEY);

        if (! is_int($id)) {
            return null;
        }

        return Branch::query()->whereKey($id)->exists() ? $id : null;
    }

    public static function set(?int $id): void
    {
        if ($id === null || ! Branch::query()->whereKey($id)->exists()) {
            session()->forget(self::SESSION_KEY);

            return;
        }

        session([self::SESSION_KEY => $id]);
    }
}
