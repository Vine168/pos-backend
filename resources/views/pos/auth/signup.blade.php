<div class="pos auth" lang="{{ app()->getLocale() }}">
    @include('pos.auth.aside')
    <form class="auth-main" wire:submit="register">
        <div class="row end">@include('pos.partials.lang')</div>
        <h1>{{ __('onboarding.signup.title') }}</h1>
        <span class="soft">{{ __('onboarding.signup.lead') }}</span>

        @if (! $this->smsAvailable())
            <div class="banner banner-warning" role="status"><x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedExclamationTriangle" />{{ __('onboarding.signup.closed') }}</div>
        @else
            <label class="field">
                <span class="label">{{ __('onboarding.signup.name') }}</span>
                <input class="input" wire:model="name" autocomplete="name" @error('name') aria-invalid="true" @enderror>
                @error('name') <span class="error" role="alert">{{ $message }}</span> @enderror
            </label>

            @include('pos.auth.phone', ['label' => __('onboarding.signup.phone'), 'help' => $this->telegramAvailable() ? __('onboarding.otp.sms_help_telegram') : __('onboarding.otp.sms_help')])

            <label class="field" x-data="{ show: false }">
                <span class="label">{{ __('onboarding.signup.password') }}</span>
                <div class="affix" @error('password') data-invalid @enderror>
                    <input x-bind:type="show ? 'text' : 'password'" type="password" wire:model="password" autocomplete="new-password">
                    <button type="button" x-on:click="show = ! show" x-bind:aria-label="show ? @js(__('onboarding.login.hide_password')) : @js(__('onboarding.login.show_password'))"><x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedEye" /></button>
                </div>
                <span class="help">{{ __('onboarding.signup.password_help') }}</span>
                @error('password') <span class="error" role="alert">{{ $message }}</span> @enderror
            </label>

            @if ($this->sentTo)
                @include('pos.auth.otp', ['telegram' => $this->telegramAvailable()])
            @endif

            @include('pos.auth.error')

            <button type="submit" class="btn btn-primary btn-lg" wire:loading.attr="disabled">
                {{ $this->sentTo ? __('onboarding.signup.submit') : __('onboarding.otp.send') }}
            </button>
        @endif

        <span class="muted small" style="text-align:center">
            {{ __('onboarding.signup.have_account') }} <a href="{{ filament()->getLoginUrl() }}">{{ __('onboarding.signup.sign_in') }}</a>
            · {{ __('onboarding.signup.terms') }}
        </span>
    </form>
</div>
