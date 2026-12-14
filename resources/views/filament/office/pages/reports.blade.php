@php
    use App\Enums\PaymentMethod;
    use App\Services\Money\MoneyFormatter;

    $report = $this->report();
    $summary = $report->summary();
    $usd = fn (int $cents): string => MoneyFormatter::usd($cents);
    $cell = 'padding: .5rem .75rem; border-bottom: 1px solid rgb(229 231 235);';
    $num = $cell.' text-align: right; font-variant-numeric: tabular-nums;';
@endphp

<x-filament-panels::page>
    <div>{{ $this->form }}</div>

    <x-filament::section :heading="__('reports.summary')">
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(10rem, 1fr)); gap: 1rem;">
            @foreach ([
                'net' => $usd($summary['net_usd_cents']),
                'gross' => $usd($summary['gross_usd_cents']),
                'refunds' => $usd($summary['refunds_usd_cents']),
                'orders' => number_format($summary['orders']),
                'average' => $usd($summary['average_usd_cents']),
                'discounts' => $usd($summary['discount_usd_cents']),
                'tax' => $usd($summary['tax_usd_cents']),
                'voided' => number_format($summary['voided']),
            ] as $key => $value)
                <div>
                    <div style="font-size: .875rem; opacity: .7;">{{ __('reports.'.$key) }}</div>
                    <div style="font-size: 1.5rem; font-weight: 600;">{{ $value }}</div>
                </div>
            @endforeach
        </div>
    </x-filament::section>

    @foreach ([
        'daily' => [
            [__('reports.business_date'), __('reports.orders'), __('reports.gross'), __('reports.refunds'), __('reports.net')],
            array_map(fn ($r) => [$r['business_date'], number_format($r['orders']), $usd($r['gross_usd_cents']), $usd($r['refunds_usd_cents']), $usd($r['net_usd_cents'])], $report->daily()),
        ],
        'by_item' => [
            [__('reports.item'), __('reports.qty'), __('reports.sales')],
            array_map(fn ($r) => [$r['name'], number_format($r['qty']), $usd($r['sales_usd_cents'])], $report->byItem()),
        ],
        'by_staff' => [
            [__('reports.staff'), __('reports.orders'), __('reports.sales')],
            array_map(fn ($r) => [$r['name'], number_format($r['orders']), $usd($r['sales_usd_cents'])], $report->byStaff()),
        ],
        'by_payment_method' => [
            [__('reports.method'), __('reports.payments'), __('reports.amount')],
            array_map(fn ($r) => [PaymentMethod::from($r['method'])->label(), number_format($r['payments']), $usd($r['amount_usd_cents'])], $report->byPaymentMethod()),
        ],
    ] as $key => [$header, $rows])
        <x-filament::section :heading="__('reports.'.$key)" collapsible>
            @if ($rows === [])
                <p style="opacity: .7;">{{ __('reports.empty') }}</p>
            @else
                <div style="overflow-x: auto;">
                    <table style="width: 100%; border-collapse: collapse; font-size: .875rem;">
                        <thead>
                            <tr>
                                @foreach ($header as $i => $title)
                                    <th style="{{ $i === 0 ? $cell : $num }} font-weight: 600;">{{ $title }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $row)
                                <tr>
                                    @foreach ($row as $i => $value)
                                        <td style="{{ $i === 0 ? $cell : $num }}">{{ $value }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>
    @endforeach
</x-filament-panels::page>
