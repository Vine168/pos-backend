@if (! $this->qrAllowed())
    <div class="banner banner-warning" role="note"><x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedExclamationTriangle" />{{ __('onboarding.qr.plan') }}</div>
@else
    <label class="choice" style="align-items:center">
        <input type="checkbox" class="check" wire:model.live="qrOn">
        <span class="stack">
            <span class="t1">{{ __('onboarding.qr.turn_on', ['branch' => $this->firstBranch()->name]) }}</span>
            <span class="t2">{{ __('onboarding.qr.turn_on_help') }}</span>
        </span>
    </label>

    @if ($qrOn)
        <div class="grid2">
            <fieldset class="stack g10" style="border:0;margin:0;padding:0">
                <legend class="label" style="margin-bottom:10px">{{ __('onboarding.qr.how_pay') }}</legend>
                <div class="choice" aria-disabled="true" style="opacity:.6;cursor:not-allowed">
                    <input type="radio" class="check" disabled>
                    <span class="stack g4"><span class="t1">{{ __('onboarding.qr.pay_now') }}</span><span class="t2">{{ __('onboarding.qr.pay_now_off') }}</span></span>
                </div>
                <label @class(['choice', 'on' => $payMode === 'counter'])>
                    <input type="radio" class="check" value="counter" wire:model.live="payMode">
                    <span class="stack g4"><span class="t1">{{ __('onboarding.qr.pay_counter') }}</span><span class="t2">{{ __('onboarding.qr.pay_counter_help') }}</span></span>
                </label>
            </fieldset>
            <fieldset class="stack g10" style="border:0;margin:0;padding:0">
                <legend class="label" style="margin-bottom:10px">{{ __('onboarding.qr.new_orders') }}</legend>
                @foreach (['manual', 'auto'] as $mode)
                    <label @class(['choice', 'on' => $acceptMode === $mode])>
                        <input type="radio" class="check" value="{{ $mode }}" wire:model.live="acceptMode">
                        <span class="stack g4"><span class="t1">{{ __('onboarding.qr.'.$mode) }}</span><span class="t2">{{ __('onboarding.qr.'.$mode.'_help') }}</span></span>
                    </label>
                @endforeach
            </fieldset>
        </div>
        <div class="grid2">
            <label class="field">
                <span class="label">{{ __('onboarding.qr.tables') }}</span>
                <input class="input num" type="number" min="0" max="50" wire:model.live.debounce.400ms="tableCount" aria-label="{{ __('onboarding.qr.table_count') }}">
                <span class="help">{{ __('onboarding.qr.tables_help', ['n' => $tableCount]) }}</span>
                @error('tableCount') <span class="error" role="alert">{{ $message }}</span> @enderror
            </label>
            <div class="field">
                <span class="label">{{ __('onboarding.qr.also') }}</span>
                <label class="row g12" style="height:48px">
                    <input type="checkbox" class="check" wire:model="counterQr">
                    <span>{{ __('onboarding.qr.counter') }}</span>
                </label>
            </div>
        </div>
    @endif
@endif
