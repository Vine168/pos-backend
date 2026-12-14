<?php

declare(strict_types=1);

namespace App\Services\Otp;

use App\Enums\OtpChannel;
use App\Enums\OtpPurpose;
use App\Models\OtpCode;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Six-digit codes for sign-up, sign-in and password reset.
 *
 * Only an HMAC of a code is stored. A code works once, for `otp.ttl_minutes`, and
 * `otp.max_attempts` wrong tries burn it. A phone may get a new code every
 * `otp.resend_seconds` and at most `otp.max_per_hour` codes an hour; an IP at most
 * `otp.max_per_ip_hour`.
 */
final readonly class OneTimeCodes
{
    public function __construct(private OtpSender $sender) {}

    public function available(OtpChannel $channel = OtpChannel::Sms): bool
    {
        return $this->sender->supports($channel);
    }

    /**
     * @throws OtpException too_soon | too_many | unavailable | failed
     */
    public function send(string $phone, OtpPurpose $purpose, OtpChannel $channel, ?string $ip = null): void
    {
        if (! $this->sender->supports($channel)) {
            throw new OtpException('unavailable');
        }

        $wait = $this->resendAvailableIn($phone, $purpose);
        if ($wait > 0) {
            throw new OtpException('too_soon', $wait);
        }

        $hourAgo = Date::now()->subHour();
        $sentThisHour = OtpCode::query()->where('phone', $phone)->where('created_at', '>', $hourAgo)->count();
        $ipKey = 'otp-ip:'.($ip ?? 'none');
        if ($sentThisHour >= (int) config('pos.otp.max_per_hour')
            || ($ip !== null && RateLimiter::tooManyAttempts($ipKey, (int) config('pos.otp.max_per_ip_hour')))) {
            throw new OtpException('too_many', 3600);
        }

        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);

        DB::transaction(function () use ($phone, $purpose, $channel, $code, $ip): void {
            // Only the newest code of a purpose is valid.
            OtpCode::query()->where('phone', $phone)->where('purpose', $purpose)->whereNull('consumed_at')
                ->update(['consumed_at' => Date::now()]);

            OtpCode::query()->create([
                'phone' => $phone,
                'purpose' => $purpose,
                'channel' => $channel,
                'code_hash' => self::hash($phone, $code),
                'expires_at' => Date::now()->addMinutes((int) config('pos.otp.ttl_minutes')),
                'ip' => $ip,
            ]);
        });

        if ($ip !== null) {
            RateLimiter::hit($ipKey, 3600);
        }

        try {
            $this->sender->send($phone, $code, $purpose, $channel);
        } catch (OtpDeliveryFailed) {
            throw new OtpException('failed');
        }
    }

    /** Seconds until another code may be sent to this phone for this purpose. */
    public function resendAvailableIn(string $phone, OtpPurpose $purpose): int
    {
        $last = OtpCode::query()->where('phone', $phone)->where('purpose', $purpose)->latest('id')->first();
        if ($last === null) {
            return 0;
        }

        $next = $last->created_at?->addSeconds((int) config('pos.otp.resend_seconds'));

        return $next === null ? 0 : max(0, (int) ceil(Date::now()->diffInSeconds($next, false)));
    }

    /**
     * Uses the code if it is right. Wrong, expired or burnt codes all answer false.
     */
    public function verify(string $phone, OtpPurpose $purpose, string $code): bool
    {
        $code = preg_replace('/\D+/', '', $code) ?? '';

        return DB::transaction(function () use ($phone, $purpose, $code): bool {
            $otp = OtpCode::query()->where('phone', $phone)->where('purpose', $purpose)
                ->whereNull('consumed_at')->where('expires_at', '>', Date::now())
                ->latest('id')->lockForUpdate()->first();

            if ($otp === null) {
                return false;
            }

            if (! hash_equals($otp->code_hash, self::hash($phone, $code))) {
                $otp->attempts++;
                if ($otp->attempts >= (int) config('pos.otp.max_attempts')) {
                    $otp->consumed_at = Date::now();
                }
                $otp->save();

                return false;
            }

            $otp->update(['consumed_at' => Date::now()]);

            return true;
        });
    }

    public static function hash(string $phone, string $code): string
    {
        return hash_hmac('sha256', $phone.'|'.$code, (string) config('app.key'));
    }
}
