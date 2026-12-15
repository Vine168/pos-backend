<?php

declare(strict_types=1);

namespace App\Services\QrMenu;

use App\Models\Branch;
use App\Models\Tenant;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Date;

/**
 * The shop's QR ordering settings (BO-QR-Settings, stored in tenants.qr_settings)
 * and whether a branch takes QR orders right now.
 */
final class QrOrdering
{
    public const array DEFAULTS = [
        'pay_mode' => 'counter',
        'accept_mode' => 'manual',
        /** Minutes a manual order waits before it is rejected for the customer; null = never. */
        'auto_reject_minutes' => null,
        /** Stop taking orders this many minutes before the branch closes. */
        'stop_before_close' => 0,
        'languages' => ['km', 'en'],
        /** Buttons and highlights on the QR menu; null = the product colour. */
        'accent' => null,
    ];

    public const array LANGUAGES = ['km', 'en', 'zh'];

    /** @return array<string, mixed> */
    public static function settings(Tenant $tenant): array
    {
        $settings = array_replace(self::DEFAULTS, array_intersect_key($tenant->qr_settings ?? [], self::DEFAULTS));
        $settings['languages'] = array_values(array_unique(['km', ...array_intersect(self::LANGUAGES, (array) $settings['languages'])]));

        return $settings;
    }

    /** Open for QR orders: switched on for the branch, inside its hours, before the "stop before close" margin. */
    public static function isTakingOrders(Branch $branch, ?CarbonInterface $at = null): bool
    {
        if (! $branch->qr_ordering) {
            return false;
        }

        $local = ($at ?? Date::now())->copy()->setTimezone($branch->effectiveTimezone());
        $hours = $branch->hours();
        $margin = (int) self::settings($branch->tenant)['stop_before_close'];

        return $hours->isOpenAt($local) && ($margin === 0 || $hours->isOpenAt($local->copy()->addMinutes($margin)));
    }

    /**
     * White text needs a dark enough accent (WCAG AA 4.5:1): returns the accent,
     * or a darker shade of it that passes.
     */
    public static function usableAccent(string $hex): string
    {
        $rgb = self::rgb($hex);

        for ($i = 0; $i < 20 && self::contrastWithWhite($rgb) < 4.5; $i++) {
            $rgb = array_map(fn (int $c): int => (int) floor($c * 0.92), $rgb);
        }

        return sprintf('#%02X%02X%02X', ...$rgb);
    }

    /** @return array{0: int, 1: int, 2: int} */
    private static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');
        $hex = strlen($hex) === 3 ? $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2] : str_pad(substr($hex, 0, 6), 6, '0');

        return [(int) hexdec(substr($hex, 0, 2)), (int) hexdec(substr($hex, 2, 2)), (int) hexdec(substr($hex, 4, 2))];
    }

    /** @param  array{0: int, 1: int, 2: int}  $rgb */
    private static function contrastWithWhite(array $rgb): float
    {
        [$r, $g, $b] = array_map(function (int $c): float {
            $c /= 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, $rgb);

        return 1.05 / (0.2126 * $r + 0.7152 * $g + 0.0722 * $b + 0.05);
    }
}
