<?php

namespace App\Modules\Payments\Http\Requests;

use App\Modules\Auth\Http\Requests\RegisterRequest;
use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /payments body. Amount is whole KES (integer, no decimals).
 * Must stay in sync with createPaymentSchema in packages/shared.
 */
class CreatePaymentRequest extends FormRequest
{
    /** Daraja's STK Push ceiling per transaction. */
    public const MAX_AMOUNT = 250_000;

    public function rules(): array
    {
        return [
            'amount' => ['required', 'integer', 'min:1', 'max:'.self::MAX_AMOUNT],
            'payer_phone' => ['required', 'string', 'regex:'.RegisterRequest::PHONE_REGEX],
            'reference' => ['required', 'string', 'max:64'],
            'description' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return ['payer_phone.regex' => __('Use the format 2547XXXXXXXX.')];
    }
}
