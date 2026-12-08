<?php

namespace App\Modules\Kyc\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\KycDocument;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * GET /kyc/documents/{document}/file?expires=…&signature=…
 *
 * The signature is the authorisation: only the API hands out these links,
 * to the document's owner or an admin, and they expire after a few minutes.
 * No bearer token is needed, so an <img>/<iframe> can load them directly.
 */
class KycFileController extends Controller
{
    public function __invoke(KycDocument $document): StreamedResponse
    {
        $disk = Storage::disk((string) config('paydesk.kyc.disk'));

        abort_unless($disk->exists($document->file_path), 404);

        return $disk->response($document->file_path, $document->original_name, [
            'Content-Type' => $document->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ], 'inline');
    }
}
