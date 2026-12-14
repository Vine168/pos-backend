<?php

declare(strict_types=1);

namespace App\Filament\Office\Auth;

use App\Enums\OtpChannel;
use App\Enums\OtpPurpose;
use App\Models\User;
use App\Services\Auth\LoginFailed;
use App\Services\Auth\OwnerLogin;
use App\Services\Otp\OneTimeCodes;
use Filament\Facades\Filament;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Owner / manager sign-in (ONB-Login): phone or email + password, or a one-time code
 * by Telegram. 5 wrong passwords pause that login for 5 minutes.
 */
class Login extends AuthPage
{
    protected string $view = 'pos.auth.login';

    /** phone | email */
    public string $tab = 'phone';

    /** password | code */
    public string $mode = 'password';

    public string $email = '';

    public string $password = '';

    public function getTitle(): string|Htmlable
    {
        return __('onboarding.login.title');
    }

    public function switchTab(string $tab): void
    {
        $this->tab = $tab === 'email' ? 'email' : 'phone';
        $this->error = null;
        $this->resetValidation();
    }

    public function switchMode(string $mode): void
    {
        $this->mode = $mode === 'code' && $this->telegramAvailable() ? 'code' : 'password';
        $this->tab = 'phone';
        $this->error = null;
        $this->sentTo = null;
        $this->resetValidation();
    }

    public function authenticate(): void
    {
        $this->error = null;
        $login = $this->tab === 'email' ? trim($this->email) : $this->phone;
        $this->validate([
            $this->tab === 'email' ? 'email' : 'phone' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ], attributes: ['phone' => __('onboarding.login.phone'), 'email' => __('onboarding.login.email'), 'password' => __('onboarding.login.password')]);

        try {
            $user = OwnerLogin::attempt($login, $this->password);
        } catch (LoginFailed $e) {
            $this->password = '';
            $this->error = $e->locked
                ? __('onboarding.login.locked', ['minutes' => max(1, (int) ceil($e->retryAfterSeconds / 60))])
                : __($this->tab === 'email' ? 'onboarding.login.wrong_email' : 'onboarding.login.wrong', ['left' => $e->attemptsLeft, 'minutes' => (int) config('pos.login_lock_minutes')]);

            return;
        }

        $this->signIn($user);
    }

    public function sendCode(): void
    {
        $this->error = null;
        $phone = $this->normalizedPhone();
        if ($phone === null) {
            return;
        }

        // Same answer whether or not the number has an account.
        if (OwnerLogin::find($phone) === null) {
            $this->sentTo = $phone;
            $this->resendAt = now()->getTimestamp() + (int) config('pos.otp.resend_seconds');

            return;
        }

        $this->deliverCode($phone, OtpPurpose::Login, OtpChannel::Telegram);
    }

    public function verifyCode(OneTimeCodes $codes): void
    {
        $this->error = null;
        $key = 'owner-code-login:'.hash('sha256', (string) $this->sentTo);

        if ($this->sentTo === null || RateLimiter::tooManyAttempts($key, (int) config('pos.login_max_attempts'))) {
            $this->error = __('onboarding.login.locked', ['minutes' => (int) config('pos.login_lock_minutes')]);

            return;
        }

        $user = OwnerLogin::find($this->sentTo);
        if ($user === null || ! $codes->verify($this->sentTo, OtpPurpose::Login, $this->code)) {
            RateLimiter::hit($key, (int) config('pos.login_lock_minutes') * 60);
            $this->error = __('onboarding.otp.wrong_code');

            return;
        }

        RateLimiter::clear($key);
        $this->signIn($user);
    }

    private function signIn(User $user): void
    {
        $panel = Filament::getCurrentOrDefaultPanel();
        if (! $user->canAccessPanel($panel)) {
            $this->error = __('onboarding.login.no_access');

            return;
        }

        Filament::auth()->login($user, remember: true);
        session()->regenerate();

        $this->redirect(session()->pull('url.intended', Filament::getUrl()));
    }
}
