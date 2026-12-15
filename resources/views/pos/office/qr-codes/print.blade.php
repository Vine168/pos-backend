<x-filament-panels::page>
    <div class="pos">
        <div class="pos-tent-layout">
            <div class="card card-pad stack pos-tent-options">
                <div class="pos-tent-group">
                    <span class="label">{{ __('settings.qr_codes.format') }}</span>
                    <span class="muted">{{ __('settings.qr_codes.format_tent') }}</span>
                </div>
                <fieldset class="pos-tent-group">
                    <legend class="label">{{ __('settings.qr.languages') }}</legend>
                    @foreach (['en' => 'English', 'km' => 'ខ្មែរ', 'zh' => '中文'] as $code => $label)
                        <label class="row"><input type="checkbox" wire:model.live="languages" value="{{ $code }}"> {{ $label }}</label>
                    @endforeach
                </fieldset>
                <label class="row"><input type="checkbox" wire:model.live="showLogo"> {{ __('settings.qr_codes.shop_logo') }}</label>
                <label class="row"><input type="checkbox" wire:model.live="khqrLine"> {{ __('settings.qr_codes.khqr_line') }}</label>
                <p class="muted">{{ __('settings.qr_codes.tied_note') }}</p>
            </div>

            <div class="pos-tent-sheets">
                @forelse ($tents as $tent)
                    <div class="pos-tent" wire:key="tent-{{ $tent['ref'] }}" @if ($accent) style="--tent-accent: {{ $accent }}" @endif>
                        @foreach (['pos-tent-half pos-tent-flip', 'pos-tent-half'] as $i => $class)
                            @if ($i === 1)
                                <div class="pos-tent-fold"><span>{{ __('settings.qr_codes.fold_here') }}</span></div>
                            @endif
                            <div class="{{ $class }}">
                                <div class="pos-tent-text">
                                    <div class="row">
                                        @if ($logo)
                                            <img src="{{ $logo }}" alt="" class="pos-tent-logo">
                                        @elseif ($showLogo)
                                            <span class="pos-tent-mark" aria-hidden="true">{{ mb_substr($tenant->name_km ?: $tenant->name, 0, 1) }}</span>
                                        @endif
                                        <span class="pos-tent-names">
                                            <strong class="pos-tent-shop">{{ $tenant->name }}</strong>
                                            @if ($tenant->name_km && $tenant->name_km !== $tenant->name)
                                                <span lang="km">{{ $tenant->name_km }}</span>
                                            @endif
                                        </span>
                                    </div>
                                    @if (in_array('en', $languages, true))
                                        <span class="pos-tent-head" lang="en">Scan to order</span>
                                    @endif
                                    @if (in_array('km', $languages, true))
                                        <span class="pos-tent-sub" lang="km">ស្កែនដើម្បីកម្មង់</span>
                                    @endif
                                    @if (in_array('zh', $languages, true))
                                        <span class="pos-tent-sub" lang="zh">扫码点餐</span>
                                    @endif
                                    <span class="muted">{{ __($khqrLine ? 'settings.qr_codes.line_khqr' : 'settings.qr_codes.line_counter', [], 'en') }}</span>
                                </div>
                                <div class="pos-tent-code">
                                    <div class="pos-tent-qr">{!! $tent['svg'] !!}</div>
                                    <span class="pos-tent-name num">{{ $tent['name'] }}</span>
                                    <span class="muted">{{ __($tent['counter'] ? 'settings.qr_codes.code_counter' : 'settings.qr_codes.code_table', ['ref' => $tent['ref']], 'en') }}</span>
                                </div>
                            </div>
                        @endforeach
                        @unless ($tent['active'])
                            <span class="badge badge-sm b-neutral pos-tent-off">{{ __('settings.qr_codes.disabled') }}</span>
                        @endunless
                    </div>
                @empty
                    <div class="card card-pad muted">{{ __('settings.qr_codes.nothing_to_print') }}</div>
                @endforelse
            </div>
        </div>
    </div>
</x-filament-panels::page>
