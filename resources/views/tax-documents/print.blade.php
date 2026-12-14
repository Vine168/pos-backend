@php
    use App\Services\Money\MoneyFormatter as M;

    // Bilingual labels: Khmer first, then English.
    $t = fn (string $key, array $r = []): string => __('tax.'.$key, $r, 'km').' / '.__('tax.'.$key, $r, 'en');
    $name = fn (?array $n): string => $n === null ? '' : trim(($n['km'] ?? '').(isset($n['km'], $n['en']) && $n['km'] !== '' && $n['en'] !== '' ? ' / ' : '').($n['en'] ?? ''));
    $rate = rtrim(rtrim(number_format($doc->tax_rate_bp / 100, 2), '0'), '.').'%';
    $seller = $doc->seller;
    $buyer = $doc->buyer;
@endphp
<!DOCTYPE html>
<html lang="km">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $doc->number }}</title>
    <style>
        body { font-family: system-ui, "Noto Sans Khmer", "Khmer OS", sans-serif; color: #111; margin: 24px; font-size: 13px; }
        .doc { max-width: 780px; margin: 0 auto; }
        h1 { font-size: 20px; text-align: center; margin: 0 0 16px; }
        .cols { display: flex; gap: 24px; justify-content: space-between; margin-bottom: 16px; }
        .box { flex: 1; border: 1px solid #ccc; border-radius: 6px; padding: 10px; }
        .box h2 { font-size: 12px; margin: 0 0 6px; color: #555; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border: 1px solid #ccc; padding: 6px 8px; vertical-align: top; }
        th { background: #f5f5f5; font-size: 12px; }
        td.n, th.n { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .totals { width: 55%; margin-left: auto; }
        .totals td { border: 0; border-bottom: 1px solid #eee; }
        .totals tr.grand td { font-weight: 700; border-bottom: 2px solid #111; }
        .muted { color: #555; font-size: 12px; }
        .bar { text-align: right; margin-bottom: 12px; }
        @media print { .bar { display: none; } body { margin: 0; } }
    </style>
</head>
<body>
<div class="doc">
    <div class="bar"><button type="button" onclick="window.print()">{{ $t('print') }}</button></div>

    <h1>{{ $t($doc->type->value) }}</h1>

    <div class="cols">
        <div class="box">
            <h2>{{ $t('seller') }}</h2>
            <strong>{{ $name($seller['legal_name'] ?? null) }}</strong><br>
            @if (! empty($seller['vat_tin'])) {{ $t('vat_tin') }}: {{ $seller['vat_tin'] }}<br> @endif
            @if (! empty($seller['address'])) {{ $seller['address'] }}<br> @endif
            <span class="muted">{{ $seller['branch']['name'] ?? '' }}@if (! empty($seller['branch']['address'])) — {{ $seller['branch']['address'] }}@endif</span>
        </div>
        <div class="box">
            <div>{{ $t('number') }}: <strong>{{ $doc->number }}</strong></div>
            <div>{{ $t('date') }}: {{ $doc->issued_at->timezone('Asia/Phnom_Penh')->format('d/m/Y H:i') }}</div>
            <div>{{ $t('order') }}: {{ $doc->order->displayNumber() }}</div>
            @if ($doc->original)
                <div>{{ $t('for_document') }}: {{ $doc->original->number }}</div>
            @endif
            @if ($doc->einvoice_reference)
                <div class="muted">{{ $t('einvoice') }}: {{ $doc->einvoice_reference }}</div>
            @endif
        </div>
    </div>

    @if ($buyer)
        <div class="box" style="margin-bottom: 16px;">
            <h2>{{ $t('buyer') }}</h2>
            <strong>{{ $buyer['name'] }}</strong><br>
            @if (! empty($buyer['vat_tin'])) {{ $t('vat_tin') }}: {{ $buyer['vat_tin'] }}<br> @endif
            @if (! empty($buyer['address'])) {{ $t('address') }}: {{ $buyer['address'] }}<br> @endif
            @if (! empty($buyer['phone'])) {{ $t('phone') }}: {{ $buyer['phone'] }} @endif
        </div>
    @endif

    <table>
        <thead>
            <tr>
                <th>{{ $t('item') }}</th>
                <th class="n">{{ $t('qty') }}</th>
                <th class="n">{{ $t('unit_price') }}</th>
                <th class="n">{{ $t('amount') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($doc->lines as $line)
                <tr>
                    <td>
                        {{ $name($line['name']) }}@if (! empty($line['variant_name'])) ({{ $name($line['variant_name']) }})@endif
                        @if (! empty($line['options']))<div class="muted">{{ implode(', ', array_map($name, $line['options'])) }}</div>@endif
                        @if (! empty($line['reason']))<div class="muted">{{ $line['reason'] }}</div>@endif
                    </td>
                    <td class="n">{{ $line['qty'] }}</td>
                    <td class="n">{{ M::usd($line['unit_price_usd_cents']) }}</td>
                    <td class="n">{{ M::usd($line['total_usd_cents']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr><td>{{ $t('subtotal') }}</td><td class="n">{{ M::usd($doc->subtotal_usd_cents) }}</td></tr>
        @if ($doc->discount_usd_cents > 0)
            <tr><td>{{ $t('discount') }}</td><td class="n">−{{ M::usd($doc->discount_usd_cents) }}</td></tr>
        @endif
        @if ($doc->service_usd_cents > 0)
            <tr><td>{{ $t('service') }}</td><td class="n">{{ M::usd($doc->service_usd_cents) }}</td></tr>
        @endif
        @if ($doc->tax_rate_bp > 0)
            <tr><td>{{ $doc->tax_inclusive ? $t('vat_included', ['rate' => $rate]) : $t('vat', ['rate' => $rate]) }}</td><td class="n">{{ M::usd($doc->tax_usd_cents) }}</td></tr>
        @endif
        <tr class="grand"><td>{{ $t('total') }}</td><td class="n">{{ M::usd($doc->total_usd_cents) }}</td></tr>
        <tr class="grand"><td>{{ $t('total_khr') }}</td><td class="n">{{ M::khr($doc->total_khr) }}</td></tr>
    </table>
    <p class="muted" style="text-align: right;">{{ __('tax.rate', ['rate' => number_format($doc->exchange_rate)], 'km') }}</p>
</div>
</body>
</html>
