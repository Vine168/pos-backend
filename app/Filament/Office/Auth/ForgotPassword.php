<?php

declare(strict_types=1);

namespace App\Filament\Office\Auth;

use App\Enums\OtpChannel;
use App\Enums\OtpPurpose;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\OwnerLogin;
use App\Services\Otp\OneTimeCodes;
use App\Services\Tenancy\TenantContext;
use Filament\Facades\Filament;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Password reset by phone: a one-time code, then a new password. Answers the same
 * whether or not the number has an account.
 */
class ForgotPassword extends AuthPage
{
    protected string $view = 'pos.auth.forgot';

    public string $password = '';

    public bool $done = false;

    public function getTitle(): string|Htmlable
    {
        return __('onboarding.forgot.title');
    }

    public function sendCode(string $channel = 'sms'): void
    {
        $this->error = null;
        $phone = $this->normalizedPhone();
        if ($phone === null) {
            return;
        }

        if (OwnerLogin::find($phone) === null) {
            $this->sentTo = $phone;
            $this->resendAt = now()->getTimestamp() + (int) config('pos.otp.resend_seconds');

            return;
        }

        $this->deliverCode($phone, OtpPurpose::Reset, OtpChannel::tryFrom($channel) ?? OtpChannel::Sms);
    }

    public function resetPassword(OneTimeCodes $codes, AuditLogger $audit, TenantContext $tenancy): void
    {
        $this->error = null;
        $this->validate([
            'code' => ['required', 'digits:6'],
            'password' => ['required', 'string', 'min:8', 'max:255'],
        ], ['code.digits' => __('onboarding.validation.code')], ['password' => __('onboarding.forgot.new_password')]);

        $user = $this->sentTo === null ? null : OwnerLogin::find($this->sentTo);
        if ($user === null || ! $codes->verify((string) $this->sentTo, OtpPurpose::Reset, $this->code)) {
            $this->error = __('onboarding.otp.wrong_code');

            return;
        }

        $user->update(['password' => $this->password]);
        if ($user->tenant_id !== null) {
            $tenancy->run($user->tenant_id, fn () => $audit->log('user.password_reset', $user, $user));
        }

        $this->redirect(Filament::getLoginUrl());
    }
}
