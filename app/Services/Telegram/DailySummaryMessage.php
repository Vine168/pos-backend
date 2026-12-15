<?php

declare(strict_types=1);

namespace App\Services\Telegram;

use App\Enums\Module;
use App\Enums\PaymentMethod;
use App\Models\Branch;
use App\Models\Shift;
use App\Models\StockItemLevel;
use App\Models\StockLevel;
use App\Models\TelegramSetting;
use App\Services\Money\MoneyFormatter;
use App\Services\Reports\SalesReport;
use App\Services\Stock\InventoryStats;
use Carbon\CarbonImmutable;

/**
 * The end-of-day message for one branch and business date, in the shop's
 * language (Telegram HTML; all user text escaped). Sales, orders and payments
 * are always in it; the rest follows the recipient's choices.
 */
final class DailySummaryMessage
{
    /** A cash difference smaller than this is left out ("over $1"). */
    public const int VARIANCE_CENTS = 100;

    public static function build(Branch $branch, string $businessDate, string $locale, ?TelegramSetting $setting = null): string
    {
        $wants = fn (string $part): bool => $setting === null || $setting->includes($part);
        $report = new SalesReport($businessDate, $businessDate, $branch->id);
        $summary = $report->summary();
        $e = fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $t = fn (string $key, array $replace = []): string => __('telegram.'.$key, $replace, $locale);

        $lines = [
            '<b>'.$e($branch->tenant->name.' — '.$branch->name).'</b>',
            $e($t('title', ['date' => $businessDate])),
            '',
            $e($t('net', ['amount' => MoneyFormatter::usd($summary['net_usd_cents'])])),
            $e($t('orders', ['count' => $summary['orders'], 'average' => MoneyFormatter::usd($summary['average_usd_cents'])])),
        ];

        if ($wants('comparison')) {
            $lastWeek = CarbonImmutable::parse($businessDate)->subWeek();
            $before = (new SalesReport($lastWeek->toDateString(), $lastWeek->toDateString(), $branch->id))->summary()['net_usd_cents'];

            if ($before > 0) {
                $change = (int) round(($summary['net_usd_cents'] - $before) * 100 / $before);
                $lines[] = $e($t('comparison', [
                    'day' => $lastWeek->locale($locale)->translatedFormat('D'),
                    'amount' => MoneyFormatter::usd($before),
                    'change' => ($change > 0 ? '+' : '').$change.'%',
                ]));
            }
        }

        if ($wants('refunds') && $summary['refunds_usd_cents'] > 0) {
            $lines[] = $e($t('refunds', ['amount' => MoneyFormatter::usd($summary['refunds_usd_cents'])]));
        }

        if ($summary['discount_usd_cents'] > 0) {
            $lines[] = $e($t('discounts', ['amount' => MoneyFormatter::usd($summary['discount_usd_cents'])]));
        }

        if ($wants('refunds') && $summary['voided'] > 0) {
            $lines[] = $e($t('voided', ['count' => $summary['voided']]));
        }

        $methods = array_map(
            fn (array $row): string => PaymentMethod::from($row['method'])->label().' '.MoneyFormatter::usd($row['amount_usd_cents']),
            $report->byPaymentMethod(),
        );

        if ($methods !== []) {
            $lines[] = '';
            $lines[] = $e($t('payments').' '.implode(' · ', $methods));
        }

        $top = $report->byItem($locale, 5);

        if ($top !== []) {
            $lines[] = '';
            $lines[] = $e($t('top_items'));

            foreach ($top as $i => $item) {
                $lines[] = $e(($i + 1).'. '.$item['name'].' ×'.$item['qty'].' — '.MoneyFormatter::usd($item['sales_usd_cents']));
            }
        }

        $variance = Shift::query()
            ->where('branch_id', $branch->id)
            ->whereDate('business_date', $businessDate)
            ->whereNotNull('closed_at')
            ->sum('variance_total_usd_cents');

        if ($wants('variances') && abs((int) $variance) >= self::VARIANCE_CENTS) {
            $lines[] = '';
            $lines[] = $e($t('cash_difference', ['amount' => MoneyFormatter::usd((int) $variance)]));
        }

        if (! $wants('low_stock')) {
            return implode("\n", $lines);
        }

        $stock = [];

        foreach ((new InventoryStats($branch->id))->low()->take(10) as $level) {
            /** @var StockItemLevel $level */
            $stock[] = '• '.$level->stockItem->translate('name', $locale).': '.$level->stockItem->format($level->qty);
        }

        if ($branch->tenant->hasModule(Module::Retail)) {
            $low = StockLevel::query()->where('branch_id', $branch->id)
                ->whereNotNull('low_stock_threshold')->whereColumn('qty', '<=', 'low_stock_threshold')
                ->with(['product', 'variant'])->orderBy('qty')->limit(10)->get();

            foreach ($low as $level) {
                $name = trim($level->product->translate('name', $locale).' '.($level->variant?->translate('name', $locale) ?? ''));
                $stock[] = '• '.$name.': '.$level->qty;
            }
        }

        if ($stock !== []) {
            $lines[] = '';
            $lines[] = $e($t('low_stock'));

            foreach ($stock as $line) {
                $lines[] = $e($line);
            }
        }

        return implode("\n", $lines);
    }
}
