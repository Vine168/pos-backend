<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Enums\DeviceType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Tenant;
use App\Services\Billing\BillingClock;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;

/**
 * Admin-Usage: how much the platform is used over the last 30 days, across
 * every client. Plain aggregate queries on the shared tables (no tenancy).
 */
class Usage extends Page
{
    public const int DAYS = 30;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBarSquare;

    protected static ?int $navigationSort = 40;

    protected static ?string $slug = 'usage';

    protected string $view = 'admin.usage';

    public static function getNavigationLabel(): string
    {
        return __('admin.nav.usage');
    }

    public function getTitle(): string
    {
        return __('admin.usage.title');
    }

    public function getSubheading(): string
    {
        return __('admin.usage.subheading', ['n' => self::DAYS]);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $today = BillingClock::today();
        $from = $today->subDays(self::DAYS - 1)->toDateString();
        $sales = DB::table('orders')->whereIn('status', [OrderStatus::Paid->value, OrderStatus::Refunded->value])->where('business_date', '>=', $from);

        $daily = (clone $sales)->selectRaw('business_date::date as d, coalesce(sum(total_usd_cents - refunded_usd_cents), 0) as net')
            ->groupByRaw('1')->orderByRaw('1')->pluck('net', 'd')->mapWithKeys(fn ($v, $k): array => [substr((string) $k, 0, 10) => (int) $v]);
        $chart = [];
        for ($d = $today->subDays(self::DAYS - 1); $d->lte($today); $d = $d->addDay()) {
            $chart[] = ['date' => $d, 'net' => (int) ($daily[$d->toDateString()] ?? 0)];
        }

        $devices = DB::table('devices')->whereNull('revoked_at')->whereNotNull('paired_at');
        $khqr = DB::table('payments')->where('method', 'khqr')->where('created_at', '>=', $today->subDays(self::DAYS - 1)->startOfDay());
        $khqrTotal = (clone $khqr)->count();
        $tenants = max(1, Tenant::query()->count());
        $share = fn (int $n): int => (int) round($n * 100 / $tenants);

        $top = (clone $sales)->groupBy('orders.tenant_id')
            ->selectRaw('orders.tenant_id, count(*) as orders, coalesce(sum(total_usd_cents - refunded_usd_cents), 0) as net')
            ->orderByDesc('net')->limit(10)->get();
        $names = Tenant::query()->whereIn('id', $top->pluck('tenant_id'))->pluck('name', 'id');

        return [
            'net' => (int) (clone $sales)->sum(DB::raw('total_usd_cents - refunded_usd_cents')),
            'orders' => (clone $sales)->count(),
            'activeDevices' => (clone $devices)->where('last_seen_at', '>=', $today->startOfDay())->count(),
            'devices' => (clone $devices)->count(),
            'khqrTotal' => $khqrTotal,
            'khqrFast' => $khqrTotal === 0 ? null : round((clone $khqr)->where('status', PaymentStatus::Confirmed->value)
                ->whereRaw("confirmed_at - created_at <= interval '10 seconds'")->count() * 100 / $khqrTotal, 1),
            'khqrExpired' => $khqrTotal === 0 ? null : round((clone $khqr)->where('status', PaymentStatus::Expired->value)->count() * 100 / $khqrTotal, 1),
            'khqrFailed' => $khqrTotal === 0 ? null : round((clone $khqr)->where('status', PaymentStatus::Failed->value)->count() * 100 / $khqrTotal, 1),
            'chart' => $chart,
            'features' => [
                'telegram' => $share(DB::table('telegram_settings')->where('enabled', true)->distinct()->count('tenant_id')),
                'khqr' => $share(Tenant::query()->whereNotNull('khqr')->count()),
                'kitchen' => $share((clone $devices)->where('type', DeviceType::Kitchen->value)->distinct()->count('tenant_id')),
                'inventory' => $share(DB::table('recipe_lines')->distinct()->count('tenant_id')),
                'customer_display' => $share((clone $devices)->where('type', DeviceType::CustomerDisplay->value)->distinct()->count('tenant_id')),
                'qr_menu' => $share(DB::table('orders')->where('source', 'qr')->where('business_date', '>=', $from)->distinct()->count('tenant_id')),
            ],
            'top' => $top->map(fn (object $row): array => ['id' => (int) $row->tenant_id, 'name' => (string) ($names[$row->tenant_id] ?? '#'.$row->tenant_id), 'orders' => (int) $row->orders, 'net' => (int) $row->net])->all(),
        ];
    }
}
