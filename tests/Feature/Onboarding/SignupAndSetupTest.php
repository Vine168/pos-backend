<?php

declare(strict_types=1);

use App\Actions\Onboarding\SignUpOwner;
use App\Enums\OtpChannel;
use App\Enums\OtpPurpose;
use App\Enums\QrAcceptMode;
use App\Enums\QrPayMode;
use App\Filament\Office\Auth\Login;
use App\Filament\Office\Auth\Signup;
use App\Filament\Office\Pages\Setup;
use App\Models\ExchangeRate;
use App\Models\Plan;
use App\Models\Printer;
use App\Models\Product;
use App\Models\QrCode;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Onboarding\SampleMenus;
use App\Services\Onboarding\SetupWizard;
use App\Services\Otp\OneTimeCodes;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    $this->sender = fakeOtpSender();
    Filament::setCurrentPanel(Filament::getPanel('office'));
});

function signUp(string $phone = '+85512345678', string $name = 'Sokha'): User
{
    app(OneTimeCodes::class)->send($phone, OtpPurpose::Signup, OtpChannel::Sms);

    return app(SignUpOwner::class)->handle($name, $phone, end(test()->sender->codes), 'secret-pass', 'km');
}

it('signs up an owner with a verified phone into a shop that needs setup', function () {
    $owner = signUp();

    expect($owner->phone)->toBe('+85512345678')
        ->and($owner->phone_verified_at)->not->toBeNull()
        ->and($owner->email)->toBeNull()
        ->and($owner->isOwner())->toBeTrue()
        ->and(SetupWizard::needsSetup($owner->tenant))->toBeTrue()
        ->and($owner->tenant->locale)->toBe('km');
});

it('refuses a wrong code and a phone that already has an account', function () {
    app(OneTimeCodes::class)->send('+85512345678', OtpPurpose::Signup, OtpChannel::Sms);
    expect(fn () => app(SignUpOwner::class)->handle('A', '+85512345678', $this->sender->codes[0] === '000000' ? '111111' : '000000', 'secret-pass', 'en'))
        ->toThrow(App\Services\Otp\OtpException::class);

    Illuminate\Support\Facades\Date::setTestNow(now()->addMinutes(2));
    signUp();
    Illuminate\Support\Facades\Date::setTestNow(now()->addMinutes(2));
    expect(fn () => signUp())->toThrow(fn (App\Services\Otp\OtpException $e) => expect($e->reason)->toBe('phone_taken'));
});

it('starts the free trial of the sign-up plan', function () {
    Plan::query()->create(['code' => 'starter', 'name' => ['en' => 'Starter', 'km' => 'Starter'], 'price_usd_cents' => 1900, 'modules' => ['cafe', 'restaurant', 'qr_menu'], 'trial_days' => 14]);
    config(['pos.signup_plan' => 'starter']);

    $owner = signUp();

    expect(asTenant($owner->tenant, fn () => $owner->tenant->subscription?->status->value))->toBe('trialing');
});

it('signs up through the page: code first, then the account', function () {
    Livewire::test(Signup::class)
        ->set('name', 'Sokha')->set('phone', '012 345 678')->set('password', 'secret-pass')
        ->call('register') // no code yet: sends one
        ->assertSet('sentTo', '+85512345678')
        ->set('code', $this->sender->codes[0])
        ->call('register')
        ->assertRedirect();

    expect(User::query()->where('phone', '+85512345678')->exists())->toBeTrue();
});

it('sends a new owner to the setup wizard until it is finished', function () {
    $owner = signUp();
    $this->actingAs($owner)->get('/office')->assertRedirect(Setup::getUrl(panel: 'office'));

    SetupWizard::finish($owner->tenant);
    $this->actingAs($owner)->get('/office')->assertOk();
});

