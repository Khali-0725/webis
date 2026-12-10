<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use App\Rules\NoProfanity;

/**
 * Validates and authorizes incoming data for store user before it reaches the API controller.
 */
class StoreUserRequest extends FormRequest
{
    /**
     * Decides whether Laravel should accept validation for this caller before the controller runs.
     */
    public function authorize(): bool
    {
        $actor = $this->user();
        if (! $actor?->isAdmin()) {
            return false;
        }

        return $this->input('role') !== UserRole::Admin->value || $actor->isSuperAdmin();
    }

    /**
     * Returns Laravel validation rules for user input. A failing rule prevents the controller
     * action.
     */
    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'min:2', 'max:100', new NoProfanity],
            'last_name' => ['required', 'string', 'min:2', 'max:100', new NoProfanity],
            'email' => ['required', 'string', 'email:rfc', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'regex:/^09\d{9}$/'],
            'barangay_id' => ['nullable', 'exists:barangays,id'],
            // Super Admin accounts are provisioned outside the public API.
            'role' => ['required', Rule::in($this->user()->isSuperAdmin()
                ? [...UserRole::selfRegisterable(), UserRole::Admin->value] : UserRole::selfRegisterable())],
            ...($this->user()->isSuperAdmin() ? [] : ['status' => ['prohibited']]),
            'password' => ['required', 'string', new \App\Rules\StrongPassword],
        ];
    }

    /**
     * Returns replacement messages for selected validation errors shown to the caller.
     */
    public function messages(): array
    {
        return [
            'phone.regex' => 'Enter a valid Philippine mobile number (e.g. 09171234567).',
        ];
    }

    /**
     * Normalizes selected request fields before Laravel applies the rules.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => is_string($this->email) ? mb_strtolower(trim($this->email)) : $this->email,
        ]);
    }
}
