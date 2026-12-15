<?php

declare(strict_types=1);

use App\Enums\OtpChannel;
use App\Enums\OtpPurpose;
use App\Services\Otp\OneTimeCodes;
use App\Services\Otp\OtpException;
use App\Services\Otp\OtpSender;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function codesWith(string $driver, string $token = 'gw-token'): OneTimeCodes
{
    config(['pos.otp.driver' => $driver, 'pos.otp.telegram_gateway.token' => $token, 'pos.otp.telegram_gateway.sender' => '']);
    app()->forgetInstance(OtpSender::class);

    return app(OneTimeCodes::class);
}

it('sends our own code through Telegram Gateway and checks it locally', function () {
    Http::fake(['gatewayapi.telegram.org/*' => Http::response(['ok' => true, 'result' => ['request_id' => 'r1', 'phone_number' => '+85512345678', 'request_cost' => 0.01]])]);
    $codes = codesWith('telegram,log');

    $codes->send('+85512345678', OtpPurpose::Signup, OtpChannel::Telegram, '1.2.3.4');

    $sent = null;
    Http::assertSent(function (Request $r) use (&$sent) {
        $sent = $r['code'];

        return $r->url() === 'https://gatewayapi.telegram.org/sendVerificationMessage'
            && $r->hasHeader('Authorization', 'Bearer gw-token')
            && $r['phone_number'] === '+85512345678'
            && $r['ttl'] === 600
            && $r['payload'] === 'signup'
            && ! isset($r['sender_username']);
    });

    expect($sent)->toMatch('/^\d{6}$/')
        ->and($codes->verify('+85512345678', OtpPurpose::Signup, $sent))->toBeTrue();
});

it('keeps SMS on the next sender and offers Telegram only with a token', function () {
    expect(codesWith('telegram,log')->available(OtpChannel::Sms))->toBeTrue()
        ->and(codesWith('telegram')->available(OtpChannel::Sms))->toBeFalse()
        ->and(codesWith('telegram', '')->available(OtpChannel::Telegram))->toBeFalse()
        ->and(codesWith('telegram')->available(OtpChannel::Telegram))->toBeTrue();
});

it('reports a refused code as failed (e.g. no Telegram on that number)', function () {
    Http::fake(['gatewayapi.telegram.org/*' => Http::response(['ok' => false, 'error' => 'PHONE_NUMBER_INVALID'], 400)]);

    expect(fn () => codesWith('telegram')->send('+85512345678', OtpPurpose::Login, OtpChannel::Telegram))
        ->toThrow(fn (OtpException $e) => expect($e->reason)->toBe('failed'));
});
