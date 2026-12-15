@php
    use App\Services\Money\MoneyFormatter as M;
    use App\Services\Money\Money;
    use App\Services\Reports\DashboardSummary;
    use Filament\Support\Icons\Heroicon as H;
    use Illuminate\Support\Carbon;

    $date = Carbon::parse($summary->to);
    $compareDate = Carbon::parse($summary->compareTo);
    $single = $summary->isSingleDay();
    $vs = $single
        ? __('dashboard.vs_weekday', ['day' => $compareDate->translatedFormat('l')])
        : __('dashboard.vs_previous', ['days' => count($trend)]);
    $vsShort = $single ? __('dashboard.vs_weekday_short', ['day' => $compareDate->translatedFormat('D')]) : __('dashboard.vs_before_short');
    $periodLabel = __('dashboard.periods.'.$summary->period);

    // Up/down line under a KPI: colour + icon + words (spec: status is never colour alone).
    $delta = function (?int $tenths, bool $higherIsBetter = true) use ($vs): ?array {
        if ($tenths === null) {
            return null;
        }
        $good = $tenths === 0 ? null : (($tenths > 0) === $higherIsBetter);

        return [
            'class' => $good === null ? 'muted' : ($good ? 'pos-up' : 'pos-down'),
            'icon' => $tenths >= 0 ? H::ArrowUp : H::ArrowDown,
            'text' => number_format(abs($tenths) / 10, 1).'% '.$vs,
        ];
    };

    $max = max(1, ...array_map(fn ($r) => max($r['now'], $r['before']), $trend));
    $busiest = collect($trend)->sortByDesc('now')->first();
    $payColors = ['khqr' => 'var(--color-brand-600)', 'cash_usd' => 'var(--color-chart-teal)', 'cash_khr' => 'var(--color-chart-amber)', 'card' => 'var(--color-ink-700)', 'other' => 'var(--color-ink-400)'];
    $payIcons = ['khqr' => H::OutlinedQrCode, 'cash_usd' => H::OutlinedBanknotes, 'cash_khr' => H::OutlinedBanknotes, 'card' => H::OutlinedCreditCard, 'other' => H::OutlinedEllipsisHorizontalCircle];
    $srcColors = ['pos' => 'var(--color-ink-700)', 'qr' => 'var(--color-brand-600)', 'waiter' => 'var(--color-ink-400)'];
    $srcIcons = ['pos' => H::OutlinedComputerDesktop, 'qr' => H::OutlinedQrCode, 'waiter' => H::OutlinedUser];
    $riel = fn (int $cents): string => $rate ? M::khr($shop->khrRounding()->apply(Money::usdCentsToKhr($cents, $rate->toRate()))) : '';
    $up = fn (?int $pct): array => $pct === null ? ['muted', '—'] : [$pct >= 0 ? 'pos-up' : 'pos-down', ($pct >= 0 ? '+' : '−').abs($pct).'%'];
@endphp

