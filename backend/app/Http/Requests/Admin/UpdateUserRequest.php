<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use App\Rules\NoProfanity;

/**
 * Validates and authorizes incoming data for update user before it reaches the API controller.
 */
class UpdateUserRequest extends FormRequest
{
    /**
     * Decides whether Laravel should accept validation for this caller before the controller runs.
     */
    public function authorize(): bool
    {
        $actor = $this->user();
        $target = $this->route('user');
        if (! $actor?->isAdmin() || ! $target instanceof \App\Models\User) {
            return false;
        }

        if ($target->isSuperAdmin()) {
            return false;
        }

        if ($target->role === UserRole::Admin || $this->input('role') === UserRole::Admin->value) {
            return $actor->isSuperAdmin();
        }

        return true;
    }

    /**
     * Returns Laravel validation rules for user input. A failing rule prevents the controller
     * action.
     */
    public function rules(): array
    {
        $userId = $this->route('user')?->id;

        return [
            'first_name' => ['sometimes', 'required', 'string', 'min:2', 'max:100', new NoProfanity],
            'last_name' => ['sometimes', 'required', 'string', 'min:2', 'max:100', new NoProfanity],
            'email' => ['sometimes', 'required', 'string', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($userId)],
            'phone' => ['sometimes', 'nullable', 'string', 'regex:/^09\d{9}$/'],
            'barangay_id' => ['sometimes', 'nullable', 'exists:barangays,id'],
            'role' => ['sometimes', Rule::in($this->user()->isSuperAdmin()
                ? [...UserRole::selfRegisterable(), UserRole::Admin->value] : UserRole::selfRegisterable())],
            ...($this->user()->isSuperAdmin() ? [] : ['status' => ['prohibited']]),
            'password' => ['sometimes', 'nullable', 'string', new \App\Rules\StrongPassword],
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
        $merge = [];

        if (is_string($this->email)) {
            $merge['email'] = mb_strtolower(trim($this->email));
        }


        $this->merge($merge);
    }
}
