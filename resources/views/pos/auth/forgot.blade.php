<div class="pos auth" lang="{{ app()->getLocale() }}">
    @include('pos.auth.aside')
    <form class="auth-main narrow" wire:submit="{{ $this->sentTo ? 'resetPassword' : 'sendCode' }}">
        <div class="row end">@include('pos.partials.lang')</div>
        <h1>{{ __('onboarding.forgot.title') }}</h1>
        <span class="soft">{{ __('onboarding.forgot.lead') }}</span>

        @include('pos.auth.phone', ['label' => __('onboarding.login.phone')])

        @if ($this->sentTo)
            @include('pos.auth.otp', ['telegram' => $this->telegramAvailable()])
            <label class="field">
                <span class="label">{{ __('onboarding.forgot.new_password') }}</span>
                <input class="input" type="password" wire:model="password" autocomplete="new-password" @error('password') aria-invalid="true" @enderror>
                <span class="help">{{ __('onboarding.signup.password_help') }}</span>
                @error('password') <span class="error" role="alert">{{ $message }}</span> @enderror
            </label>
        @endif

        @include('pos.auth.error')

        <button type="submit" class="btn btn-primary btn-lg" wire:loading.attr="disabled">{{ $this->sentTo ? __('onboarding.forgot.submit') : __('onboarding.otp.send') }}</button>
        <a class="btn btn-ghost" href="{{ filament()->getLoginUrl() }}">{{ __('onboarding.forgot.back') }}</a>
    </form>
</div>
