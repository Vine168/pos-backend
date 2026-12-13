<?php

declare(strict_types=1);

use App\Actions\Devices\GeneratePairingCode;
use App\Actions\Devices\RevokeDevice;
use App\Models\AuditLog;
use App\Models\Device;
use App\Models\PersonalAccessToken;

beforeEach(function () {
    $this->world = world();
    $this->device = asTenant($this->world->tenant, fn () => Device::factory()->unpaired()->create(['branch_id' => $this->world->branch->id, 'name' => 'Counter']));
    $this->code = asTenant($this->world->tenant, fn () => app(GeneratePairingCode::class)->handle($this->device));
});

it('pairs a device with a valid code and returns a working token', function () {
    $response = $this->postJson('/api/v1/devices/pair', ['code' => $this->code, 'app_version' => '1.0.0'])
        ->assertCreated()
        ->assertJsonPath('device.id', $this->device->id)
        ->assertJsonPath('branch.id', $this->world->branch->id)
        ->assertJsonPath('tenant.id', $this->world->tenant->id);

    $this->getJson('/api/v1/bootstrap', ['Authorization' => 'Bearer '.$response->json('token')])->assertOk();

    $device = tenancy()->withoutTenancy(fn () => Device::query()->findOrFail($this->device->id));
    expect($device->paired_at)->not->toBeNull()
        ->and($device->pairing_code_hash)->toBeNull()
        ->and($device->meta)->toMatchArray(['app_version' => '1.0.0']);
});

it('accepts the code without dash and in lower case', function () {
    $this->postJson('/api/v1/devices/pair', ['code' => strtolower(str_replace('-', '', $this->code))])->assertCreated();
});

it('codes are single use', function () {
    $this->postJson('/api/v1/devices/pair', ['code' => $this->code])->assertCreated();

    $this->postJson('/api/v1/devices/pair', ['code' => $this->code])
        ->assertStatus(422)->assertJsonPath('code', 'INVALID_PAIRING_CODE');
});

it('rejects expired and unknown codes', function () {
    $this->travel(16)->minutes();

    $this->postJson('/api/v1/devices/pair', ['code' => $this->code])
        ->assertStatus(422)->assertJsonPath('code', 'INVALID_PAIRING_CODE');
    $this->postJson('/api/v1/devices/pair', ['code' => 'AAAA-BBBB'])
        ->assertStatus(422)->assertJsonPath('code', 'INVALID_PAIRING_CODE');
});

it('rejects codes of suspended tenants', function () {
    $this->world->tenant->update(['status' => 'suspended']);

    $this->postJson('/api/v1/devices/pair', ['code' => $this->code])
        ->assertStatus(422)->assertJsonPath('code', 'INVALID_PAIRING_CODE');
});

it('re-pairing replaces the old token', function () {
    $first = $this->postJson('/api/v1/devices/pair', ['code' => $this->code])->json('token');
    $code = asTenant($this->world->tenant, fn () => app(GeneratePairingCode::class)->handle($this->device));
    $this->postJson('/api/v1/devices/pair', ['code' => $code])->assertCreated();

    app('auth')->forgetGuards();
    $this->getJson('/api/v1/bootstrap', ['Authorization' => 'Bearer '.$first])
        ->assertStatus(401)->assertJsonPath('code', 'UNAUTHENTICATED');
});

it('stores only a hash of the pairing code and audits pairing', function () {
    expect(tenancy()->withoutTenancy(fn () => Device::query()->findOrFail($this->device->id))->pairing_code_hash)
        ->not->toContain(str_replace('-', '', $this->code));

    $this->postJson('/api/v1/devices/pair', ['code' => $this->code])->assertCreated();

    expect(asTenant($this->world->tenant, fn () => AuditLog::query()->where('action', 'device.paired')->count()))->toBe(1);
});

it('a revoked device is locked out immediately', function () {
    $token = $this->postJson('/api/v1/devices/pair', ['code' => $this->code])->json('token');

    asTenant($this->world->tenant, fn () => app(RevokeDevice::class)->handle(Device::query()->findOrFail($this->device->id)));

    app('auth')->forgetGuards();
    $this->getJson('/api/v1/bootstrap', ['Authorization' => 'Bearer '.$token])->assertStatus(401);
    expect(PersonalAccessToken::query()->where('tokenable_id', $this->device->id)->count())->toBe(0);
});

it('rate limits pairing attempts', function () {
    for ($i = 0; $i < 10; $i++) {
        $this->postJson('/api/v1/devices/pair', ['code' => 'WRON-GCOD']);
    }

    $this->postJson('/api/v1/devices/pair', ['code' => $this->code])
        ->assertStatus(429)->assertJsonPath('code', 'TOO_MANY_REQUESTS');
});

it('blocks devices of a suspended tenant', function () {
    $headers = deviceHeaders($this->world->device);
    $this->world->tenant->update(['status' => 'suspended']);

    $this->getJson('/api/v1/bootstrap', $headers)
        ->assertStatus(403)->assertJsonPath('code', 'TENANT_SUSPENDED');
});
