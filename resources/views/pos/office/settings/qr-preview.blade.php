<div class="pos">
    <div class="stack" style="gap: 12px">
        @if ($qr)
            <iframe src="{{ $qr->url() }}?preview=1" title="{{ __('settings.qr.preview') }}" class="pos-qr-preview" loading="lazy"></iframe>
            <a class="link" href="{{ $qr->url() }}" target="_blank" rel="noopener">{{ __('settings.qr.open_menu') }}</a>
        @else
            <p class="muted">{{ __('settings.qr.preview_none') }}</p>
        @endif
    </div>
</div>
