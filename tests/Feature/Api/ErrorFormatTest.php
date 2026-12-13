<?php

declare(strict_types=1);

use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/*
| Every API error must have the shape { message, code, errors }.
| Test-only routes are registered under /api/v1/_test with the real api middleware.
*/

beforeEach(function () {
    config(['app.debug' => false]);

    Route::middleware('api')->prefix('api/v1/_test')->group(function () {
        Route::post('validate', function () {
            request()->validate(['qty' => ['required', 'integer', 'min:1']]);

            return ['ok' => true];
        });
        Route::get('domain', fn () => throw new ApiException(ErrorCode::Conflict, errors: ['order' => ['already paid']]));
        Route::get('auth', fn () => ['ok' => true])->middleware('auth:sanctum');
        Route::get('forbidden', function () {
            Gate::define('never', fn (?User $user = null): bool => false);
            Gate::authorize('never');
        });
        Route::get('missing-model', fn () => User::query()->findOrFail(999_999));
        Route::get('boom', fn () => throw new RuntimeException('secret internal detail'));
        Route::get('abort', fn () => abort(503));
    });
});

function assertErrorShape(Illuminate\Testing\TestResponse $response, int $status, string $code): void
{
    $response->assertStatus($status)
        ->assertExactJsonStructure(['message', 'code', 'errors'])
        ->assertJsonPath('code', $code);

    expect($response->json('message'))->toBeString()->not->toBeEmpty();
}

it('formats validation errors', function () {
    $response = $this->postJson('/api/v1/_test/validate', ['qty' => 0]);

    assertErrorShape($response, 422, 'VALIDATION_FAILED');
    $response->assertJsonValidationErrors(['qty']);
});

it('formats domain ApiExceptions with their own code and field errors', function () {
    $response = $this->getJson('/api/v1/_test/domain');

    assertErrorShape($response, 409, 'CONFLICT');
    $response->assertJsonPath('errors.order.0', 'already paid');
});

it('formats unauthenticated requests', function () {
    assertErrorShape($this->getJson('/api/v1/_test/auth'), 401, 'UNAUTHENTICATED');
});

it('formats authorization failures', function () {
    assertErrorShape($this->getJson('/api/v1/_test/forbidden'), 403, 'FORBIDDEN');
});

it('formats missing models without leaking the model name', function () {
    $response = $this->getJson('/api/v1/_test/missing-model');

    assertErrorShape($response, 404, 'NOT_FOUND');
    expect($response->getContent())->not->toContain('User');
});

it('formats unknown API routes as JSON even without an Accept header', function () {
    $response = $this->get('/api/v1/does-not-exist');

    assertErrorShape($response, 404, 'NOT_FOUND');
});

it('formats wrong HTTP methods', function () {
    assertErrorShape($this->deleteJson('/api/v1/health'), 405, 'METHOD_NOT_ALLOWED');
});

it('maps other HTTP errors by status', function () {
    assertErrorShape($this->getJson('/api/v1/_test/abort'), 503, 'SERVICE_UNAVAILABLE');
});

it('hides internal details of unexpected exceptions', function () {
    $response = $this->getJson('/api/v1/_test/boom');

    assertErrorShape($response, 500, 'SERVER_ERROR');
    expect($response->getContent())->not->toContain('secret internal detail');
});

it('adds debug details only when app.debug is on', function () {
    config(['app.debug' => true]);

    $this->getJson('/api/v1/_test/boom')
        ->assertStatus(500)
        ->assertJsonPath('code', 'SERVER_ERROR')
        ->assertJsonPath('debug.message', 'secret internal detail');
});

it('formats rate-limited requests and keeps the Retry-After header', function () {
    for ($i = 0; $i < 120; $i++) {
        $this->getJson('/api/v1/health')->assertOk();
    }

    $response = $this->getJson('/api/v1/health');

    assertErrorShape($response, 429, 'TOO_MANY_REQUESTS');
    $response->assertHeader('Retry-After');
});

it('returns error messages in Khmer when asked', function () {
    $response = $this->getJson('/api/v1/does-not-exist', ['Accept-Language' => 'km']);

    $response->assertStatus(404)
        ->assertJsonPath('message', __('errors.not_found', locale: 'km'))
        ->assertHeader('Content-Language', 'km');
});

it('falls back to English for unsupported languages', function () {
    $this->getJson('/api/v1/does-not-exist', ['Accept-Language' => 'fr'])
        ->assertJsonPath('message', __('errors.not_found', locale: 'en'))
        ->assertHeader('Content-Language', 'en');
});

it('has an English and Khmer message for every error code', function (ErrorCode $code) {
    foreach (['en', 'km'] as $locale) {
        $key = $code->translationKey();
        expect(__($key, locale: $locale))->not->toBe($key);
    }
})->with(ErrorCode::cases());
