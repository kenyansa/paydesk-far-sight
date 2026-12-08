<?php

namespace App\Modules\Auth\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * POST /auth/register. `type` picks the path:
 *   private     owner + business (registration_no, kra_pin)
 *   government  officer + entity (entity_code, department)
 *   payer       mobile-app customer, no merchant
 *
 * Must stay in sync with registerSchema in packages/shared.
 */
class RegisterRequest extends FormRequest
{
    /** Kenyan mobile number, 2547XXXXXXXX (CLAUDE.md). */
    public const PHONE_REGEX = '/^2547\d{8}$/';

    /** KRA PIN: letter, 9 digits, letter (e.g. P051234567X). */
    public const KRA_PIN_REGEX = '/^[A-Z]\d{9}[A-Z]$/';

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => strtolower(trim((string) $this->input('email'))),
            'kra_pin' => $this->filled('kra_pin') ? strtoupper(trim((string) $this->input('kra_pin'))) : null,
        ]);
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(['private', 'government', 'payer'])],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email:rfc', 'max:255', 'unique:users,email'],
            'phone' => ['required', 'string', 'regex:'.self::PHONE_REGEX, 'unique:users,phone'],
            'password' => ['required', 'string', Password::min(8)->letters()->numbers()],
            'locale' => ['sometimes', Rule::in(['en', 'sw'])],

            'business_name' => ['required_unless:type,payer', 'prohibited_if:type,payer', 'nullable', 'string', 'max:255'],

            // Private business
            'registration_no' => ['required_if:type,private', 'prohibited_unless:type,private', 'nullable', 'string', 'max:50'],
            'kra_pin' => ['required_if:type,private', 'prohibited_unless:type,private', 'nullable', 'regex:'.self::KRA_PIN_REGEX],

            // Government entity
            'entity_code' => ['required_if:type,government', 'prohibited_unless:type,government', 'nullable', 'string', 'max:50'],
            'department' => ['required_if:type,government', 'prohibited_unless:type,government', 'nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'phone.regex' => __('Use the format 2547XXXXXXXX.'),
            'kra_pin.regex' => __('Use the KRA PIN format, e.g. P051234567X.'),
        ];
    }
}
