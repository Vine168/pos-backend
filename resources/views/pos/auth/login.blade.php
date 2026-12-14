<div class="pos auth" lang="{{ app()->getLocale() }}">
    <aside class="auth-aside">
        @include('pos.partials.brand')
        <div class="grow"></div>
        <h2>{{ __('onboarding.login.welcome') }}</h2>
        <span style="font-size:15px;color:var(--color-line-strong)">{{ __('onboarding.login.who') }}</span>
        @if ($price = $this->priceLine())
            <span class="price">{{ $price }}</span>
        @endif
    </aside>

    <form class="auth-main narrow" wire:submit="{{ $mode === 'code' ? ($this->sentTo ? 'verifyCode' : 'sendCode') : 'authenticate' }}">
        <div class="row end">@include('pos.partials.lang')</div>
        <h1>{{ __('onboarding.login.title') }}</h1>

        @if ($mode === 'password')
            <div class="seg" role="tablist">
                <button type="button" role="tab" aria-selected="{{ $tab === 'phone' ? 'true' : 'false' }}" wire:click="switchTab('phone')">{{ __('onboarding.login.phone_tab') }}</button>
                <button type="button" role="tab" aria-selected="{{ $tab === 'email' ? 'true' : 'false' }}" wire:click="switchTab('email')">{{ __('onboarding.login.email_tab') }}</button>
            </div>

            @if ($tab === 'phone')
                @include('pos.auth.phone', ['label' => __('onboarding.login.phone')])
            @else
                <label class="field">
                    <span class="label">{{ __('onboarding.login.email') }}</span>
                    <input class="input" type="email" wire:model="email" autocomplete="email" @error('email') aria-invalid="true" @enderror>
                    @error('email') <span class="error" role="alert">{{ $message }}</span> @enderror
                </label>
            @endif

            <div class="field" x-data="{ show: false }">
                <span class="row between">
                    <label class="label" for="login-password">{{ __('onboarding.login.password') }}</label>
                    @if ($this->smsAvailable())
                        <a href="{{ filament()->getRequestPasswordResetUrl() }}" class="small">{{ __('onboarding.login.forgot') }}</a>
                    @endif
                </span>
                <div class="affix" @if ($this->error) data-invalid @endif>
                    <input id="login-password" x-bind:type="show ? 'text' : 'password'" type="password" wire:model="password" autocomplete="current-password" @if ($this->error) aria-invalid="true" @endif>
                    <button type="button" x-on:click="show = ! show" x-bind:aria-label="show ? @js(__('onboarding.login.hide_password')) : @js(__('onboarding.login.show_password'))"><x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedEye" /></button>
                </div>
                @include('pos.auth.error')
            </div>

            <button type="submit" class="btn btn-primary btn-lg" wire:loading.attr="disabled">{{ __('onboarding.login.submit') }}</button>
            @if ($this->telegramAvailable())
                <button type="button" class="btn btn-secondary" wire:click="switchMode('code')">
                    <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedPaperAirplane" />{{ __('onboarding.login.with_code') }}
                </button>
            @endif
        @else
            @include('pos.auth.phone', ['label' => __('onboarding.login.phone')])
            @if ($this->sentTo)
                @include('pos.auth.otp', ['resendAction' => 'sendCode'])
            @endif
            @include('pos.auth.error')
            <button type="submit" class="btn btn-primary btn-lg" wire:loading.attr="disabled">{{ $this->sentTo ? __('onboarding.login.submit') : __('onboarding.otp.send') }}</button>
            <button type="button" class="btn btn-secondary" wire:click="switchMode('password')">{{ __('onboarding.login.with_password') }}</button>
        @endif

        @if (filament()->hasRegistration())
            <span class="muted small" style="text-align:center">{{ __('onboarding.login.new_here') }} <a href="{{ filament()->getRegistrationUrl() }}">{{ __('onboarding.login.create') }}</a></span>
        @endif
    </form>
</div>
