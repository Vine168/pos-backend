<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Models\User;
use Illuminate\Support\Facades\URL;

/**
 * Admin-Client "Copy reset link": for an owner who signs in by phone and has no
 * email (no SMS provider yet), support makes a link and hands it over by phone
 * or Telegram. The link is signed, lasts an hour, and stops working once the
 * password is changed: it carries a fingerprint of the current password.
 */
final class OwnerResetLink
{
    public const int MINUTES = 60;

    public static function make(User $owner): string
    {
        return URL::temporarySignedRoute('owner.set-password', now()->addMinutes(self::MINUTES), [
            'user' => $owner->id,
            'f' => self::fingerprint($owner),
        ]);
    }

    public static function fingerprint(User $user): string
    {
        return substr(hash_hmac('sha256', 'owner-reset|'.$user->id.'|'.(string) $user->password, (string) config('app.key')), 0, 24);
    }

    public static function valid(User $user, mixed $fingerprint): bool
    {
        return is_string($fingerprint) && hash_equals(self::fingerprint($user), $fingerprint);
    }
}
