<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;

/**
 * API documentation: the hand-written OpenAPI 3.1 spec and a Swagger UI page
 * for it. Swagger UI is vendored in public/api/docs-assets (no CDN, so the
 * docs work offline during the demo); it sits under /api so the web dev
 * server's proxy serves it too.
 *
 *   GET /api/docs               Swagger UI
 *   GET /api/docs/openapi.yaml  the spec (resources/openapi/openapi.yaml)
 *
 * tests/Feature/ApiDocsTest.php keeps the spec in step with routes/api.php.
 */
class ApiDocsController
{
    public const SPEC_PATH = 'openapi/openapi.yaml';

    public function ui(): Response
    {
        // Relative, so it also loads through the web dev server's /api proxy.
        return response()->view('api-docs', ['specUrl' => '/api/docs/openapi.yaml']);
    }

    public function spec(): Response
    {
        return response(File::get(resource_path(self::SPEC_PATH)), 200, [
            'Content-Type' => 'application/yaml; charset=UTF-8',
            'Cache-Control' => 'no-cache',
        ]);
    }
}
