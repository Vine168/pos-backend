{{-- Admin-Client "Copy reset link": the owner sets a new back-office password. --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('onboarding.forgot.title') }}</title>
    @include('pos.partials.assets')
</head>
<body class="pos" style="margin:0;min-height:100vh;display:grid;place-items:center;background:var(--color-bg-app)">
    <main class="card card-pad stack" style="max-width:440px;width:calc(100% - 48px);margin:24px;gap:16px">
        @include('pos.partials.brand')
        @if ($owner === null)
            <h1 style="margin:0;font-size:22px">{{ __('admin.reset_link.invalid_title') }}</h1>
            <p class="muted" style="margin:0">{{ __('admin.reset_link.invalid_text') }}</p>
            <a class="btn btn-secondary btn-lg" href="{{ url('/office/login') }}">{{ __('onboarding.forgot.back') }}</a>
        @else
            <h1 style="margin:0;font-size:22px">{{ __('onboarding.forgot.title') }}</h1>
            <p class="muted" style="margin:0">{{ __('admin.reset_link.lead', ['name' => $owner->name]) }}</p>
            <form method="post" action="{{ request()->fullUrl() }}" class="stack" style="gap:12px">
                @csrf
                <label class="field">
                    <span class="label">{{ __('onboarding.forgot.new_password') }}</span>
                    <input class="input" type="password" name="password" autocomplete="new-password" required minlength="8" @error('password') aria-invalid="true" @enderror>
                    <span class="help">{{ __('onboarding.signup.password_help') }}</span>
                    @error('password') <span class="error" role="alert">{{ $message }}</span> @enderror
                </label>
                <label class="field">
                    <span class="label">{{ __('admin.reset_link.confirm') }}</span>
                    <input class="input" type="password" name="password_confirmation" autocomplete="new-password" required minlength="8">
                </label>
                <button type="submit" class="btn btn-primary btn-lg">{{ __('onboarding.forgot.submit') }}</button>
            </form>
        @endif
    </main>
</body>
</html>
