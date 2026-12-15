@php
    use App\Services\Money\MoneyFormatter as M;
    /** @var array<string, mixed> $state */
    $t = fn (string $key, array $replace = []) => __('settings.paper.'.$key, $replace, $paper);
    $name = $state['language'] === 'en' ? $tenant->name : ($tenant->name_km ?: $tenant->name);
    $vatCents = $vat ? (int) round($total * $tenant->tax_rate_bp / (10000 + $tenant->tax_rate_bp)) : 0;
    $modifier = $state['show_modifiers'] ? \App\Models\Modifier::query()->orderBy('id')->value('name') : null;
@endphp

<div class="pos">
    <div class="pos-receipt-wrap">
        <div class="pos-receipt" style="width:{{ (int) $state['paper_width'] === 80 ? 300 : 220 }}px" lang="{{ $paper }}">
            @if ($state['show_logo'])
                @if ($logo)
                    <img src="{{ $logo }}" alt="" class="pos-receipt-logo">
                @else
                    <span class="pos-receipt-mark" aria-hidden="true">{{ mb_substr($name, 0, 1) }}</span>
                @endif
            @endif
            <strong class="pos-receipt-name">{{ $name }}</strong>
            @if ($state['language'] === 'km_en' && $tenant->name_km && $tenant->name_km !== $tenant->name)
                <span>{{ mb_strtoupper($tenant->name) }}</span>
            @endif
            @if ($branch)
                <span class="muted">{{ collect([$branch->name, $branch->phone])->filter()->join(' · ') }}</span>
            @endif
            <hr>
            @foreach ($lines as $i => $line)
                <div class="row between"><span>{{ $line['qty'] }} × {{ $line['name'] }}</span><span class="num">{{ M::usd($line['cents']) }}</span></div>
                @if ($line['second'] && $line['second'] !== $line['name'])
                    <span class="muted pos-receipt-sub">{{ $line['second'] }}</span>
                @endif
                @if ($i === 0 && is_array($modifier))
                    <span class="muted pos-receipt-sub">{{ $modifier[$paper] ?? $modifier['en'] ?? reset($modifier) }}</span>
                @endif
            @endforeach
            <hr>
            @if ($vat)
                <div class="row between muted"><span>{{ $t('vat', ['rate' => rtrim(rtrim(number_format($tenant->tax_rate_bp / 100, 2), '0'), '.').'%']) }}</span><span class="num">{{ M::usd($vatCents) }}</span></div>
            @endif
            <div class="row between pos-receipt-total"><span>{{ $t('total') }}</span><span class="num">{{ M::usd($total) }}</span></div>
            @if ($state['show_riel'])
                <div class="row" style="justify-content:flex-end"><span class="num">{{ M::khr($riel) }}</span></div>
            @endif
            @if ($state['show_rate'])
                <span class="muted">{{ $t('rate', ['rate' => number_format($rate)]) }}</span>
            @endif
            <hr>
            <strong>{{ $t('thanks') }}</strong>
            @if (filled($footer))
                <span class="muted" style="white-space:pre-line">{{ $footer }}</span>
            @endif
        </div>
    </div>
</div>
