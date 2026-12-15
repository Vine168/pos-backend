{{-- Admin-Subscriptions: this month's billing. --}}
@php use App\Services\Money\MoneyFormatter as M; @endphp
<div class="pos">
    <div class="pos-admin-kpis">
        <div class="card pos-kpi">
            <span class="pos-kpi-label">{{ __('admin.invoices.kpi.billed', ['month' => \App\Services\Billing\BillingClock::today()->translatedFormat('F')]) }}</span>
            <span class="num pos-kpi-value">{{ M::usdShort($kpis['billed']) }}</span>
            <span class="num muted">{{ trans_choice('admin.invoices.n_invoices', $kpis['invoices'], ['n' => $kpis['invoices']]) }}</span>
        </div>
        <div class="card pos-kpi">
            <span class="pos-kpi-label">{{ __('admin.invoices.kpi.collected') }}</span>
            <span class="num pos-kpi-value">{{ M::usdShort($kpis['collected']) }}</span>
            <span class="num muted">{{ $kpis['billed'] > 0 ? (int) round($kpis['collected'] * 100 / $kpis['billed']).'% · ' : '' }}{{ __('admin.invoices.kpi.n_paid', ['n' => $kpis['paid']]) }}</span>
        </div>
        <div class="card pos-kpi" @if ($kpis['overdue'] > 0) style="border-color:var(--color-danger-line)" @endif>
            <span class="pos-kpi-label">{{ __('admin.invoices.kpi.outstanding') }}</span>
            <span class="num pos-kpi-value">{{ M::usdShort($kpis['outstanding']) }}</span>
            <span class="num muted">{{ trans_choice('admin.invoices.n_invoices', $kpis['open'], ['n' => $kpis['open']]) }} · {{ __('admin.invoices.kpi.n_overdue', ['n' => $kpis['overdue']]) }}</span>
        </div>
        <div class="card pos-kpi">
            <span class="pos-kpi-label">{{ __('admin.invoices.kpi.cancelled') }}</span>
            <span class="num pos-kpi-value">{{ $kpis['cancelled'] }}</span>
            <span class="num muted">{{ __('admin.invoices.kpi.cancelled_share', ['n' => $kpis['cancelled_share']]) }}</span>
        </div>
    </div>
</div>
