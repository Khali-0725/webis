<?php

namespace App\Http\Requests\Auth;

use App\Enums\UserRole;
use App\Rules\NoProfanity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates and authorizes incoming data for register before it reaches the API controller.
 */
class RegisterRequest extends FormRequest
{
    /**
     * Decides whether Laravel should accept validation for this caller before the controller runs.
     */
    public function authorize(): bool
    {
        // Only guests may register.
        return $this->user() === null;
    }

    /**
     * Returns Laravel validation rules for register input. A failing rule prevents the controller action.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'min:2', 'max:100', new NoProfanity],
            'last_name' => ['required', 'string', 'min:2', 'max:100', new NoProfanity],
            // `rfc` only, deliberately: `dns` makes registration depend on a live
            // DNS lookup, which fails offline and rejects freshly-registered domains.
            'email' => ['required', 'string', 'email:rfc', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'regex:/^09\d{9}$/'],

            // A visitor may register only as a client or a provider.
            // "admin" is rejected here AND ignored by the service layer.
            'role' => ['required', 'string', Rule::in(UserRole::selfRegisterable())],

            'password' => [
                'required',
                'string',
                'confirmed',
                new \App\Rules\StrongPassword,
            ],

            'accepted_terms' => ['accepted'],
            'accepted_provider_agreement' => ['exclude_unless:role,provider', 'accepted'],
        ] + \App\Services\OptionalProviderDocuments::registrationRules();
    }

    /**
     * Returns replacement messages for selected validation errors shown to the caller.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.regex' => 'Enter a valid Philippine mobile number (e.g. 09171234567).',
            'accepted_provider_agreement.accepted' => 'Accept the Provider Agreement to continue.',
            'role.in' => 'Choose whether you are signing up as a client or a service provider.',
            'accepted_terms.accepted' => 'You must accept the terms of use to create an account.',
        ];
    }

    /**
     * Returns friendly field names for Laravel’s validation messages.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'first_name' => 'first name',
            'last_name' => 'last name',
            'accepted_terms' => 'terms of use',
        ];
    }

    /**
     * Normalizes selected request fields before Laravel applies the rules.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => is_string($this->email) ? mb_strtolower(trim($this->email)) : $this->email,
            'first_name' => is_string($this->first_name) ? trim($this->first_name) : $this->first_name,
            'last_name' => is_string($this->last_name) ? trim($this->last_name) : $this->last_name,
        ]);
    }
}
