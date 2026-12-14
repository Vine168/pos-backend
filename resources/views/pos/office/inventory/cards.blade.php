@php
    use App\Models\StockItemLevel;
    use App\Services\Money\MoneyFormatter as M;
    use App\Services\Stock\InventoryStats;
    use Illuminate\Support\Carbon;

    /** @var InventoryStats $stats */
    $low = $stats->low();
    $expiring = $stats->expiring();
    $orders = $stats->openOrders();
    $names = fn ($levels) => $levels->take(3)->map(fn (StockItemLevel $l) => mb_strtolower((string) $l->stockItem->translate('name')))->join(', ');
    $day = function (?Carbon $date): string {
        if ($date === null) {
            return '';
        }
        return $date->isToday() || $date->isPast() ? __('inventory.today') : $date->translatedFormat('D');
    };
    $nextOrder = $orders->first();
@endphp

<div class="pos">
    <div class="pos-kpis" style="margin-bottom:8px">
        <div class="card pos-kpi">
            <span class="pos-kpi-label">{{ __('inventory.cards.low') }}</span>
            <span class="num pos-kpi-value {{ $low->isNotEmpty() ? 'pos-down' : '' }}">{{ trans_choice('inventory.items_count', $low->count(), ['n' => $low->count()]) }}</span>
            <span class="muted pos-ellipsis" style="font-size:13px">{{ $low->isEmpty() ? __('inventory.cards.none_low') : ucfirst($names($low)) }}</span>
        </div>
        <div class="card pos-kpi">
            <span class="pos-kpi-label">{{ __('inventory.cards.expiring', ['days' => InventoryStats::EXPIRY_DAYS]) }}</span>
            <span class="num pos-kpi-value">{{ trans_choice('inventory.items_count', $expiring->count(), ['n' => $expiring->count()]) }}</span>
            <span class="muted pos-ellipsis" style="font-size:13px">
                {{ $expiring->isEmpty() ? __('inventory.cards.none_expiring') : ucfirst($expiring->take(3)->map(fn ($l) => mb_strtolower((string) $l->stockItem->translate('name')).' '.$day($l->expires_on))->join(', ')) }}
            </span>
        </div>
        <div class="card pos-kpi">
            <span class="pos-kpi-label">{{ __('inventory.cards.value') }}</span>
            <span class="num pos-kpi-value">{{ M::usd($stats->value()) }}</span>
            <span class="muted" style="font-size:13px">{{ __('inventory.cards.value_note') }}</span>
        </div>
        <div class="card pos-kpi">
            <span class="pos-kpi-label">{{ __('inventory.cards.orders') }}</span>
            <span class="num pos-kpi-value">{{ number_format($orders->count()) }}</span>
            <span class="muted pos-ellipsis" style="font-size:13px">
                @if ($nextOrder)
                    {{ $nextOrder->reference() }}@if ($nextOrder->expected_on) · {{ __('inventory.arrives', ['day' => $day($nextOrder->expected_on)]) }}@endif
                @else
                    {{ __('inventory.cards.none_orders') }}
                @endif
            </span>
        </div>
    </div>
</div>
