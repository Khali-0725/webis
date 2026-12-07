<?php

namespace App\Http\Requests\Auth;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class GoogleAuthRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Only guests may sign in - same rule as RegisterRequest/LoginRequest.
        return $this->user() === null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'credential' => ['required', 'string'],
            'accepted_provider_agreement' => ['exclude_unless:role,provider', 'accepted'],

            // Optional: only the Register page sends it, to say which role a
            // brand-new account should get. Omitted (Login page) means "sign
            // in to an existing account only, never create one."
            'role' => ['nullable', 'string', Rule::in(UserRole::selfRegisterable())],
            'password' => ['sometimes', 'nullable', 'string', 'confirmed', Password::min(8), new \App\Rules\StrongPassword],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'accepted_provider_agreement.accepted' => 'Accept the Provider Agreement to continue.',
            'role.in' => 'Choose whether you are signing up as a client or a service provider.',
        ];
    }
}
