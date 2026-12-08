<?php

namespace App\Modules\Kyc\Http\Requests;

use App\Modules\Kyc\Enums\KycDocType;
use App\Modules\Kyc\KycRequirements;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST /merchant/kyc/documents (multipart): doc_type + file.
 * `mimes` and `mimetypes` both inspect the file's content, not its name.
 */
class UploadKycDocumentRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'doc_type' => ['required', Rule::enum(KycDocType::class)],
            'file' => [
                'required',
                'file',
                'mimes:'.implode(',', KycRequirements::EXTENSIONS),
                'mimetypes:'.implode(',', KycRequirements::MIME_TYPES),
                'max:'.KycRequirements::maxKilobytes(),
            ],
        ];
    }
}
