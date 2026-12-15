<?php

declare(strict_types=1);

use App\Filament\Office\Pages\BusinessSettings;
use App\Models\TelegramSetting;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    config(['services.telegram.bot_token' => '123:secret-token']);
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
    $this->travelTo(now()->setTimezone('Asia/Phnom_Penh')->setTime(12, 0)->utc());

    $this->world = world(['name' => 'Kafe Test', 'locale' => 'en']);
    $menu = menu($this->world);
    $headers = deviceHeaders($this->world->device, $this->world->manager);
    $order = orderPayload([line($menu->latte, 2)]);
    $this->postJson('/api/v1/orders', $order, $headers)->assertCreated();
    $this->postJson("/api/v1/orders/{$order['id']}/payments", ['id' => (string) Str::uuid(), 'method' => 'card', 'amount_usd_cents' => 700], $headers)->assertCreated();

    $this->setting = asTenant($this->world->tenant, fn () => TelegramSetting::query()->create([
        'branch_id' => $this->world->branch->id,
        'chat_id' => '-1001234567890',
        'daily_summary_time' => '22:00',
    ]));
});

/** Sets the clock to a local (Phnom Penh) time today. */
function atLocal(int $hour, int $minute = 0, int $addDays = 0): void
{
    test()->travelTo(now()->setTimezone('Asia/Phnom_Penh')->addDays($addDays)->setTime($hour, $minute)->utc());
}

it('sends the summary once, after its local time', function () {
    atLocal(21, 55);
    $this->artisan('pos:send-daily-summaries')->assertSuccessful();
    Http::assertNothingSent();

    atLocal(22, 0);
    $this->artisan('pos:send-daily-summaries')->assertSuccessful();
    $this->artisan('pos:send-daily-summaries')->assertSuccessful();

    Http::assertSentCount(1);
    Http::assertSent(function (Request $request): bool {
        return str_contains($request->url(), '/bot123:secret-token/sendMessage')
            && $request['chat_id'] === '-1001234567890'
            && $request['parse_mode'] === 'HTML'
            && str_contains($request['text'], 'Kafe Test — Main')
            && str_contains($request['text'], 'Net sales: $7.00')
            && str_contains($request['text'], 'Card $7.00')
            && str_contains($request['text'], '1. Iced latte ×2');
    });

    expect(asTenant($this->world->tenant, fn () => $this->setting->refresh()->last_summary_for?->toDateString()))
        ->toBe(now()->setTimezone('Asia/Phnom_Penh')->toDateString());

    // Next day at 22:00: the next summary.
    atLocal(22, 5, addDays: 1);
    $this->artisan('pos:send-daily-summaries');
    Http::assertSentCount(2);
});

it('sends a summary set after midnight for the business day that just ended', function () {
    asTenant($this->world->tenant, fn () => $this->setting->update(['daily_summary_time' => '01:00']));
    $businessDate = now()->setTimezone('Asia/Phnom_Penh')->toDateString();

    atLocal(23, 0);
    $this->artisan('pos:send-daily-summaries');
    Http::assertNothingSent();

    atLocal(1, 30, addDays: 1);
    $this->artisan('pos:send-daily-summaries');
    Http::assertSent(fn (Request $request): bool => str_contains($request['text'], $businessDate));
});

it('skips disabled settings and an unconfigured bot', function () {
    atLocal(22, 30);
    asTenant($this->world->tenant, fn () => $this->setting->update(['enabled' => false]));
    $this->artisan('pos:send-daily-summaries');

    asTenant($this->world->tenant, fn () => $this->setting->update(['enabled' => true]));
    config(['services.telegram.bot_token' => null]);
    $this->artisan('pos:send-daily-summaries');

    Http::assertNothingSent();
});

it('releases the day for a retry when sending fails for good', function () {
    Http::swap(new Illuminate\Http\Client\Factory); // drop the 200 stub from beforeEach
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'chat not found'], 400)]);
    atLocal(22, 30);

    // (The sync queue runs the job at once and calls failed() when it throws.)
    expect(fn () => $this->artisan('pos:send-daily-summaries')->run())
        ->toThrow(fn (RuntimeException $e) => expect($e->getMessage())->not->toContain('secret-token'));

    expect(asTenant($this->world->tenant, fn () => $this->setting->refresh()->last_summary_for))->toBeNull();
});

it('writes the summary in Khmer for Khmer shops and escapes names', function () {
    asTenant($this->world->tenant, function () {
        $this->world->tenant->update(['locale' => 'km', 'name' => 'Kafe <b>&']);
    });
    atLocal(22, 30);

    $this->artisan('pos:send-daily-summaries');

    Http::assertSent(fn (Request $request): bool => str_contains($request['text'], 'ការលក់សុទ្ធ៖ $7.00')
        && str_contains($request['text'], 'Kafe &lt;b&gt;&amp;'));
});

it('lets the owner set up the chat and send a test message', function () {
    $owner = User::factory()->forTenant($this->world->tenant)->create();
    Filament::setCurrentPanel(Filament::getPanel('office'));
    $this->actingAs($owner);
    tenancy()->set($this->world->tenant->id);

    Livewire::test(BusinessSettings::class)
        ->assertSee($this->setting->chat_id)
        ->callAction(TestAction::make('sendTest')->schemaComponent('telegramSettings', 'form')->arguments(['item' => 'record-'.$this->setting->id]))
        ->assertNotified(__('office.telegram.test_sent'));

    Http::assertSent(fn (Request $request): bool => str_contains($request['text'], 'Test message from Kafe Test'));
});

it('compares with the same day last week and leaves out what the owner turned off', function () {
    $today = App\Services\Time\BusinessDay::for(now(), 'Asia/Phnom_Penh')->toDateString();
    $nextWeek = Carbon\CarbonImmutable::parse($today)->addWeek()->toDateString();

    $text = asTenant($this->world->tenant, fn () => App\Services\Telegram\DailySummaryMessage::build($this->world->branch, $nextWeek, 'en', $this->setting));
    expect($text)->toContain('vs last ')->toContain('$7.00 (-100%)');

    $this->setting->forceFill(['include' => ['low_stock', 'variances', 'refunds']])->save();
    $text = asTenant($this->world->tenant, fn () => App\Services\Telegram\DailySummaryMessage::build($this->world->branch, $nextWeek, 'en', $this->setting->fresh()));
    expect($text)->not->toContain('vs last ');
});

it('tells the chat at once when a shift closes more than $1 off', function () {
    $headers = deviceHeaders($this->world->device, $this->world->manager);
    $shift = openShift($headers, 500);

    $this->postJson("/api/v1/shifts/{$shift}/close", ['counted_cash_usd_cents' => 300, 'counted_cash_khr' => 0, 'variance_note' => 'Change given twice'], $headers)->assertOk();

    Http::assertSent(fn (Request $request): bool => str_contains($request['text'], 'Shift closed by')
        && str_contains($request['text'], 'Change given twice'));
});

it('does not send the shift alert when the owner turned it off', function () {
    $this->setting->forceFill(['include' => ['comparison', 'low_stock', 'refunds']])->save();
    $headers = deviceHeaders($this->world->device, $this->world->manager);
    $shift = openShift($headers, 500);

    $this->postJson("/api/v1/shifts/{$shift}/close", ['counted_cash_usd_cents' => 300, 'counted_cash_khr' => 0, 'variance_note' => 'Short'], $headers)->assertOk();

    Http::assertNothingSent();
});
