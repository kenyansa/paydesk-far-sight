<?php

use App\Http\Controllers\ApiDocsController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// OpenAPI spec and Swagger UI (outside /api/v1: documentation, not an API endpoint).
Route::get('/api/docs', [ApiDocsController::class, 'ui'])->name('api.docs');
Route::get('/api/docs/openapi.yaml', [ApiDocsController::class, 'spec'])->name('api.docs.spec');
