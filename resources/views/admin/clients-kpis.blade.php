{{-- Admin-Clients: the four numbers above the list. --}}
@php use App\Services\Money\MoneyFormatter as M; @endphp
<div class="pos">
    <div class="pos-admin-kpis">
        <div class="card pos-kpi">
            <span class="pos-kpi-label">{{ __('admin.clients.kpi.paying') }}</span>
            <span class="num pos-kpi-value">{{ number_format($totals['paying']) }}</span>
            <span class="num muted">{{ __('admin.clients.kpi.paying_new', ['n' => $totals['paying_new']]) }}</span>
        </div>
        <div class="card pos-kpi">
            <span class="pos-kpi-label">{{ __('admin.clients.kpi.mrr') }}</span>
            <span class="num pos-kpi-value">{{ M::usdShort($totals['mrr']) }}</span>
            <span class="num muted">{{ __('admin.clients.kpi.mrr_avg', ['amount' => M::usdShort($totals['mrr_avg'])]) }}</span>
        </div>
        <div class="card pos-kpi">
            <span class="pos-kpi-label">{{ __('admin.clients.kpi.trials') }}</span>
            <span class="num pos-kpi-value">{{ number_format($totals['trials']) }}</span>
            <span class="num muted">{{ __('admin.clients.kpi.trials_ending', ['n' => $totals['trials_ending']]) }}</span>
        </div>
        <div class="card pos-kpi" @if ($totals['past_due'] > 0) style="border-color:var(--color-danger-line)" @endif>
            <span class="pos-kpi-label">{{ __('admin.clients.kpi.past_due') }}</span>
            <span class="num pos-kpi-value">{{ number_format($totals['past_due']) }}</span>
            <span class="num muted">{{ __('admin.clients.kpi.outstanding', ['amount' => M::usdShort($totals['outstanding'])]) }}</span>
        </div>
    </div>
</div>
