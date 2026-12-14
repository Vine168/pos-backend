<fieldset class="stack g10" style="border:0;margin:0;padding:0">
    <legend class="label" style="margin-bottom:10px">{{ __('onboarding.currency.prices_in') }}</legend>
    <div class="row g12 start">
        @foreach (['usd', 'khr'] as $cur)
            <label @class(['choice', 'on' => $currency === $cur]) style="flex:1">
                <input type="radio" class="check" name="currency" value="{{ $cur }}" wire:model.live="currency" style="margin-top:2px">
                <span class="stack g4">
                    <span class="t1">{{ __('onboarding.currency.'.$cur) }}</span>
                    <span class="t2 num">{{ __('onboarding.currency.'.$cur.'_help') }}</span>
                </span>
            </label>
        @endforeach
    </div>
</fieldset>
<div class="grid2">
    <label class="field">
        <span class="label">{{ __('onboarding.currency.rate') }}</span>
        <div class="affix affix-lg" @error('rate') data-invalid @enderror>
            <span>{{ __('onboarding.currency.rate_prefix') }}</span>
            <input class="num" inputmode="numeric" wire:model.live.debounce.400ms="rate" @error('rate') aria-invalid="true" @enderror>
        </div>
        <span class="help">{{ __('onboarding.currency.rate_help') }}</span>
        @error('rate') <span class="error" role="alert">{{ $message }}</span> @enderror
    </label>
    <div class="field">
        <span class="label" id="round-label">{{ __('onboarding.currency.round') }}</span>
        <div class="seg seg-lg" role="radiogroup" aria-labelledby="round-label">
            @foreach ([100, 500, 1000] as $unit)
                <button type="button" role="radio" class="num" aria-checked="{{ $rounding === $unit ? 'true' : 'false' }}" wire:click="$set('rounding', {{ $unit }})">៛{{ number_format($unit) }}</button>
            @endforeach
        </div>
        <span class="help">{{ __('onboarding.currency.round_help') }}</span>
    </div>
</div>
<label class="choice" style="align-items:center;border-color:var(--color-line-default)">
    <input type="checkbox" class="check" wire:model.live="changeKhrFirst">
    <span class="stack">
        <span class="t1">{{ __('onboarding.currency.change_first') }}</span>
        <span class="t2">{{ __('onboarding.currency.change_first_help') }}</span>
    </span>
</label>
