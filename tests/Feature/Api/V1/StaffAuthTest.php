<?php

declare(strict_types=1);

use App\Models\Branch;
use App\Models\Staff;
use App\Models\StaffSession;

beforeEach(function () {
    $this->world = world();
    $this->headers = deviceHeaders($this->world->device);
});

it('signs staff in with the right PIN and returns a staff token', function () {
    $response = $this->postJson('/api/v1/staff/pin-login', ['staff_id' => $this->world->cashier->id, 'pin' => '1234'], $this->headers)
        ->assertOk()
        ->assertJsonPath('staff.id', $this->world->cashier->id)
        ->assertJsonPath('staff.role', 'cashier')
        ->assertJsonMissingPath('staff.pin_hash');

    expect($response->json('staff_token'))->toBeString()->toHaveLength(64);

    $this->postJson('/api/v1/staff/logout', [], $this->headers + ['X-Staff-Token' => $response->json('staff_token')])
        ->assertNoContent();
});

it('rejects a wrong PIN, and the same way for an unknown staff id', function () {
    $this->postJson('/api/v1/staff/pin-login', ['staff_id' => $this->world->cashier->id, 'pin' => '0000'], $this->headers)
        ->assertStatus(422)->assertJsonPath('code', 'INVALID_PIN');
    $this->postJson('/api/v1/staff/pin-login', ['staff_id' => 999999, 'pin' => '0000'], $this->headers)
        ->assertStatus(422)->assertJsonPath('code', 'INVALID_PIN');
});

it('locks the staff member after 5 wrong PINs, even with the right PIN', function () {
    for ($i = 0; $i < 4; $i++) {
        $this->postJson('/api/v1/staff/pin-login', ['staff_id' => $this->world->cashier->id, 'pin' => '0000'], $this->headers)
            ->assertJsonPath('code', 'INVALID_PIN');
    }
    $this->postJson('/api/v1/staff/pin-login', ['staff_id' => $this->world->cashier->id, 'pin' => '0000'], $this->headers)
        ->assertStatus(423)->assertJsonPath('code', 'STAFF_LOCKED');
    $this->postJson('/api/v1/staff/pin-login', ['staff_id' => $this->world->cashier->id, 'pin' => '1234'], $this->headers)
        ->assertStatus(423);

    $this->travel(6)->minutes();
    $this->postJson('/api/v1/staff/pin-login', ['staff_id' => $this->world->cashier->id, 'pin' => '1234'], $this->headers)->assertOk();
});

it('validates the PIN format', function () {
    $this->postJson('/api/v1/staff/pin-login', ['staff_id' => $this->world->cashier->id, 'pin' => '12'], $this->headers)
        ->assertStatus(422)->assertJsonPath('code', 'VALIDATION_FAILED')->assertJsonValidationErrors(['pin']);
});

it('refuses staff of another branch and inactive staff', function () {
    $other = asTenant($this->world->tenant, function () {
        $branch = Branch::factory()->create();

        return [
            Staff::factory()->create(['branch_id' => $branch->id]),
            Staff::factory()->inactive()->create(),
        ];
    });

    $this->postJson('/api/v1/staff/pin-login', ['staff_id' => $other[0]->id, 'pin' => '1234'], $this->headers)
        ->assertJsonPath('code', 'STAFF_NOT_ALLOWED_HERE');
    $this->postJson('/api/v1/staff/pin-login', ['staff_id' => $other[1]->id, 'pin' => '1234'], $this->headers)
        ->assertJsonPath('code', 'INVALID_PIN');
});

it('requires a device token', function () {
    $this->postJson('/api/v1/staff/pin-login', ['staff_id' => 1, 'pin' => '1234'])->assertStatus(401);
});

it('keeps one staff session per device', function () {
    deviceHeaders($this->world->device, $this->world->cashier);
    deviceHeaders($this->world->device, $this->world->manager);

    expect(asTenant($this->world->tenant, fn () => StaffSession::query()->whereNull('ended_at')->pluck('staff_id')->all()))
        ->toBe([$this->world->manager->id]);
});

it('staff routes need a live staff session', function () {
    $this->postJson('/api/v1/staff/logout', [], $this->headers)->assertStatus(401)->assertJsonPath('code', 'STAFF_SESSION_REQUIRED');
    $this->postJson('/api/v1/staff/logout', [], $this->headers + ['X-Staff-Token' => 'nope'])->assertJsonPath('code', 'STAFF_SESSION_REQUIRED');

    $headers = deviceHeaders($this->world->device, $this->world->cashier);
    $this->postJson('/api/v1/staff/logout', [], $headers)->assertNoContent();
    $this->postJson('/api/v1/staff/logout', [], $headers)->assertJsonPath('code', 'STAFF_SESSION_REQUIRED');
});

it('expires idle staff sessions', function () {
    $headers = deviceHeaders($this->world->device, $this->world->cashier);
    $this->travel(13)->hours();

    $this->postJson('/api/v1/staff/logout', [], $headers)->assertJsonPath('code', 'STAFF_SESSION_REQUIRED');
});

it('rate limits PIN attempts per device', function () {
    for ($i = 0; $i < 20; $i++) {
        $this->postJson('/api/v1/staff/pin-login', ['staff_id' => 999999, 'pin' => '0000'], $this->headers);
    }

    $this->postJson('/api/v1/staff/pin-login', ['staff_id' => $this->world->cashier->id, 'pin' => '1234'], $this->headers)
        ->assertStatus(429);
});