it('walks the wizard: type, shop, currency, skip KHQR, products, printer, QR menu', function () {
    $owner = signUp();
    $this->actingAs($owner);
    tenancy()->set((int) $owner->tenant_id);

    $page = Livewire::test(Setup::class)
        ->assertSet('step', 'type')
        ->set('businessType', 'cafe')->call('continue')
        ->assertSet('step', 'shop')
        ->set('shopName', 'Mlob Café')->set('shopNameKm', 'ម្លប់កាហ្វេ')->set('branchName', 'Toul Kork')->set('province', 'phnom_penh')
        ->call('continue')
        ->assertSet('step', 'currency')
        ->set('rate', '4,100')->set('rounding', 500)->call('continue')
        ->assertSet('step', 'khqr')
        ->call('skip')
        ->assertSet('step', 'products');

    $first = SampleMenus::items(App\Enums\BusinessType::Cafe)[0]['key'];
    $second = SampleMenus::items(App\Enums\BusinessType::Cafe)[1]['key'];
    $page->set("keep.{$second}", false)->set("prices.{$first}", '2.00')->call('continue')
        ->assertSet('step', 'printer')
        ->set('addingPrinter', true)->set('printerName', 'Bar')->set('printerIp', '192.168.1.40')->call('addPrinter')
        ->call('continue')
        ->assertSet('step', 'qr')
        ->set('acceptMode', 'auto')->set('tableCount', 3)->call('continue')
        ->assertRedirect();

    $tenant = Tenant::query()->findOrFail($owner->tenant_id);
    expect($tenant->name)->toBe('Mlob Café')
        ->and($tenant->slug)->toBe('mlob-cafe')
        ->and($tenant->khr_rounding_unit)->toBe(500)
        ->and($tenant->modules)->toContain('cafe', 'qr_menu')
        ->and($tenant->qr_settings)->toBe(['pay_mode' => 'counter', 'accept_mode' => 'auto'])
        ->and(SetupWizard::needsSetup($tenant))->toBeFalse()
        ->and(SetupWizard::isSkipped($tenant, 'khqr'))->toBeTrue()
        ->and(ExchangeRate::query()->latest('id')->value('usd_to_khr'))->toBe(4100)
        ->and(Product::query()->count())->toBe(count(SampleMenus::items(App\Enums\BusinessType::Cafe)) - 1)
        ->and(Product::query()->where('name->en', 'Iced Milk Coffee')->value('price_usd_cents'))->toBe(200)
        ->and(Printer::query()->count())->toBe(1)
        ->and(QrCode::query()->count())->toBe(4); // 3 tables + counter
});

it('refuses pay-now QR ordering until a real KHQR gateway exists', function () {
    $owner = signUp();
    tenancy()->set((int) $owner->tenant_id);

    expect(fn () => app(App\Actions\Onboarding\SetUpQrMenu::class)->handle($owner->tenant, QrPayMode::Now, QrAcceptMode::Manual, 1, false))
        ->toThrow(InvalidArgumentException::class);
});

it('the wizard is for the owner of that shop only', function () {
    $world = world();
    $manager = User::factory()->forTenant($world->tenant)->create(['role' => 'manager']);

    expect((function () use ($manager) {
        $this->actingAs($manager);

        return Setup::canAccess();
    })->call($this))->toBeFalse();
});

it('signs in with phone and password and pauses after 5 wrong tries', function () {
    $owner = signUp();
    SetupWizard::finish($owner->tenant);

    $page = Livewire::test(Login::class)->set('phone', '012 345 678');
    foreach (range(1, 4) as $try) {
        $page->set('password', 'wrong')->call('authenticate')
            ->assertSet('error', __('onboarding.login.wrong', ['left' => 5 - $try, 'minutes' => 5]));
    }
    $page->set('password', 'wrong')->call('authenticate')->assertSet('error', __('onboarding.login.locked', ['minutes' => 5]));
    // Even the right password waits for the pause to end.
    $page->set('password', 'secret-pass')->call('authenticate')->assertNoRedirect();

    Illuminate\Support\Facades\RateLimiter::clear('owner-login:'.hash('sha256', '+85512345678'));
    Livewire::test(Login::class)->set('phone', '012345678')->set('password', 'secret-pass')->call('authenticate')->assertRedirect();
    expect(auth()->id())->toBe($owner->id);
});
