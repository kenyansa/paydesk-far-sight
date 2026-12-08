<?php

namespace App\Modules\Kyc\Http\Resources;

use App\Models\KycDocument;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\URL;

/**
 * A KYC document as clients see it. The storage path is never exposed: `url`
 * is a signed link that expires after paydesk.kyc.signed_url_ttl_minutes.
 *
 * The signature covers the path only (signed:relative), so the link still
 * validates behind proxies that rewrite the host (nginx, Vite dev proxy).
 *
 * @mixin KycDocument
 */
class KycDocumentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $expiresAt = now()->addMinutes((int) config('paydesk.kyc.signed_url_ttl_minutes'));

        return [
            'id' => $this->id,
            'doc_type' => $this->doc_type->value,
            'original_name' => $this->original_name,
            'mime' => $this->mime,
            'size' => $this->size,
            'status' => $this->status->value,
            'verification_note' => $this->verification_note,
            'reject_reason' => $this->reject_reason,
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'uploaded_at' => $this->created_at?->toIso8601String(),
            'url' => self::signedUrl($this->resource, $expiresAt),
            'url_expires_at' => $expiresAt->toIso8601String(),
        ];
    }

    public static function signedUrl(KycDocument $document, \DateTimeInterface $expiresAt): string
    {
        $path = URL::temporarySignedRoute('kyc.documents.file', $expiresAt, ['document' => $document->id], absolute: false);

        return rtrim((string) config('app.url'), '/').$path;
    }
}
