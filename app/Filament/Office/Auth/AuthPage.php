<?php

declare(strict_types=1);

namespace App\Filament\Office\Auth;

use App\Enums\OtpChannel;
use App\Enums\OtpPurpose;
use App\Models\Plan;
use App\Services\Money\MoneyFormatter;
use App\Services\Otp\OneTimeCodes;
use App\Services\Otp\OtpException;
use App\Services\Otp\PhoneNumber;
use Filament\Facades\Filament;
use Filament\Pages\SimplePage;
use Illuminate\Support\Facades\Date;
use Livewire\Attributes\Locked;

/**
 * Shared parts of the owner sign-up, sign-in and password-reset pages (ONB-Signup /
 * ONB-Login boards): the full-screen layout, the language switch, and one-time codes.
 */
abstract class AuthPage extends SimplePage
{
    protected static string $layout = 'filament-panels::components.layout.base';

    public string $phone = '';

    public string $code = '';

    public ?string $error = null;

    /** Phone (E.164) the last code went to; null until a code was sent. */
    #[Locked]
    public ?string $sentTo = null;

    /** Unix time when another code may be asked for. */
    #[Locked]
    public int $resendAt = 0;

    public function mount(): void
    {
        if (Filament::auth()->check()) {
            $this->redirect(Filament::getUrl());
        }
    }

    public function setLocale(string $locale): void
    {
        if (in_array($locale, ['km', 'en'], true)) {
            session(['pos.locale' => $locale]);
        }

        $this->redirect(request()->header('Referer') ?? Filament::getLoginUrl());
    }

    public function telegramAvailable(): bool
    {
        return app(OneTimeCodes::class)->available(OtpChannel::Telegram);
    }

    public function smsAvailable(): bool
    {
        return app(OneTimeCodes::class)->available(OtpChannel::Sms);
    }

    /** "$19 / month after a 14-day free trial" when a sign-up plan is set. */
    public function priceLine(): ?string
    {
        $plan = Plan::query()->where('code', (string) config('pos.signup_plan'))->where('active', true)->first();
        if ($plan === null) {
            return null;
        }

        if ($plan->trial_days > 0 && $plan->price_usd_cents > 0) {
            return __('onboarding.pitch.price', ['price' => MoneyFormatter::usd($plan->price_usd_cents), 'days' => $plan->trial_days]);
        }

        return $plan->trial_days > 0 ? __('onboarding.pitch.trial', ['days' => $plan->trial_days]) : null;
    }

    public function displayPhone(): string
    {
        return $this->sentTo !== null ? PhoneNumber::display($this->sentTo) : '';
    }

    public function resendIn(): int
    {
        return max(0, $this->resendAt - Date::now()->getTimestamp());
    }

    protected function normalizedPhone(): ?string
    {
        $phone = PhoneNumber::normalize($this->phone);
        if ($phone === null) {
            $this->addError('phone', __('onboarding.validation.phone'));
        }

        return $phone;
    }

    /** Sends a code; false (with the reason shown) when it was not sent. */
    protected function deliverCode(string $phone, OtpPurpose $purpose, OtpChannel $channel): bool
    {
        $codes = app(OneTimeCodes::class);

        try {
            $codes->send($phone, $purpose, $channel, request()->ip());
        } catch (OtpException $e) {
            $this->error = __('onboarding.otp.'.$e->reason, ['seconds' => $e->retryAfterSeconds]);
            if ($e->reason === 'too_soon' && $this->sentTo === $phone) {
                $this->resendAt = Date::now()->getTimestamp() + $e->retryAfterSeconds;
            }

            return false;
        }

        $this->sentTo = $phone;
        $this->code = '';
        $this->resendAt = Date::now()->getTimestamp() + $codes->resendAvailableIn($phone, $purpose);

        return true;
    }
}
