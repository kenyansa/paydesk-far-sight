<?php

use App\Http\Controllers\ApiDocsController;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;

/*
 * The OpenAPI spec is written by hand, so these tests keep it honest:
 * every /api/v1 route is documented, and nothing documented is missing.
 */

/**
 * "METHOD /path" for each operation in the spec. A small line reader is
 * enough: under `paths:`, paths sit at 2 spaces and methods at 4.
 *
 * @return list<string>
 */
function documentedOperations(): array
{
    $operations = [];
    $inPaths = false;
    $path = null;

    foreach (preg_split('/\R/', File::get(resource_path(ApiDocsController::SPEC_PATH))) as $line) {
        if (preg_match('/^(\S[^:]*):/', $line, $m)) {
            $inPaths = $m[1] === 'paths';

            continue;
        }
        if (! $inPaths) {
            continue;
        }
        if (preg_match('#^  (/\S*):\s*$#', $line, $m)) {
            $path = $m[1];
        } elseif ($path && preg_match('/^    (get|post|put|patch|delete):\s*$/', $line, $m)) {
            $operations[] = strtoupper($m[1]).' '.$path;
        }
    }

    sort($operations);

    return $operations;
}

/** @return list<string> */
function apiRoutes(): array
{
    $routes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => str_starts_with($route->uri(), 'api/v1/'))
        ->flatMap(fn ($route) => collect($route->methods())
            ->reject(fn ($method) => $method === 'HEAD')
            ->map(fn ($method) => $method.' '.substr($route->uri(), strlen('api/v1'))))
        ->values()
        ->all();

    sort($routes);

    return $routes;
}

it('documents every API route, and only real ones', function () {
    expect(documentedOperations())->toBe(apiRoutes());
});

it('serves the spec and Swagger UI without a token', function () {
    $this->get('/api/docs/openapi.yaml')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/yaml; charset=UTF-8')
        ->assertSee('openapi: 3.1.0', false);

    $this->get('/api/docs')
        ->assertOk()
        ->assertSee('/api/docs-assets/swagger-ui-bundle.js', false)
        ->assertSee('/api/docs/openapi.yaml', false);

    expect(File::exists(public_path('api/docs-assets/swagger-ui-bundle.js')))->toBeTrue();
});

it('lists every error code the API can send', function () {
    $spec = File::get(resource_path(ApiDocsController::SPEC_PATH));
    $codes = collect(File::allFiles(app_path()))
        ->flatMap(fn ($file) => preg_match_all("/ApiException\\([^;]*?'([a-z_]+)',\\s*\\d{3}/s", $file->getContents(), $m) ? $m[1] : [])
        ->unique()
        ->reject(fn ($code) => in_array($code, ['http_error', 'server_error'], true))
        ->values();

    expect($codes->count())->toBeGreaterThan(15)
        ->and($codes->reject(fn ($code) => str_contains($spec, "`{$code}`"))->values()->all())->toBe([]);
});
