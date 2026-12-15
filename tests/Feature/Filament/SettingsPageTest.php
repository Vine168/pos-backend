<?php

declare(strict_types=1);

use App\Filament\Office\Pages\BusinessSettings;
use App\Models\ExchangeRate;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    $this->world = world(['locale' => 'km']);
    $this->owner = User::factory()->forTenant($this->world->tenant)->create(['locale' => null]);
    $this->actingAs($this->owner);
    Filament::setCurrentPanel(Filament::getPanel('office'));
    tenancy()->set($this->world->tenant->id);
});

it('lists its sections in the settings menu', function () {
    $labels = array_map(fn ($item) => $item->getLabel(), BusinessSettings::getNavigationItems());

    expect($labels)->toBe(array_map(fn (string $s) => __('settings.nav.'.$s), array_keys(BusinessSettings::SECTIONS)));
});

it('stops charging VAT and service when they are turned off', function () {
    $this->world->tenant->update(['vat_registered' => true, 'tax_rate_bp' => 1000, 'service_charge_bp' => 500]);

    Livewire::test(BusinessSettings::class)
        ->fillForm(['vat_registered' => false, 'service_on' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    $tenant = $this->world->tenant->fresh();
    expect($tenant->tax_rate_bp)->toBe(0)->and($tenant->service_charge_bp)->toBe(0)->and($tenant->vat_registered)->toBeFalse();
});

it('adds a new rate only when the rate changed', function () {
    menu($this->world);
    $before = ExchangeRate::query()->count();

    Livewire::test(BusinessSettings::class)->call('save')->assertHasNoFormErrors();
    expect(ExchangeRate::query()->count())->toBe($before);

    Livewire::test(BusinessSettings::class)
        ->fillForm(['rate' => 4050])
        ->assertSee('(was ៛', false)
        ->call('save');

    expect(ExchangeRate::current()?->usd_to_khr)->toBe(4050)
        ->and(ExchangeRate::current()?->created_by)->toBe($this->owner->id);
});

it('saves the language defaults and opens the back office in the chosen one', function () {
    Livewire::test(BusinessSettings::class)
        ->fillForm(['locale' => 'km', 'office_locale' => 'en', 'receipt_language' => 'km', 'names_first' => 'en'])
        ->call('save')
        ->assertHasNoFormErrors();

    $tenant = $this->world->tenant->fresh();
    expect($tenant->preference('office_locale'))->toBe('en')
        ->and($tenant->preference('names_first'))->toBe('en')
        ->and($tenant->receiptSettings()['language'])->toBe('km');

    $this->get(BusinessSettings::getUrl())->assertOk()->assertSee('Business info');
});

it('saves KHQR details and can disconnect them', function () {
    Livewire::test(BusinessSettings::class)
        ->callAction('khqr', ['method' => 'bakong', 'account_id' => 'mlobcafe@aclb', 'merchant_name' => 'MLOB CAFE', 'currencies' => ['usd', 'khr'], 'expiry' => '5'])
        ->assertHasNoActionErrors();

    expect($this->world->tenant->fresh()->khqr['merchant_name'])->toBe('MLOB CAFE');

    Livewire::test(BusinessSettings::class)->callAction('khqrDisconnect');

    expect($this->world->tenant->fresh()->khqr)->toBeNull();
});

it('connects the shop’s ABA PayWay account after PayWay accepts it', function () {
    config(['payments.khqr_gateway' => 'payway']);
    Http::fakeSequence('https://checkout-sandbox.payway.com.kh/*')
        ->push(['status' => ['code' => '1', 'message' => 'Wrong hash.']], 400)
        ->push(['qrString' => '0002', 'status' => ['code' => '0', 'message' => 'Success.']])
        ->push(['status' => ['code' => '00', 'message' => 'Success!']]);

    $this->get(BusinessSettings::getUrl())->assertOk()->assertSee(__('settings.khqr.connect'));

    Livewire::test(BusinessSettings::class)
        ->callAction('payway', ['merchant_id' => 'shopmid', 'api_key' => 'wrong'])
        ->assertNotified(__('settings.khqr.test_failed'));
    expect($this->world->tenant->fresh()->payway_credentials)->toBeNull();

    Livewire::test(BusinessSettings::class)
        ->callAction('payway', ['merchant_id' => 'shopmid', 'api_key' => 'shop-secret'])
        ->assertHasNoActionErrors()
        ->assertNotified(__('settings.khqr.connected_toast'));
    expect($this->world->tenant->fresh()->payway_credentials['merchant_id'])->toBe('shopmid');

    $this->get(BusinessSettings::getUrl())->assertSee(__('settings.khqr.payway_connected'))->assertDontSee('shop-secret');

    Livewire::test(BusinessSettings::class)->callAction('paywayDisconnect');
    expect($this->world->tenant->fresh()->payway_credentials)->toBeNull();
});

it('adds a Telegram chat with what the summary should contain', function () {
    Livewire::test(BusinessSettings::class)
        ->fillForm(['telegramSettings' => [[
            'branch_id' => $this->world->branch->id, 'chat_id' => '-100555', 'daily_summary_time' => '21:00',
            'include' => ['comparison', 'variances'], 'enabled' => true,
        ]]])
        ->call('save')
        ->assertHasNoFormErrors();

    $setting = App\Models\TelegramSetting::query()->sole();
    expect($setting->chat_id)->toBe('-100555')
        ->and($setting->includes('comparison'))->toBeTrue()
        ->and($setting->includes('refunds'))->toBeFalse();
});

it('saves the receipt template and keeps the footer to two lines', function () {
    Livewire::test(App\Filament\Office\Pages\ReceiptTemplate::class)
        ->assertSee(__('settings.receipt.preview', ['width' => 58]))
        ->fillForm(['paper_width' => '80', 'language' => 'en', 'show_rate' => false, 'footer' => "Wi-Fi: mlob-guest\nSee you tomorrow\nThird line"])
        ->call('save')
        ->assertHasFormErrors(['footer']);

    Livewire::test(App\Filament\Office\Pages\ReceiptTemplate::class)
        ->fillForm(['paper_width' => '80', 'language' => 'en', 'show_rate' => false, 'footer' => "Wi-Fi: mlob-guest\nSee you tomorrow"])
        ->assertSee('Wi-Fi: mlob-guest')
        ->call('save')
        ->assertHasNoFormErrors();

    $receipt = $this->world->tenant->fresh()->receiptSettings();
    expect($receipt['paper_width'])->toBe(80)
        ->and($receipt['language'])->toBe('en')
        ->and($receipt['show_rate'])->toBeFalse()
        ->and($receipt['footer'])->toBe("Wi-Fi: mlob-guest\nSee you tomorrow");
});