<div class="pos pos-page">
    <header class="pos-page-header">
        <div class="pos-phone-only">@livewire('office.shop-switcher', ['compact' => true])</div>
        <div class="stack pos-desk-only" style="gap:2px">
            <h1>{{ $this->getTitle() }}</h1>
            <span class="muted" style="font-size:14px">
                @if ($single)
                    {{ $date->translatedFormat('l j M') }}@if ($summary->to === $today) · {{ __('dashboard.updated', ['time' => now($shop->timezone)->format('H:i')]) }}@endif · {{ __('dashboard.compared', ['what' => $vs]) }}
                @else
                    {{ Carbon::parse($summary->from)->translatedFormat('j M') }} – {{ $date->translatedFormat('j M') }} · {{ __('dashboard.compared', ['what' => $vs]) }}
                @endif
            </span>
        </div>
        <div class="row wrap" style="gap:8px">
            <div class="seg seg-sm pos-period" role="tablist" aria-label="{{ __('dashboard.period') }}">
                @foreach (DashboardSummary::PERIODS as $key => $days)
                    <button type="button" role="tab" aria-selected="{{ $summary->period === $key ? 'true' : 'false' }}" wire:click="setPeriod('{{ $key }}')">{{ __('dashboard.periods.'.$key) }}</button>
                @endforeach
            </div>
            <label class="btn btn-secondary btn-sm pos-date pos-desk-only">
                <x-filament::icon :icon="H::OutlinedCalendar" class="pos-ic16" />
                <span>{{ $date->translatedFormat('D j M') }}</span>
                <input type="date" wire:model.live="date" max="{{ $today }}" aria-label="{{ __('dashboard.date') }}">
            </label>
            <button type="button" class="btn btn-secondary btn-sm pos-desk-only" wire:click="export" wire:loading.attr="disabled" wire:target="export">
                <x-filament::icon :icon="H::OutlinedArrowDownTray" class="pos-ic16" />{{ __('dashboard.export') }}
            </button>
        </div>
    </header>

    <div class="pos-page-body" wire:loading.class="pos-busy" wire:target="setPeriod,date">
        {{-- Phone (BO-Dashboard-Mobile): one card with the day's net sales --}}
        <div class="card pos-kpi pos-phone-only">
            <span class="pos-kpi-label">{{ __('dashboard.kpi.net') }} · {{ $single ? $date->translatedFormat('D j M') : $periodLabel }}</span>
            <span class="num pos-kpi-value" style="font-size:34px">{{ M::usd($kpis['net']) }}</span>
            <span class="num muted" style="font-size:14px">{{ collect([$riel($kpis['net']), trans_choice('dashboard.orders_count', $kpis['orders'], ['n' => number_format($kpis['orders'])])])->filter()->join(' · ') }}</span>
            @if ($d = $delta(DashboardSummary::changeTenths($kpis['net'], $kpis['net_before'])))
                <span class="num pos-delta {{ $d['class'] }}"><x-filament::icon :icon="$d['icon']" class="pos-ic14" />{{ $d['text'] }}</span>
            @endif
        </div>

        {{-- BO-States "Empty · first day": nothing sold yet today --}}
        @if ($single && $summary->to === $today && $kpis['orders'] === 0)
            <div class="card card-pad pos-empty">
                <x-filament::icon :icon="H::OutlinedShoppingBag" class="pos-empty-icon" />
                <h2>{{ __('dashboard.empty.title') }}</h2>
                <p class="muted">{{ __('dashboard.empty.text') }}</p>
                <div class="row wrap" style="gap:8px;justify-content:center">
                    <a class="btn btn-primary" href="{{ \App\Filament\Office\Resources\Branches\BranchResource::getUrl() }}">{{ __('dashboard.empty.set_up') }}</a>
                    <button type="button" class="btn btn-secondary" wire:click="$set('date', '{{ Carbon::parse($today)->subDay()->toDateString() }}')">{{ __('dashboard.empty.yesterday') }}</button>
                </div>
            </div>
        @endif

        {{-- Things to act on --}}
        @if (array_filter($alerts))
            <span class="eyebrow pos-phone-only">{{ __('dashboard.attention', ['n' => count(array_filter($alerts))]) }}</span>
            <div class="pos-alerts">
                @if ($alerts['low_stock'])
                    <a href="{{ \App\Filament\Office\Resources\StockLevels\StockLevelResource::getUrl() }}" class="card pos-alert" style="border-color:var(--color-danger-line)">
                        <span class="badge b-danger"><x-filament::icon :icon="H::OutlinedExclamationTriangle" />{{ __('dashboard.alerts.low_stock') }}</span>
                        <span class="grow" style="font-size:14px"><b>{{ $alerts['low_stock']['name'] }}</b> {{ trans_choice('dashboard.alerts.left', $alerts['low_stock']['qty'], ['n' => number_format($alerts['low_stock']['qty'])]) }}@if ($alerts['low_stock']['more'] > 0) · {{ trans_choice('dashboard.alerts.more_items', $alerts['low_stock']['more'], ['n' => $alerts['low_stock']['more']]) }}@endif</span>
                        <x-filament::icon :icon="H::ChevronRight" class="pos-ic16 muted" />
                    </a>
                @endif
                @if ($alerts['variance'])
                    @php $v = $alerts['variance']; $short = ($v['usd'] < 0 || $v['khr'] < 0); @endphp
                    <a href="{{ \App\Filament\Office\Resources\Shifts\ShiftResource::getUrl() }}" class="card pos-alert">
                        <span class="badge b-warning"><x-filament::icon :icon="H::OutlinedScale" />{{ __('dashboard.alerts.variance') }}</span>
                        <span class="grow" style="font-size:14px">{{ $v['device'] }} {{ $short ? __('dashboard.alerts.short') : __('dashboard.alerts.over') }}
                            <b class="num">{{ collect([$v['usd'] !== 0 ? M::usd(abs($v['usd'])) : null, $v['khr'] !== 0 ? M::khr(abs($v['khr'])) : null])->filter()->join(' + ') }}</b>@if ($v['staff']) · {{ $v['staff'] }}@endif</span>
                        <x-filament::icon :icon="H::ChevronRight" class="pos-ic16 muted" />
                    </a>
                @endif
                @if ($alerts['offline'])
                    @php $o = $alerts['offline']; @endphp
                    <a href="{{ \App\Filament\Office\Resources\Branches\BranchResource::getUrl() }}" class="card pos-alert">
                        <span class="badge b-warning"><x-filament::icon :icon="H::OutlinedSignalSlash" />{{ __('dashboard.alerts.offline') }}</span>
                        <span class="grow" style="font-size:14px">{{ $o['branch'] }} {{ $o['device'] }} · {{ $o['since'] ? __('dashboard.alerts.last_seen', ['ago' => $o['since']->diffForHumans(short: true, syntax: \Carbon\CarbonInterface::DIFF_ABSOLUTE)]) : __('dashboard.alerts.never_seen') }}@if ($o['more'] > 0) · {{ trans_choice('dashboard.alerts.more_devices', $o['more'], ['n' => $o['more']]) }}@endif</span>
                        <x-filament::icon :icon="H::ChevronRight" class="pos-ic16 muted" />
                    </a>
                @endif
            </div>
        @endif

        {{-- KPIs --}}
        <div class="pos-kpis">
            <div class="card pos-kpi pos-desk-only">
                <span class="pos-kpi-label">{{ __('dashboard.kpi.net') }}</span>
                <span class="num pos-kpi-value">{{ M::usd($kpis['net']) }}</span>
                <span class="num muted" style="font-size:13px">{{ $riel($kpis['net']) }}</span>
                @if ($d = $delta(DashboardSummary::changeTenths($kpis['net'], $kpis['net_before'])))
                    <span class="num pos-delta {{ $d['class'] }}"><x-filament::icon :icon="$d['icon']" class="pos-ic14" />{{ $d['text'] }}</span>
                @endif
            </div>
            <div class="card pos-kpi pos-desk-only">
                <span class="pos-kpi-label">{{ __('dashboard.kpi.orders') }}</span>
                <span class="num pos-kpi-value">{{ number_format($kpis['orders']) }}</span>
                <span class="num muted" style="font-size:13px">{{ __('dashboard.kpi.average', ['amount' => M::usd($kpis['average'])]) }}</span>
                @if ($d = $delta(DashboardSummary::changeTenths($kpis['orders'], $kpis['orders_before'])))
                    <span class="num pos-delta {{ $d['class'] }}"><x-filament::icon :icon="$d['icon']" class="pos-ic14" />{{ $d['text'] }}</span>
                @endif
            </div>
            <div class="card pos-kpi pos-phone-only">
                <span class="pos-kpi-label">{{ __('dashboard.kpi.average_label') }}</span>
                <span class="num pos-kpi-value">{{ M::usd($kpis['average']) }}</span>
                <span class="num muted" style="font-size:13px">{{ trans_choice('dashboard.orders_count', $kpis['orders'], ['n' => number_format($kpis['orders'])]) }}</span>
            </div>
            <div class="card pos-kpi">
                <span class="pos-kpi-label">{{ __('dashboard.kpi.refunds') }}</span>
                <span class="num pos-kpi-value">{{ M::usd($kpis['refunds']) }}</span>
                <span class="num muted" style="font-size:13px">{{ trans_choice('dashboard.kpi.refund_count', $kpis['refunds_count'], ['n' => $kpis['refunds_count']]) }} · {{ trans_choice('dashboard.kpi.void_count', $kpis['voids'], ['n' => $kpis['voids']]) }}</span>
                @if ($d = $delta(DashboardSummary::changeTenths($kpis['refunds'], $kpis['refunds_before']), higherIsBetter: false))
                    <span class="num pos-delta {{ $d['class'] }}"><x-filament::icon :icon="$d['icon']" class="pos-ic14" />{{ $d['text'] }}</span>
                @endif
            </div>
            <div class="card pos-kpi pos-desk-only">
                <span class="pos-kpi-label">{{ __('dashboard.kpi.margin') }}</span>
                @if ($kpis['margin'] === null)
                    <span class="num pos-kpi-value muted">—</span>
                    <span class="muted" style="font-size:13px">{{ __('dashboard.kpi.margin_needs_costs') }}</span>
                @else
                    <span class="num pos-kpi-value">{{ number_format($kpis['margin'] / 10, 1) }}%</span>
                    @if ($kpis['margin_before'] !== null && ($pts = $kpis['margin'] - $kpis['margin_before']) !== 0)
                        <span class="num pos-delta {{ $pts > 0 ? 'pos-up' : 'pos-down' }}"><x-filament::icon :icon="$pts > 0 ? H::ArrowUp : H::ArrowDown" class="pos-ic14" />{{ __('dashboard.kpi.margin_pts', ['pts' => number_format(abs($pts) / 10, 1), 'what' => $vs]) }}</span>
                    @else
                        <span class="muted" style="font-size:13px">{{ __('dashboard.kpi.margin_note') }}</span>
                    @endif
                @endif
            </div>
        </div>

        <div class="pos-split">
            {{-- Sales by hour / day --}}
            <div class="card pos-chart-card" style="flex:2 1 560px">
                <div class="row between wrap" style="gap:8px">
                    <span class="pos-card-title">{{ $single ? __('dashboard.by_hour') : __('dashboard.by_day') }}</span>
                    <span class="row muted" style="gap:14px;font-size:13px">
                        <span class="row" style="gap:6px"><span class="pos-key" style="background:var(--color-brand-600)"></span>{{ $periodLabel }}</span>
                        <span class="row" style="gap:6px"><span class="pos-key" style="background:var(--color-line-strong)"></span>{{ $single ? __('dashboard.legend_before', ['day' => $compareDate->translatedFormat('l')]) : __('dashboard.previous') }}</span>
                    </span>
                </div>
                <div class="pos-bars" role="img" aria-label="{{ $single ? __('dashboard.by_hour') : __('dashboard.by_day') }}">
                    @foreach ($trend as $i => $row)
                        @php
                            $label = $single
                                ? ((int) $row['label'] % 3 === 0 ? $row['label'] : '')
                                : (count($trend) <= 7 || $i % 5 === 0 || $loop->last ? Carbon::parse($row['label'])->translatedFormat(count($trend) <= 7 ? 'D' : 'j') : '');
                            $name = $single ? $row['label'].':00' : Carbon::parse($row['label'])->translatedFormat('D j M');
                        @endphp
                        <div class="pos-bar-slot">
                            <div class="pos-bar-pair">
                                <div class="pos-bar pos-bar-before" style="height:{{ round($row['before'] / $max * 100, 1) }}%" title="{{ __('dashboard.previous') }} {{ $name }} {{ M::usd($row['before']) }}"></div>
                                <div class="pos-bar" style="height:{{ round($row['now'] / $max * 100, 1) }}%" title="{{ $name }} {{ M::usd($row['now']) }}"></div>
                            </div>
                            <span class="num muted" style="font-size:11px;height:14px">{{ $label }}</span>
                        </div>
                    @endforeach
                </div>
                @if ($busiest && $busiest['now'] > 0)
                    <span class="muted" style="font-size:13px">
                        @if ($single)
                            {{ __('dashboard.busiest_hour', ['from' => $busiest['label'].':00', 'to' => ((int) $busiest['label'] + 1).':00', 'amount' => M::usd($busiest['now'])]) }}
                        @else
                            {{ __('dashboard.best_day', ['day' => Carbon::parse($busiest['label'])->translatedFormat('D j M'), 'amount' => M::usd($busiest['now'])]) }}
                        @endif
                    </span>
                @endif
            </div>

            {{-- Payment methods --}}
            <div class="card pos-chart-card" style="flex:1 1 300px">
                <div class="row between">
                    <span class="pos-card-title">{{ __('dashboard.payments') }}</span>
                    <span class="muted" style="font-size:13px">{{ $periodLabel }}</span>
                </div>
                @include('pos.office.partials.share-bar', ['rows' => $payments, 'colors' => $payColors, 'label' => __('dashboard.payments')])
                <div class="stack" style="gap:10px;font-size:14px">
                    @foreach ($payments as $p)
                        <div class="row" style="gap:10px">
                            <span class="pos-key" style="background:{{ $payColors[$p['key']] }}"></span>
                            <x-filament::icon :icon="$payIcons[$p['key']]" class="pos-ic16 muted" />
                            <span class="grow">{{ __('dashboard.methods.'.$p['key']) }}</span>
                            <span class="num muted">{{ $p['share'] }}%</span>
                            <span class="num" style="min-width:80px;text-align:right;font-weight:600">{{ M::usd($p['amount']) }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="pos-split">
            {{-- Top items --}}
            <div class="card" style="overflow:hidden;flex:1 1 360px;align-self:flex-start">
                <div class="row between" style="padding:16px 20px">
                    <span class="pos-card-title">{{ __('dashboard.top_items') }}</span>
                    <a href="{{ \App\Filament\Office\Pages\Reports::getUrl() }}" style="font-size:13px">{{ __('dashboard.all_items') }}</a>
                </div>
                @if ($items === [])
                    <p class="muted" style="padding:0 20px 20px;margin:0;font-size:14px">{{ __('dashboard.no_sales') }}</p>
                @else
                    <ol class="pos-rank pos-phone-only">
                        @foreach (array_slice($items, 0, 4) as $i => $item)
                            <li>
                                <span class="num muted" style="width:16px;font-weight:600">{{ $i + 1 }}</span>
                                <span class="stack grow" style="gap:0">
                                    <span style="font-weight:600;font-size:14px">{{ $item['name_en'] }}</span>
                                    <span class="num muted" style="font-size:12px">{{ __('dashboard.sold_count', ['n' => number_format($item['qty'])]) }}</span>
                                </span>
                                <span class="num" style="font-weight:600">{{ M::usd($item['sales']) }}</span>
                            </li>
                        @endforeach
                    </ol>
                    <table class="t pos-desk-only">
                        <thead>
                            <tr>
                                <th scope="col" style="width:46%">{{ __('dashboard.item') }}</th>
                                <th scope="col" class="r" style="width:14%">{{ __('dashboard.sold') }}</th>
                                <th scope="col" class="r" style="width:20%">{{ __('dashboard.sales') }}</th>
                                <th scope="col" class="r" style="width:20%">{{ $vsShort }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($items as $item)
                                @php [$cls, $txt] = $up($item['change']); @endphp
                                <tr>
                                    <td>
                                        <div class="stack" style="gap:0">
                                            <span style="font-weight:600">{{ $item['name_en'] }}</span>
                                            @if ($item['name_km'])<span class="km muted" lang="km" style="font-size:12px">{{ $item['name_km'] }}</span>@endif
                                        </div>
                                    </td>
                                    <td class="num r">{{ number_format($item['qty']) }}</td>
                                    <td class="num r">{{ M::usd($item['sales']) }}</td>
                                    <td class="num r {{ $cls }}" style="font-weight:600">{{ $txt }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>

            <div class="stack" style="gap:16px;flex:1 1 360px;min-width:0">
                {{-- Sales by order source --}}
                <div class="card stack" style="padding:20px;gap:12px">
                    <div class="row between">
                        <span class="pos-card-title">{{ __('dashboard.by_source') }}</span>
                        <span class="muted" style="font-size:13px">{{ $periodLabel }}</span>
                    </div>
                    @include('pos.office.partials.share-bar', ['rows' => $sources, 'colors' => $srcColors, 'label' => __('dashboard.by_source')])
                    <div class="stack" style="gap:8px;font-size:14px">
                        @foreach ($sources as $s)
                            <div class="row" style="gap:10px">
                                <span class="src {{ $s['key'] === 'qr' ? 'src-qr' : '' }}"><x-filament::icon :icon="$srcIcons[$s['key']]" class="pos-ic14" />{{ \App\Enums\OrderSource::from($s['key'])->getLabel() }}</span>
                                <span class="grow"></span>
                                <span class="num muted">{{ $s['share'] }}% · {{ trans_choice('dashboard.orders_count', $s['orders'], ['n' => number_format($s['orders'])]) }}</span>
                                <span class="num" style="min-width:80px;text-align:right;font-weight:600">{{ M::usd($s['amount']) }}</span>
                            </div>
                        @endforeach
                    </div>
                    @php $qr = collect($sources)->firstWhere('key', 'qr'); $pos = collect($sources)->firstWhere('key', 'pos'); @endphp
                    @if ($qr && $pos && $qr['orders'] > 0 && $pos['orders'] > 0)
                        <span class="muted" style="font-size:13px">{{ __('dashboard.qr_average', ['qr' => M::usd($qr['average']), 'pos' => M::usd($pos['average'])]) }}</span>
                    @endif
                </div>

                {{-- Branches --}}
                @if (count($branches) > 1)
                    <div class="card" style="overflow:hidden">
                        <div style="padding:16px 20px"><span class="pos-card-title">{{ __('dashboard.branches') }}</span></div>
                        <table class="t">
                            <thead>
                                <tr>
                                    <th scope="col">{{ __('dashboard.branch') }}</th>
                                    <th scope="col" class="r">{{ __('dashboard.sales') }}</th>
                                    <th scope="col" class="r">{{ __('dashboard.kpi.orders') }}</th>
                                    <th scope="col">{{ __('dashboard.devices') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($branches as $b)
                                    <tr>
                                        <td style="font-weight:600">{{ $b['name'] }}</td>
                                        <td class="num r">{{ M::usd($b['sales']) }}</td>
                                        <td class="num r">{{ number_format($b['orders']) }}</td>
                                        <td>
                                            @if ($b['offline'] > 0)
                                                <span class="badge b-warning"><x-filament::icon :icon="H::OutlinedSignalSlash" />{{ trans_choice('dashboard.offline_count', $b['offline'], ['n' => $b['offline']]) }}</span>
                                            @elseif ($b['online'] > 0)
                                                <span class="badge b-success"><x-filament::icon :icon="H::Check" />{{ trans_choice('dashboard.online_count', $b['online'], ['n' => $b['online']]) }}</span>
                                            @else
                                                <span class="muted" style="font-size:13px">{{ __('dashboard.no_devices') }}</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                {{-- Telegram daily summary --}}
                <div class="card stack" style="padding:20px;gap:12px">
                    <div class="row between">
                        <span class="row pos-card-title" style="gap:8px"><x-filament::icon :icon="H::OutlinedPaperAirplane" class="pos-ic18" style="color:var(--color-brand-600)" />{{ __('dashboard.telegram') }}</span>
                        @if ($telegram)
                            @if ($telegram['sent'])
                                <span class="badge b-success"><x-filament::icon :icon="H::CheckCircle" />{{ __('dashboard.telegram_sent', ['time' => $telegram['time']]) }}</span>
                            @else
                                <span class="badge b-neutral"><x-filament::icon :icon="H::OutlinedClock" />{{ __('dashboard.telegram_at', ['time' => $telegram['time']]) }}</span>
                            @endif
                        @endif
                    </div>
                    @if ($telegram)
                        <div class="pos-telegram">{{ $telegram['text'] }}</div>
                    @else
                        <span class="muted" style="font-size:14px">{{ __('dashboard.telegram_off') }}</span>
                    @endif
                    <a href="{{ \App\Filament\Office\Pages\BusinessSettings::getUrl() }}#telegram" style="font-size:13px">{{ $telegram ? __('dashboard.telegram_change') : __('dashboard.telegram_setup') }}</a>
                </div>
            </div>
        </div>
    </div>
</div>
