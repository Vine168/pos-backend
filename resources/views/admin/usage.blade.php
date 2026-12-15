{{-- Admin-Usage --}}
@php
    use App\Filament\Admin\Resources\Tenants\TenantResource;
    use App\Services\Money\MoneyFormatter as M;

    $compact = fn (int $cents): string => $cents >= 100_000_000 ? '$'.number_format($cents / 100_000_000, 2).'M' : ($cents >= 100_000 ? '$'.number_format($cents / 100_000, 1).'k' : M::usdShort($cents));
    $max = max(1, ...array_column($chart, 'net'));
@endphp

<x-filament-panels::page>
    <div class="pos">
        <div class="stack" style="gap:20px">
            <div class="pos-admin-kpis">
                <div class="card pos-kpi">
                    <span class="pos-kpi-label">{{ __('admin.usage.sales', ['n' => \App\Filament\Admin\Pages\Usage::DAYS]) }}</span>
                    <span class="num pos-kpi-value">{{ $compact($net) }}</span>
                    <span class="num muted">{{ trans_choice('admin.n_orders', $orders, ['n' => number_format($orders)]) }}</span>
                </div>
                <div class="card pos-kpi">
                    <span class="pos-kpi-label">{{ __('admin.usage.active_devices') }}</span>
                    <span class="num pos-kpi-value">{{ number_format($activeDevices) }}</span>
                    <span class="num muted">{{ __('admin.usage.of_registered', ['n' => number_format($devices)]) }}</span>
                </div>
                <div class="card pos-kpi">
                    <span class="pos-kpi-label">{{ __('admin.usage.khqr_fast') }}</span>
                    <span class="num pos-kpi-value">{{ $khqrFast === null ? '—' : $khqrFast.'%' }}</span>
                    <span class="num muted">{{ $khqrFast === null ? __('admin.usage.no_khqr') : __('admin.usage.khqr_rest', ['expired' => $khqrExpired, 'failed' => $khqrFailed]) }}</span>
                </div>
            </div>

            <section class="card card-pad stack" style="gap:16px">
                <h3 class="pos-card-title" style="margin:0">{{ __('admin.usage.per_day') }}</h3>
                <div class="pos-bars" role="img" aria-label="{{ __('admin.usage.per_day') }}">
                    @foreach ($chart as $bar)
                        <div class="pos-bar-slot" title="{{ $bar['date']->translatedFormat('j M') }} · {{ M::usd($bar['net']) }}">
                            <div class="pos-bar-pair" style="height:160px"><div class="pos-bar" style="height:{{ max(1, (int) round($bar['net'] * 100 / $max)) }}%;width:70%"></div></div>
                            <span class="muted num" style="font-size:11px">{{ $bar['date']->format('j') }}</span>
                        </div>
                    @endforeach
                </div>
            </section>

            <div class="pos-admin-two">
                <section class="card card-pad stack" style="gap:12px">
                    <h3 class="pos-card-title" style="margin:0">{{ __('admin.usage.features') }}</h3>
                    @foreach ($features as $key => $pct)
                        <div class="pos-share" style="grid-template-columns: minmax(140px, 1fr) 2fr 40px">
                            <span>{{ __('admin.usage.feature.'.$key) }}</span>
                            <span class="pos-share-track"><span style="width:{{ $pct }}%"></span></span>
                            <span class="num">{{ $pct }}%</span>
                        </div>
                    @endforeach
                </section>

                <section class="card" style="overflow-x:auto">
                    <h3 class="pos-card-title card-pad" style="margin:0">{{ __('admin.usage.top', ['n' => \App\Filament\Admin\Pages\Usage::DAYS]) }}</h3>
                    @if ($top === [])
                        <p class="muted card-pad" style="margin:0;padding-top:0">{{ __('admin.usage.no_sales') }}</p>
                    @else
                        <table class="t num">
                            <thead><tr><th>{{ __('admin.clients.client') }}</th><th class="r">{{ __('admin.usage.sales_col') }}</th><th class="r">{{ __('admin.usage.orders') }}</th></tr></thead>
                            <tbody>
                                @foreach ($top as $row)
                                    <tr><td><a class="link" href="{{ TenantResource::getUrl('view', ['record' => $row['id']]) }}">{{ $row['name'] }}</a></td><td class="r"><b>{{ M::usdShort($row['net']) }}</b></td><td class="r">{{ number_format($row['orders']) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </section>
            </div>
        </div>
    </div>
</x-filament-panels::page>
