<?php

declare(strict_types=1);

use App\Enums\OtpChannel;
use App\Enums\OtpPurpose;
use App\Models\OtpCode;
use App\Services\Otp\OneTimeCodes;
use App\Services\Otp\OtpException;
use App\Services\Otp\OtpSender;
use App\Services\Otp\PhoneNumber;
use Illuminate\Support\Facades\Date;

/** Captures codes instead of sending them. */
function fakeOtpSender(): object
{
    $sender = new class implements OtpSender
    {
        /** @var list<string> */
        public array $codes = [];

        public function supports(OtpChannel $channel): bool
        {
            return true;
        }

        public function send(string $phone, string $code, OtpPurpose $purpose, OtpChannel $channel): void
        {
            $this->codes[] = $code;
        }
    };
    app()->instance(OtpSender::class, $sender);

    return $sender;
}

it('normalizes Cambodian mobile numbers', function (string $input, ?string $expected) {
    expect(PhoneNumber::normalize($input))->toBe($expected);
})->with([
    ['012 345 678', '+85512345678'],
    ['12345678', '+85512345678'],
    ['+855 12 345 678', '+85512345678'],
    ['855 96 1234 567', '+855961234567'],
    ['0123', null],
    ['hello', null],
]);

it('sends a code that works once and only stores its hash', function () {
    $sender = fakeOtpSender();
    $codes = app(OneTimeCodes::class);

    $codes->send('+85512345678', OtpPurpose::Signup, OtpChannel::Sms, '1.2.3.4');
    $code = $sender->codes[0];

    expect($code)->toMatch('/^\d{6}$/')
        ->and(OtpCode::query()->first()->code_hash)->not->toContain($code)
        ->and($codes->verify('+85512345678', OtpPurpose::Login, $code))->toBeFalse() // other purpose
        ->and($codes->verify('+85512345678', OtpPurpose::Signup, $code))->toBeTrue()
        ->and($codes->verify('+85512345678', OtpPurpose::Signup, $code))->toBeFalse(); // used
});

it('refuses a new code before the resend wait and burns a code after 5 wrong tries', function () {
    $sender = fakeOtpSender();
    $codes = app(OneTimeCodes::class);
    $codes->send('+85512345678', OtpPurpose::Signup, OtpChannel::Sms);

    expect(fn () => $codes->send('+85512345678', OtpPurpose::Signup, OtpChannel::Sms))
        ->toThrow(fn (OtpException $e) => expect($e->reason)->toBe('too_soon'));

    foreach (range(1, 5) as $_) {
        expect($codes->verify('+85512345678', OtpPurpose::Signup, $sender->codes[0] === '000000' ? '111111' : '000000'))->toBeFalse();
    }
    expect($codes->verify('+85512345678', OtpPurpose::Signup, $sender->codes[0]))->toBeFalse();
});

it('expires codes and limits codes per hour', function () {
    $sender = fakeOtpSender();
    $codes = app(OneTimeCodes::class);
    $codes->send('+85512345678', OtpPurpose::Signup, OtpChannel::Sms);

    Date::setTestNow(now()->addMinutes(11));
    expect($codes->verify('+85512345678', OtpPurpose::Signup, $sender->codes[0]))->toBeFalse();

    foreach (range(2, 5) as $i) {
        Date::setTestNow(now()->addSeconds(61));
        $codes->send('+85512345678', OtpPurpose::Signup, OtpChannel::Sms);
    }
    Date::setTestNow(now()->addSeconds(61));
    expect(fn () => $codes->send('+85512345678', OtpPurpose::Signup, OtpChannel::Sms))
        ->toThrow(fn (OtpException $e) => expect($e->reason)->toBe('too_many'));
});

it('the log sender refuses to work in production', function () {
    app()->detectEnvironment(fn () => 'production');

    expect(app(OneTimeCodes::class)->available())->toBeFalse();
});
