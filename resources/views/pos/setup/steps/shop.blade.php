<div class="row g16">
    <div class="logo-drop">
        @if ($url = $this->logoUrl())
            <img src="{{ $url }}" alt="">
        @else
            <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedPhoto" />
        @endif
    </div>
    <div class="stack g6">
        <span class="label">{{ __('onboarding.shop.logo') }}</span>
        <label class="btn btn-secondary btn-sm" style="width:max-content">
            {{ __('onboarding.shop.upload') }}
            <input type="file" class="sr-only" accept="image/png,image/jpeg" wire:model="logo">
        </label>
        <span class="help">{{ __('onboarding.shop.logo_help') }}</span>
        @error('logo') <span class="error" role="alert">{{ $message }}</span> @enderror
    </div>
</div>
<div class="grid2">
    <label class="field">
        <span class="label">{{ __('onboarding.shop.name_en') }}</span>
        <input class="input" wire:model="shopName" @error('shopName') aria-invalid="true" @enderror>
        @error('shopName') <span class="error" role="alert">{{ $message }}</span> @enderror
    </label>
    <label class="field">
        <span class="label">{{ __('onboarding.shop.name_km') }}</span>
        <input class="input km" lang="km" wire:model="shopNameKm">
    </label>
    <label class="field">
        <span class="label">{{ __('onboarding.shop.branch') }}</span>
        <input class="input" wire:model="branchName" @error('branchName') aria-invalid="true" @enderror>
        <span class="help">{{ __('onboarding.shop.branch_help') }}</span>
        @error('branchName') <span class="error" role="alert">{{ $message }}</span> @enderror
    </label>
    <label class="field">
        <span class="label">{{ __('onboarding.shop.phone') }}</span>
        <input class="input num" type="tel" wire:model="shopPhone">
    </label>
    <label class="field">
        <span class="label">{{ __('onboarding.shop.address') }}</span>
        <input class="input" wire:model="address">
        <span class="help">{{ __('onboarding.shop.address_help') }}</span>
    </label>
    <label class="field">
        <span class="label">{{ __('onboarding.shop.province') }}</span>
        <select class="input" wire:model="province">
            @foreach (trans('provinces') as $key => $name)
                <option value="{{ $key }}">{{ $name }}</option>
            @endforeach
        </select>
    </label>
</div>
<fieldset class="field" style="border:0;margin:0;padding:0">
    <legend class="label" style="margin-bottom:6px">{{ __('onboarding.shop.vat') }}</legend>
    <div class="seg" role="radiogroup" style="max-width:320px">
        <button type="button" role="radio" aria-checked="{{ $vat ? 'true' : 'false' }}" wire:click="$set('vat', true)">{{ __('onboarding.shop.yes') }}</button>
        <button type="button" role="radio" aria-checked="{{ $vat ? 'false' : 'true' }}" wire:click="$set('vat', false)">{{ __('onboarding.shop.not_yet') }}</button>
    </div>
</fieldset>
