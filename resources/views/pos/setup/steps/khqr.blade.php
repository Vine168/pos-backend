@php($methods = ['bakong' => \Filament\Support\Icons\Heroicon::OutlinedBuildingLibrary, 'bank' => \Filament\Support\Icons\Heroicon::OutlinedQrCode, 'gateway' => \Filament\Support\Icons\Heroicon::OutlinedCreditCard])
<div class="field">
    <span class="label" id="khqr-how">{{ __('onboarding.khqr.how') }}</span>
    <div class="grid3" role="radiogroup" aria-labelledby="khqr-how" style="gap:10px">
        @foreach ($methods as $key => $icon)
            <button type="button" role="radio" aria-checked="{{ $khqrMethod === $key ? 'true' : 'false' }}" class="chip" style="height:56px;justify-content:flex-start;gap:10px" wire:click="$set('khqrMethod', '{{ $key }}')">
                <x-filament::icon :icon="$icon" />{{ \App\Enums\KhqrMethod::from($key)->label() }}
            </button>
        @endforeach
    </div>
</div>
<div class="grid2" style="gap:16px">
    <label class="field">
        <span class="label">{{ $khqrMethod === 'bakong' ? __('onboarding.khqr.account_id') : __('onboarding.khqr.account_id_bank') }}</span>
        <input class="input" wire:model="accountId" autocomplete="off" @error('accountId') aria-invalid="true" @enderror>
        <span class="help">{{ __('onboarding.khqr.account_help') }}</span>
        @error('accountId') <span class="error" role="alert">{{ $message }}</span> @enderror
    </label>
    <label class="field">
        <span class="label">{{ __('onboarding.khqr.merchant_name') }}</span>
        <input class="input" wire:model="merchantName" style="text-transform:uppercase" @error('merchantName') aria-invalid="true" @enderror>
        <span class="help">{{ __('onboarding.khqr.merchant_help') }}</span>
        @error('merchantName') <span class="error" role="alert">{{ $message }}</span> @enderror
    </label>
    <div class="field">
        <span class="label">{{ __('onboarding.khqr.accept_in') }}</span>
        <div class="row g8">
            @foreach (['usd' => 'USD', 'khr' => 'KHR'] as $cur => $label)
                @php($on = in_array($cur, $khqrCurrencies, true))
                <label class="chip" aria-pressed="{{ $on ? 'true' : 'false' }}" style="flex:1">
                    <input type="checkbox" class="sr-only" value="{{ $cur }}" wire:model.live="khqrCurrencies">
                    @if ($on) <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::Check" /> @endif{{ $label }}
                </label>
            @endforeach
        </div>
        @error('khqrCurrencies') <span class="error" role="alert">{{ $message }}</span> @enderror
    </div>
    <label class="field">
        <span class="label">{{ __('onboarding.khqr.expires') }}</span>
        <select class="input" wire:model="expiry">
            @foreach (\App\Actions\Onboarding\SaveKhqrSettings::EXPIRY_MINUTES as $m)
                <option value="{{ $m }}">{{ __('onboarding.khqr.minutes', ['n' => $m]) }}</option>
            @endforeach
        </select>
    </label>
</div>
<div class="banner banner-info" role="note">
    <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedInformationCircle" />
    <span>{{ config('payments.khqr_gateway') === 'payway' ? __('settings.khqr.connect_hint') : __('onboarding.khqr.not_live') }}</span>
</div>
