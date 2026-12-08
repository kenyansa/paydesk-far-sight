<?php

namespace App\Modules\Auth\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** POST /auth/verify-otp and /auth/verify-email: a challenge id and its 6-digit code. */
class VerifyOtpRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'challenge_id' => ['required', 'uuid'],
            'code' => ['required', 'string', 'regex:/^\d{6}$/'],
        ];
    }

    public function messages(): array
    {
        return ['code.regex' => __('Enter the 6-digit code.')];
    }
}
