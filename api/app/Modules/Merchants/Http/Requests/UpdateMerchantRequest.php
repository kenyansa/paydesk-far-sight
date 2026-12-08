<?php

namespace App\Modules\Merchants\Http\Requests;

use App\Modules\Auth\Http\Requests\RegisterRequest;
use App\Modules\Merchants\Enums\MerchantType;
use Illuminate\Foundation\Http\FormRequest;

/**
 * PATCH /merchant: partial update of the business details. Which fields are
 * allowed depends on the merchant's type; the type itself never changes.
 * Must stay in sync with updateMerchantSchema in packages/shared.
 */
class UpdateMerchantRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->filled('kra_pin')) {
            $this->merge(['kra_pin' => strtoupper(trim((string) $this->input('kra_pin')))]);
        }
    }

    public function rules(): array
    {
        $private = $this->user()->merchant?->type === MerchantType::Private;

        return [
            'type' => ['prohibited'],
            'business_name' => ['sometimes', 'required', 'string', 'max:255'],
            'registration_no' => $private ? ['sometimes', 'required', 'string', 'max:50'] : ['prohibited'],
            'kra_pin' => $private ? ['sometimes', 'required', 'regex:'.RegisterRequest::KRA_PIN_REGEX] : ['prohibited'],
            'entity_code' => $private ? ['prohibited'] : ['sometimes', 'required', 'string', 'max:50'],
            'department' => $private ? ['prohibited'] : ['sometimes', 'required', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return ['kra_pin.regex' => __('Use the KRA PIN format, e.g. P051234567X.')];
    }
}
