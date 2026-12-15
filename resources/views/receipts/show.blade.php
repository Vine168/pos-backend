{{-- E-receipt of a paid order (QR-Journey-3 "Get e-receipt"). --}}
@php
    use App\Services\Money\MoneyFormatter as M;
    use Filament\Support\Icons\Heroicon as H;

    $name = $locale === 'km' && filled($tenant->name_km) ? $tenant->name_km : $tenant->name;
    $at = ($order->paid_at ?? $order->opened_at)->copy()->setTimezone($tz);
    $pct = fn (int $bp): string => rtrim(rtrim(number_format($bp / 100, 2), '0'), '.').'%';
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
    @include('qr-menu.head')
    <title>{{ __('qr.receipt.title', ['shop' => $name]) }}</title>
</head>
<body>
<main class="qr" style="max-width:480px;margin:0 auto;min-height:100vh;background:var(--color-bg-surface)">
    <div class="qr-page">
        <div class="qr-hero" style="padding-bottom:8px">
            <div class="qr-logo lg" style="margin:0 auto 12px">@if ($logo)<img src="{{ $logo }}" alt="">@else{{ mb_substr($name, 0, 1) }}@endif</div>
            <h2>{{ $name }}</h2>
            <p>{{ collect([$branch->name, $branch->address, $branch->phone])->filter()->join(' · ') }}</p>
            @if ($tenant->vat_registered && filled($tenant->vat_tin))
                <p class="caption">{{ collect([$tenant->legal_name, __('qr.receipt.vat_tin', ['tin' => $tenant->vat_tin])])->filter()->join(' · ') }}</p>
            @endif
        </div>

        @if (! $paid)
            <div class="qr-banner warn" role="status"><x-filament::icon :icon="H::Clock" /><div>{{ __('qr.receipt.not_paid') }}</div></div>
        @else
            <div class="qr-card">
                <div class="qr-sum small"><span>{{ __('qr.receipt.order') }}</span><span class="num">{{ $order->displayNumber() }}</span></div>
                <div class="qr-sum small"><span>{{ __('qr.receipt.date') }}</span><span class="num">{{ $at->format('d/m/Y H:i') }}</span></div>
                @if ($order->diningTable)
                    <div class="qr-sum small"><span>{{ __('qr.receipt.table') }}</span><span>{{ $order->diningTable->name }}</span></div>
                @endif
            </div>

            <div class="qr-card">
                @foreach ($order->items as $item)
                    <div class="qr-sum small" style="padding-bottom:0">
                        <span>{{ $item->qty }} × {{ $item->translate('name', $locale) }}@if (filled($item->translate('variant_name', $locale))) · {{ $item->translate('variant_name', $locale) }}@endif</span>
                        <span class="num">{{ M::usd($item->total_usd_cents) }}</span>
                    </div>
                    @if ($item->modifiers->isNotEmpty())
                        <div class="caption muted" style="padding:0 0 4px 16px">{{ $item->modifiers->map(fn ($m) => $m->translate('name', $locale))->join(', ') }}</div>
                    @endif
                @endforeach
                <div style="border-top:1px solid var(--color-line-default);margin-top:8px;padding-top:4px">
                    <div class="qr-sum small"><span>{{ __('qr.receipt.subtotal') }}</span><span class="num">{{ M::usd($order->subtotal_usd_cents) }}</span></div>
                    @if ($order->discount_usd_cents > 0)
                        <div class="qr-sum small"><span>{{ __('qr.receipt.discount') }}</span><span class="num">−{{ M::usd($order->discount_usd_cents) }}</span></div>
                    @endif
                    @if ($order->service_usd_cents > 0)
                        <div class="qr-sum small"><span>{{ __('qr.service_pct', ['pct' => rtrim(rtrim(number_format($order->service_charge_bp / 100, 2), '0'), '.')]) }}</span><span class="num">{{ M::usd($order->service_usd_cents) }}</span></div>
                    @endif
                    @if ($order->tax_usd_cents > 0)
                        <div class="qr-sum small"><span>{{ $order->tax_inclusive ? __('qr.receipt.vat_included', ['rate' => $pct($order->tax_rate_bp)]) : __('qr.receipt.vat', ['rate' => $pct($order->tax_rate_bp)]) }}</span><span class="num">{{ M::usd($order->tax_usd_cents) }}</span></div>
                    @endif
                    <div class="qr-sum total"><span>{{ __('qr.receipt.total') }}</span><span class="num">{{ M::usd($order->total_usd_cents) }} <span class="khr">{{ M::khr($order->total_khr) }}</span></span></div>
                </div>
            </div>

            <div class="qr-card">
                @foreach ($payments as $payment)
                    <div class="qr-sum small">
                        <span>{{ __('qr.receipt.paid_by', ['method' => $payment->method->label()]) }}</span>
                        <span class="num">{{ M::usd($payment->amount_usd_cents) }}</span>
                    </div>
                    @if ($payment->change_usd_cents > 0 || $payment->change_khr > 0)
                        <div class="qr-sum small muted"><span>{{ __('qr.receipt.change') }}</span><span class="num">{{ collect([$payment->change_usd_cents > 0 ? M::usd($payment->change_usd_cents) : null, $payment->change_khr > 0 ? M::khr($payment->change_khr) : null])->filter()->join(' · ') }}</span></div>
                    @endif
                @endforeach
                @foreach ($order->refunds as $refund)
                    <div class="qr-sum small"><span>{{ __('qr.receipt.refunded', ['method' => $refund->method->label()]) }}</span><span class="num">−{{ M::usd($refund->amount_usd_cents) }}</span></div>
                @endforeach
                <div class="caption muted">{{ __('qr.receipt.rate', ['rate' => number_format($order->exchange_rate_snapshot)]) }}</div>
            </div>

            <div class="qr-hero" style="padding-top:20px">
                <strong>{{ __('qr.receipt.thanks') }}</strong>
                @if (filled($branch->receipt_footer))
                    <p style="white-space:pre-line">{{ $branch->receipt_footer }}</p>
                @endif
                <p class="caption">{{ __('qr.receipt.not_tax_invoice') }}</p>
            </div>
            <button type="button" class="qr-btn ghost" onclick="window.print()"><x-filament::icon :icon="H::Printer" />{{ __('qr.receipt.save') }}</button>
        @endif
    </div>
</main>
</body>
</html>
