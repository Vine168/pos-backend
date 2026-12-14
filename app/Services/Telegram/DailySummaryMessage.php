<?php

declare(strict_types=1);

namespace App\Services\Telegram;

use App\Enums\Module;
use App\Enums\PaymentMethod;
use App\Models\Branch;
use App\Models\Shift;
use App\Models\StockLevel;
use App\Services\Money\MoneyFormatter;
use App\Services\Reports\SalesReport;

/**
 * The end-of-day message for one branch and business date, in the shop's
 * language (Telegram HTML; all user text escaped).
 */
final class DailySummaryMessage
{
    public static function build(Branch $branch, string $businessDate, string $locale): string
    {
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

        if ($summary['refunds_usd_cents'] > 0) {
            $lines[] = $e($t('refunds', ['amount' => MoneyFormatter::usd($summary['refunds_usd_cents'])]));
        }

        if ($summary['discount_usd_cents'] > 0) {
            $lines[] = $e($t('discounts', ['amount' => MoneyFormatter::usd($summary['discount_usd_cents'])]));
        }

        if ($summary['voided'] > 0) {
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

        if ((int) $variance !== 0) {
            $lines[] = '';
            $lines[] = $e($t('cash_difference', ['amount' => MoneyFormatter::usd((int) $variance)]));
        }

        if ($branch->tenant->hasModule(Module::Retail)) {
            $low = StockLevel::query()->where('branch_id', $branch->id)
                ->whereNotNull('low_stock_threshold')->whereColumn('qty', '<=', 'low_stock_threshold')
                ->with(['product', 'variant'])->orderBy('qty')->limit(10)->get();

            if ($low->isNotEmpty()) {
                $lines[] = '';
                $lines[] = $e($t('low_stock'));

                foreach ($low as $level) {
                    $name = trim($level->product->translate('name', $locale).' '.($level->variant?->translate('name', $locale) ?? ''));
                    $lines[] = $e('• '.$name.': '.$level->qty);
                }
            }
        }

        return implode("\n", $lines);
    }
}
