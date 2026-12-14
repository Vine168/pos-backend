<?php

declare(strict_types=1);

use App\Models\Device;
use App\Models\User;

beforeEach(function () {
    $this->world = world();
    $this->owner = User::factory()->forTenant($this->world->tenant)->create(['phone' => '+85512345678', 'password' => 'secret-pass']);
});

it('sets up a device after the owner signs in on it', function () {
    $signIn = $this->postJson('/api/v1/devices/setup/sign-in', ['login' => '012 345 678', 'password' => 'secret-pass'])
        ->assertOk()
        ->assertJsonPath('tenant.name', $this->world->tenant->name)
        ->assertJsonPath('branches.0.id', $this->world->branch->id)
        ->assertJsonPath('branches.0.devices_count', 1);

    $response = $this->postJson('/api/v1/devices/setup', [
        'setup_token' => $signIn->json('setup_token'),
        'branch_id' => $this->world->branch->id,
        'type' => 'waiter',
        'name' => 'Waiter phone',
    ])->assertCreated()->assertJsonPath('device.type', 'waiter');

    $this->getJson('/api/v1/bootstrap', ['Authorization' => 'Bearer '.$response->json('token')])->assertOk();

    // The setup token works once.
    $this->postJson('/api/v1/devices/setup', [
        'setup_token' => $signIn->json('setup_token'), 'branch_id' => $this->world->branch->id, 'type' => 'pos', 'name' => 'Again',
    ])->assertStatus(401)->assertJsonPath('code', 'SETUP_TOKEN_INVALID');

    expect(tenancy()->withoutTenancy(fn () => Device::query()->where('name', 'Waiter phone')->count()))->toBe(1);
});

it('refuses wrong passwords with the tries left, then pauses the login', function () {
    foreach ([4, 3, 2, 1] as $left) {
        $this->postJson('/api/v1/devices/setup/sign-in', ['login' => '012345678', 'password' => 'nope'])
            ->assertStatus(401)->assertJsonPath('code', 'INVALID_LOGIN')->assertJsonPath('errors.attempts_left.0', (string) $left);
    }
    $this->postJson('/api/v1/devices/setup/sign-in', ['login' => '012345678', 'password' => 'nope'])
        ->assertStatus(423)->assertJsonPath('code', 'LOGIN_LOCKED');
});

it('cannot set up a device in another shop\'s branch', function () {
    $other = world(['name' => 'Other']);
    $token = $this->postJson('/api/v1/devices/setup/sign-in', ['login' => '012345678', 'password' => 'secret-pass'])->json('setup_token');

    $this->postJson('/api/v1/devices/setup', ['setup_token' => $token, 'branch_id' => $other->branch->id, 'type' => 'pos', 'name' => 'Sneaky'])
        ->assertStatus(422);
});
