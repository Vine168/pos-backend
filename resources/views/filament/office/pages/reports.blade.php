{{-- BO-Reports --}}
@php
    use App\Enums\PaymentMethod;
    use App\Services\Money\MoneyFormatter as M;
    use App\Services\Reports\DashboardSummary;
    use Filament\Support\Icons\Heroicon as H;
    use Illuminate\Support\Carbon;

    $report = $this->report();
    $from = Carbon::parse($this->from);
    $to = Carbon::parse($this->to);
    $minus = fn (int $cents): string => $cents === 0 ? M::usd(0) : '−'.M::usd($cents);
@endphp

<x-filament-panels::page>
    <div class="pos">
        <div class="pos-report-layout">
            <nav class="card pos-report-nav" aria-label="{{ __('reports.list') }}">
                @foreach (\App\Filament\Office\Pages\Reports::REPORTS as $key)
                    <button type="button" wire:click="show('{{ $key }}')" @if ($this->report === $key) aria-current="page" @endif>{{ __('reports.reports.'.$key) }}</button>
                @endforeach
            </nav>

            <div class="stack" style="gap:16px;min-width:0" wire:loading.class="pos-busy" wire:target="show,from,to">
                <div class="row wrap" style="gap:8px">
                    <label class="btn btn-secondary btn-sm pos-date">
                        <x-filament::icon :icon="H::OutlinedCalendar" class="pos-ic16" />
                        <span>{{ $from->translatedFormat($from->isSameYear($to) ? 'j M' : 'j M Y') }}</span>
                        <input type="date" wire:model.live="from" max="{{ $this->to }}" aria-label="{{ __('reports.from') }}">
                    </label>
                    <span class="muted" aria-hidden="true">–</span>
                    <label class="btn btn-secondary btn-sm pos-date">
                        <span>{{ $to->translatedFormat('j M Y') }}</span>
                        <input type="date" wire:model.live="to" aria-label="{{ __('reports.to') }}">
                    </label>
                    <span class="badge b-neutral">{{ __('reports.compare_previous') }}</span>
                </div>

                @switch ($this->report)
                    @case ('summary')
                        @php
                            $summary = $report->summary();
                            $before = $this->previous()->summary();
                            $days = $report->daily();
                            $change = DashboardSummary::changeTenths($summary['net_usd_cents'], $before['net_usd_cents']);
                            $best = collect($days)->sortByDesc('net_usd_cents')->first();
                            $sources = $report->bySource();
                            $sourceTotal = max(1, array_sum(array_column($sources, 'net_usd_cents')));
                            $byDate = collect($days)->keyBy('business_date');
                            $chart = [];
                            for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
                                $chart[] = ['date' => $d->copy(), 'net' => (int) ($byDate[$d->toDateString()]['net_usd_cents'] ?? 0)];
                            }
                            $max = max(1, ...array_column($chart, 'net'));
                            $totals = collect($days);
                        @endphp
                        <div class="pos-report-kpis">
                            <div class="card pos-kpi">
                                <span class="pos-kpi-label">{{ trans_choice('reports.net_days', $this->days(), ['n' => $this->days()]) }}</span>
                                <span class="num pos-kpi-value">{{ M::usd($summary['net_usd_cents']) }}</span>
                                @if ($change !== null)
                                    <span class="num pos-delta {{ $change >= 0 ? 'pos-up' : 'pos-down' }}">
                                        <x-filament::icon :icon="$change >= 0 ? H::ArrowUp : H::ArrowDown" class="pos-ic14" />{{ number_format(abs($change) / 10, 1) }}% {{ trans_choice('reports.vs_previous', $this->days(), ['n' => $this->days()]) }}
                                    </span>
                                @endif
                            </div>
                            <div class="card pos-kpi">
                                <span class="pos-kpi-label">{{ __('reports.orders') }}</span>
                                <span class="num pos-kpi-value">{{ number_format($summary['orders']) }}</span>
                                <span class="num muted">{{ __('reports.avg', ['amount' => M::usd($summary['average_usd_cents'])]) }}</span>
                            </div>
                            <div class="card pos-kpi">
                                <span class="pos-kpi-label">{{ __('reports.best_day') }}</span>
                                @if ($best)
                                    <span class="pos-kpi-value">{{ Carbon::parse($best['business_date'])->translatedFormat('D j') }}</span>
                                    <span class="num muted">{{ M::usd($best['net_usd_cents']) }} · {{ trans_choice('reports.n_orders', $best['orders'], ['n' => number_format($best['orders'])]) }}</span>
                                @else
                                    <span class="pos-kpi-value muted">—</span>
                                @endif
                            </div>
                            <div class="card pos-kpi">
                                <span class="pos-kpi-label">{{ __('reports.reports.sources') }}</span>
                                @foreach ($sources as $row)
                                    @php $pct = (int) round($row['net_usd_cents'] * 100 / $sourceTotal); @endphp
                                    <div class="pos-share">
                                        <span>{{ __('enums.OrderSource.'.$row['source']) }}</span>
                                        <span class="pos-share-track"><span style="width:{{ $pct }}%"></span></span>
                                        <span class="num">{{ M::usd($row['net_usd_cents']) }}</span>
                                        <span class="num muted">{{ $pct }}%</span>
                                    </div>
                                @endforeach
                                <button type="button" class="link" style="align-self:flex-start;margin-top:4px" wire:click="show('sources')">{{ __('reports.full_report') }}</button>
                            </div>
                        </div>

                        <div class="card card-pad stack" style="gap:16px">
                            <h3 class="pos-card-title">{{ __('reports.net_by_day') }}</h3>
                            @if (count($chart) <= 31)
                                <div class="pos-bars" role="img" aria-label="{{ __('reports.net_by_day') }}">
                                    @foreach ($chart as $bar)
                                        <div class="pos-bar-slot">
                                            <span class="num muted" style="font-size:12px">{{ $bar['net'] > 0 ? M::usd($bar['net']) : '' }}</span>
                                            <div class="pos-bar-pair"><div class="pos-bar" style="height:{{ max(1, (int) round($bar['net'] * 100 / $max)) }}%;width:60%"></div></div>
                                            <span class="muted" style="font-size:12px">{{ $bar['date']->translatedFormat(count($chart) > 10 ? 'j' : 'D j') }}</span>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>

                        <div class="card" style="overflow-x:auto">
                            @if ($days === [])
                                <p class="muted card-pad" style="margin:0">{{ __('reports.empty') }}</p>
                            @else
                                <table class="t num">
                                    <thead><tr>
                                        <th>{{ __('reports.day') }}</th><th class="r">{{ __('reports.orders') }}</th><th class="r">{{ __('reports.gross_before') }}</th>
                                        <th class="r">{{ __('reports.discounts') }}</th><th class="r">{{ __('reports.refunds') }}</th><th class="r">{{ __('reports.net') }}</th>
                                        <th class="r">KHQR</th><th class="r">{{ __('reports.cash') }}</th>
                                    </tr></thead>
                                    <tbody>
                                        @foreach ($days as $row)
                                            <tr>
                                                <td>{{ Carbon::parse($row['business_date'])->translatedFormat('D j') }}</td>
                                                <td class="r">{{ number_format($row['orders']) }}</td>
                                                <td class="r">{{ M::usd($row['gross_usd_cents'] + $row['discount_usd_cents']) }}</td>
                                                <td class="r">{{ $minus($row['discount_usd_cents']) }}</td>
                                                <td class="r">{{ $minus($row['refunds_usd_cents']) }}</td>
                                                <td class="r"><b>{{ M::usd($row['net_usd_cents']) }}</b></td>
                                                <td class="r">{{ M::usd($row['khqr_usd_cents']) }}</td>
                                                <td class="r">{{ M::usd($row['cash_usd_cents']) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                    <tfoot><tr class="pos-total-row">
                                        <td>{{ __('reports.total') }}</td>
                                        <td class="r">{{ number_format($totals->sum('orders')) }}</td>
                                        <td class="r">{{ M::usd($totals->sum('gross_usd_cents') + $totals->sum('discount_usd_cents')) }}</td>
                                        <td class="r">{{ $minus($totals->sum('discount_usd_cents')) }}</td>
                                        <td class="r">{{ $minus($totals->sum('refunds_usd_cents')) }}</td>
                                        <td class="r">{{ M::usd($totals->sum('net_usd_cents')) }}</td>
                                        <td class="r">{{ M::usd($totals->sum('khqr_usd_cents')) }}</td>
                                        <td class="r">{{ M::usd($totals->sum('cash_usd_cents')) }}</td>
                                    </tr></tfoot>
                                </table>
                            @endif
                        </div>
                        @break

                    @case ('items')
                    @case ('categories')
                    @case ('staff')
                    @case ('payments')
                    @case ('sources')
                        @php
                            $rows = match ($this->report) {
                                'items' => array_map(fn ($r) => [$r['name'], number_format($r['qty']), $r['sales_usd_cents']], $report->byItem()),
                                'categories' => array_map(fn ($r) => [$r['category_id'] === null ? __('reports.no_category') : $r['name'], number_format($r['qty']), $r['sales_usd_cents']], $report->byCategory()),
                                'staff' => array_map(fn ($r) => [$r['name'], number_format($r['orders']), $r['sales_usd_cents']], $report->byStaff()),
                                'payments' => array_map(fn ($r) => [PaymentMethod::from($r['method'])->label(), number_format($r['payments']), $r['amount_usd_cents']], $report->byPaymentMethod()),
                                'sources' => array_map(fn ($r) => [__('enums.OrderSource.'.$r['source']), number_format($r['orders']), $r['net_usd_cents']], $report->bySource()),
                            };
                            $countLabel = match ($this->report) {
                                'items', 'categories' => __('reports.qty'),
                                'payments' => __('reports.payments'),
                                default => __('reports.orders'),
                            };
                            $total = max(1, array_sum(array_column($rows, 2)));
                        @endphp
                        <div class="card" style="overflow-x:auto">
                            @if ($rows === [] || array_sum(array_column($rows, 2)) === 0 && $this->report !== 'sources')
                                <p class="muted card-pad" style="margin:0">{{ __('reports.empty') }}</p>
                            @else
                                <table class="t num">
                                    <thead><tr>
                                        <th>{{ __('reports.columns.'.$this->report) }}</th><th class="r">{{ $countLabel }}</th>
                                        <th class="r">{{ $this->report === 'payments' ? __('reports.amount') : __('reports.sales') }}</th><th class="r">{{ __('reports.share') }}</th>
                                    </tr></thead>
                                    <tbody>
                                        @foreach ($rows as [$name, $count, $amount])
                                            <tr><td>{{ $name }}</td><td class="r">{{ $count }}</td><td class="r"><b>{{ M::usd($amount) }}</b></td><td class="r muted">{{ (int) round($amount * 100 / $total) }}%</td></tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            @endif
                        </div>
                        @break

                    @case ('shifts')
                        @php $shifts = $report->shifts(); @endphp
                        <div class="card" style="overflow-x:auto">
                            @if ($shifts->isEmpty())
                                <p class="muted card-pad" style="margin:0">{{ __('reports.no_shifts') }}</p>
                            @else
                                <table class="t num">
                                    <thead><tr>
                                        <th>{{ __('reports.day') }}</th><th>{{ __('reports.branch') }}</th><th>{{ __('reports.staff') }}</th><th>{{ __('reports.time') }}</th>
                                        <th class="r">{{ __('reports.expected') }}</th><th class="r">{{ __('reports.counted') }}</th><th class="r">{{ __('reports.difference') }}</th>
                                    </tr></thead>
                                    <tbody>
                                        @foreach ($shifts as $shift)
                                            @php
                                                $tz = $tenant->timezone;
                                                $variance = $shift->variance_total_usd_cents;
                                            @endphp
                                            <tr>
                                                <td>{{ $shift->business_date->translatedFormat('D j M') }}</td>
                                                <td>{{ $shift->branch->name ?? '—' }}</td>
                                                <td>{{ $shift->opener->name ?? '—' }}</td>
                                                <td>{{ $shift->opened_at->setTimezone($tz)->format('H:i') }}–{{ $shift->closed_at?->setTimezone($tz)->format('H:i') ?? __('reports.open') }}</td>
                                                <td class="r">{{ $shift->expected_cash_usd_cents === null ? '—' : M::usd($shift->expected_cash_usd_cents) }}</td>
                                                <td class="r">{{ $shift->counted_cash_usd_cents === null ? '—' : M::usd($shift->counted_cash_usd_cents) }}</td>
                                                <td class="r">
                                                    @if ($variance === null)
                                                        <span class="muted">—</span>
                                                    @elseif (abs($variance) < 100)
                                                        <span class="badge badge-sm b-success"><x-filament::icon :icon="H::CheckCircle" />{{ $variance === 0 ? __('reports.exact') : M::usd($variance) }}</span>
                                                    @else
                                                        <span class="badge badge-sm b-danger"><x-filament::icon :icon="H::ExclamationTriangle" />{{ ($variance > 0 ? '+' : '−').M::usd(abs($variance)) }}</span>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            @endif
                        </div>
                        <a class="link" href="{{ \App\Filament\Office\Resources\Shifts\ShiftResource::getUrl() }}">{{ __('reports.all_shifts') }}</a>
                        @break

                    @case ('refunds')
                        @php $refunds = $report->refunds(); $voids = $report->voids(); @endphp
                        <div class="card" style="overflow-x:auto">
                            <h3 class="pos-card-title card-pad" style="margin:0">{{ __('reports.refunds') }} · {{ M::usd($refunds->sum('amount_usd_cents')) }}</h3>
                            @if ($refunds->isEmpty())
                                <p class="muted card-pad" style="margin:0;padding-top:0">{{ __('reports.no_refunds') }}</p>
                            @else
                                <table class="t num">
                                    <thead><tr><th>{{ __('reports.day') }}</th><th>{{ __('reports.order') }}</th><th>{{ __('reports.reason') }}</th><th>{{ __('reports.approved_by') }}</th><th>{{ __('reports.method') }}</th><th class="r">{{ __('reports.amount') }}</th></tr></thead>
                                    <tbody>
                                        @foreach ($refunds as $refund)
                                            <tr>
                                                <td>{{ $refund->created_at->setTimezone($tenant->timezone)->translatedFormat('D j M H:i') }}</td>
                                                <td>{{ $refund->order?->displayNumber() ?? '—' }}</td>
                                                <td>{{ $refund->reason }}</td>
                                                <td>{{ $refund->approver->name ?? '—' }}</td>
                                                <td>{{ $refund->method->label() }}</td>
                                                <td class="r"><b>{{ '−'.M::usd($refund->amount_usd_cents) }}</b></td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            @endif
                        </div>
                        <div class="card" style="overflow-x:auto">
                            <h3 class="pos-card-title card-pad" style="margin:0">{{ __('reports.voids') }} · {{ number_format($voids->count()) }}</h3>
                            @if ($voids->isEmpty())
                                <p class="muted card-pad" style="margin:0;padding-top:0">{{ __('reports.no_voids') }}</p>
                            @else
                                <table class="t num">
                                    <thead><tr><th>{{ __('reports.day') }}</th><th>{{ __('reports.order') }}</th><th>{{ __('reports.reason') }}</th><th>{{ __('reports.voided_by') }}</th><th class="r">{{ __('reports.amount') }}</th></tr></thead>
                                    <tbody>
                                        @foreach ($voids as $order)
                                            <tr>
                                                <td>{{ ($order->voided_at ?? $order->opened_at)->setTimezone($tenant->timezone)->translatedFormat('D j M H:i') }}</td>
                                                <td>{{ $order->displayNumber() }}</td>
                                                <td>{{ $order->void_reason ?? '—' }}</td>
                                                <td>{{ $order->voidedBy->name ?? '—' }}</td>
                                                <td class="r">{{ M::usd($order->total_usd_cents) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            @endif
                        </div>
                        @break

                    @case ('tax')
                        @php $days = $report->daily(); $totals = collect($days); @endphp
                        <div class="card" style="overflow-x:auto">
                            @if (! $tenant->vat_registered && $totals->sum('tax_usd_cents') === 0)
                                <p class="muted card-pad" style="margin:0">{{ __('reports.no_vat') }}</p>
                            @elseif ($days === [])
                                <p class="muted card-pad" style="margin:0">{{ __('reports.empty') }}</p>
                            @else
                                <table class="t num">
                                    <thead><tr><th>{{ __('reports.day') }}</th><th class="r">{{ __('reports.orders') }}</th><th class="r">{{ __('reports.net') }}</th><th class="r">{{ __('reports.service') }}</th><th class="r">{{ __('reports.vat') }}</th></tr></thead>
                                    <tbody>
                                        @foreach ($days as $row)
                                            <tr><td>{{ Carbon::parse($row['business_date'])->translatedFormat('D j') }}</td><td class="r">{{ number_format($row['orders']) }}</td><td class="r">{{ M::usd($row['net_usd_cents']) }}</td><td class="r">{{ M::usd($row['service_usd_cents']) }}</td><td class="r"><b>{{ M::usd($row['tax_usd_cents']) }}</b></td></tr>
                                        @endforeach
                                    </tbody>
                                    <tfoot><tr class="pos-total-row"><td>{{ __('reports.total') }}</td><td class="r">{{ number_format($totals->sum('orders')) }}</td><td class="r">{{ M::usd($totals->sum('net_usd_cents')) }}</td><td class="r">{{ M::usd($totals->sum('service_usd_cents')) }}</td><td class="r">{{ M::usd($totals->sum('tax_usd_cents')) }}</td></tr></tfoot>
                                </table>
                            @endif
                        </div>
                        <a class="link" href="{{ \App\Filament\Office\Resources\TaxDocuments\TaxDocumentResource::getUrl() }}">{{ __('reports.tax_documents') }}</a>
                        @break
                @endswitch
            </div>
        </div>
    </div>
</x-filament-panels::page>
