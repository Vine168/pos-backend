<div class="pos">
    <div class="row" style="gap: 12px">
        @if ($logo)
            <img src="{{ $logo }}" alt="" class="pos-qr-logo">
            <span>{{ __('settings.qr.logo') }}</span>
        @else
            <span class="muted">{{ __('settings.qr.no_logo') }}</span>
        @endif
        <a class="link" href="{{ $url }}">{{ __('settings.qr.change_logo') }}</a>
    </div>
</div>
