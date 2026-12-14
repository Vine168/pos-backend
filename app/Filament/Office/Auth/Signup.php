<?php

declare(strict_types=1);

namespace App\Filament\Office\Auth;

use App\Actions\Onboarding\SignUpOwner;
use App\Enums\OtpChannel;
use App\Enums\OtpPurpose;
use App\Models\User;
use App\Services\Otp\OtpException;
use Filament\Facades\Filament;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Owner sign-up (ONB-Signup): name + Cambodian phone, a 6-digit code by SMS (or Telegram),
 * and a password. Creates the shop and opens the setup wizard.
 */
class Signup extends AuthPage
{
    protected string $view = 'pos.auth.signup';

    public string $name = '';

    public string $password = '';

    public function getTitle(): string|Htmlable
    {
        return __('onboarding.signup.title');
    }

    public function sendCode(string $channel = 'sms'): void
    {
        $this->error = null;
        $this->validate([
            'name' => ['required', 'string', 'max:80'],
            'password' => ['required', 'string', 'min:8', 'max:255'],
        ], attributes: ['name' => __('onboarding.signup.name'), 'password' => __('onboarding.signup.password')]);

        $phone = $this->normalizedPhone();
        if ($phone === null) {
            return;
        }
        if (User::query()->where('phone', $phone)->exists()) {
            $this->error = __('onboarding.otp.phone_taken');

            return;
        }

        $this->deliverCode($phone, OtpPurpose::Signup, OtpChannel::tryFrom($channel) ?? OtpChannel::Sms);
    }

    public function register(SignUpOwner $signUp): void
    {
        $this->error = null;

        if ($this->sentTo === null) {
            $this->sendCode();

            return;
        }

        $this->validate([
            'name' => ['required', 'string', 'max:80'],
            'password' => ['required', 'string', 'min:8', 'max:255'],
            'code' => ['required', 'digits:6'],
        ], ['code.digits' => __('onboarding.validation.code')], ['name' => __('onboarding.signup.name'), 'password' => __('onboarding.signup.password')]);

        try {
            $owner = $signUp->handle(trim($this->name), $this->sentTo, $this->code, $this->password, app()->getLocale());
        } catch (OtpException $e) {
            $this->error = __('onboarding.otp.'.$e->reason);

            return;
        }

        Filament::auth()->login($owner, remember: true);
        session()->regenerate();

        $this->redirect(Filament::getUrl());
    }
}
