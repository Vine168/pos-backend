{{-- QR-Edge-2 "invalid or replaced QR" --}}
@php use Filament\Support\Icons\Heroicon as H; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    @include('qr-menu.head')
    <title>{{ __('qr.invalid.title') }}</title>
</head>
<body>
    <main class="qr">
        <div class="qr-closed">
            <div class="qr-icon warn"><x-filament::icon :icon="H::OutlinedQrCode" /></div>
            <h1>{{ $shopOff ? __('qr.invalid.shop_title') : __('qr.invalid.title') }}</h1>
            <p class="muted">{{ $shopOff ? __('qr.invalid.shop_body') : __('qr.invalid.body') }}</p>
            <p class="caption muted" style="margin-top:24px">{{ __('qr.invalid.code', ['code' => \Illuminate\Support\Str::limit($code, 24)]) }} · សូមសួរបុគ្គលិក</p>
        </div>
    </main>
</body>
</html>
