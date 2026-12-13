<?php

declare(strict_types=1);

use App\Models\Category;
use App\Models\Product;

/*
| Tenant A's device must never see or act on tenant B's data through the API.
*/

beforeEach(function () {
    $this->a = world(['name' => 'Shop A']);
    $this->b = world(['name' => 'Shop B']);

    asTenant($this->a->tenant, fn () => Product::factory()->create(['name' => ['en' => 'A coffee', 'km' => 'A']]));
    asTenant($this->b->tenant, function () {
        $cat = Category::factory()->create(['name' => ['en' => 'B secret category', 'km' => 'B']]);
        Product::factory()->create(['category_id' => $cat->id, 'name' => ['en' => 'B secret product', 'km' => 'B']]);
    });
});

it('bootstrap only contains the device tenant data', function () {
    $response = $this->getJson('/api/v1/bootstrap', deviceHeaders($this->a->device))->assertOk();

    $body = $response->getContent();
    expect($body)->toContain('A coffee')
        ->not->toContain('B secret')
        ->not->toContain('Shop B')
        ->and($response->json('staff.*.id'))->not->toContain($this->b->cashier->id);
});

it('cannot sign in staff of another tenant', function () {
    $this->postJson('/api/v1/staff/pin-login', ['staff_id' => $this->b->cashier->id, 'pin' => '1234'], deviceHeaders($this->a->device))
        ->assertStatus(422)->assertJsonPath('code', 'INVALID_PIN');
});

it('a staff token only works on the device that created it', function () {
    $aStaff = deviceHeaders($this->a->device, $this->a->cashier);

    $this->postJson('/api/v1/staff/logout', [], deviceHeaders($this->b->device) + ['X-Staff-Token' => $aStaff['X-Staff-Token']])
        ->assertStatus(401)->assertJsonPath('code', 'STAFF_SESSION_REQUIRED');
});
