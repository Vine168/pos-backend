<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\PaymentMethod;
use App\Services\Money\Money;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV downloads of a SalesReport. Money columns are dollars with two decimals
 * (e.g. 12.50) so spreadsheets read them as numbers.
 */
final class SalesReportCsv
{
    public const array TYPES = ['daily', 'items', 'categories', 'staff', 'payments', 'sources'];

    public static function download(SalesReport $report, string $type): StreamedResponse
    {
        [$header, $rows] = self::table($report, $type);
        $filename = "sales-{$type}-{$report->from}-to-{$report->to}.csv";

        return response()->streamDownload(function () use ($header, $rows): void {
            $out = fopen('php://output', 'wb');

            if ($out === false) {
                return;
            }

            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows Khmer correctly
            fputcsv($out, $header, escape: '');

            foreach ($rows as $row) {
                fputcsv($out, $row, escape: '');
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array{0: list<string>, 1: list<list<string|int>>}
     */
    public static function table(SalesReport $report, string $type): array
    {
        $usd = fn (int $cents): string => Money::centsToDecimalString($cents);

        return match ($type) {
            'daily' => [
                [__('reports.business_date'), __('reports.orders'), __('reports.gross'), __('reports.refunds'), __('reports.net')],
                array_map(fn (array $r): array => [$r['business_date'], $r['orders'], $usd($r['gross_usd_cents']), $usd($r['refunds_usd_cents']), $usd($r['net_usd_cents'])], $report->daily()),
            ],
            'items' => [
                [__('reports.item'), __('reports.qty'), __('reports.sales')],
                array_map(fn (array $r): array => [$r['name'], $r['qty'], $usd($r['sales_usd_cents'])], $report->byItem()),
            ],
            'categories' => [
                [__('reports.columns.categories'), __('reports.qty'), __('reports.sales')],
                array_map(fn (array $r): array => [$r['category_id'] === null ? __('reports.no_category') : $r['name'], $r['qty'], $usd($r['sales_usd_cents'])], $report->byCategory()),
            ],
            'sources' => [
                [__('reports.columns.sources'), __('reports.orders'), __('reports.net')],
                array_map(fn (array $r): array => [__('enums.OrderSource.'.$r['source']), $r['orders'], $usd($r['net_usd_cents'])], $report->bySource()),
            ],
            'staff' => [
                [__('reports.staff'), __('reports.orders'), __('reports.sales')],
                array_map(fn (array $r): array => [$r['name'], $r['orders'], $usd($r['sales_usd_cents'])], $report->byStaff()),
            ],
            'payments' => [
                [__('reports.method'), __('reports.payments'), __('reports.amount')],
                array_map(fn (array $r): array => [PaymentMethod::from($r['method'])->label(), $r['payments'], $usd($r['amount_usd_cents'])], $report->byPaymentMethod()),
            ],
            default => throw new InvalidArgumentException("Unknown report: {$type}"),
        };
    }
}
