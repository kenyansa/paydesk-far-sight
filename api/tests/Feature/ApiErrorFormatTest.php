<?php

use App\Support\ApiException;
use Illuminate\Support\Facades\Route;

/*
 * Every API error must use one shape: { message, code, errors? } (spec §5).
 * Temporary routes are registered under the API prefix to trigger each case.
 */
beforeEach(function () {
    Route::prefix('api/v1/_test')->group(function () {
        Route::post('/validation', fn () => request()->validate(['phone' => ['required']]));
        Route::get('/api-exception', fn () => throw new ApiException('Merchant is not active.', 'merchant_not_active', 403));
        Route::get('/crash', fn () => throw new RuntimeException('secret internal detail'));
    });
});

it('returns validation errors with field messages', function () {
    $this->postJson('/api/v1/_test/validation')
        ->assertStatus(422)
        ->assertExactJson([
            'message' => 'Validation failed',
            'code' => 'validation_error',
            'errors' => ['phone' => ['The phone field is required.']],
        ]);
});

it('returns a not_found error for unknown API routes', function () {
    $this->getJson('/api/v1/does-not-exist')
        ->assertNotFound()
        ->assertExactJson(['message' => 'Resource not found.', 'code' => 'not_found']);
});

it('renders ApiException with its own code and status', function () {
    $this->getJson('/api/v1/_test/api-exception')
        ->assertForbidden()
        ->assertExactJson(['message' => 'Merchant is not active.', 'code' => 'merchant_not_active']);
});

it('hides internal error details when debug is off', function () {
    config(['app.debug' => false]);

    $this->getJson('/api/v1/_test/crash')
        ->assertStatus(500)
        ->assertExactJson(['message' => 'Server error.', 'code' => 'server_error']);
});
