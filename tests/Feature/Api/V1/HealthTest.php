<?php

declare(strict_types=1);

it('returns ok with the server time in UTC', function () {
    $this->getJson('/api/v1/health')
        ->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('api_version', 'v1')
        ->assertJsonStructure(['status', 'api_version', 'server_time']);
});

it('is named under the api.v1 prefix', function () {
    expect(route('api.v1.health', absolute: false))->toBe('/api/v1/health');
});
