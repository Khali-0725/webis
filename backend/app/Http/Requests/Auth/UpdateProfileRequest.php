<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use App\Rules\NoProfanity;

/**
 * Validates and authorizes incoming data for update profile before it reaches the API controller.
 */
class UpdateProfileRequest extends FormRequest
{
    /**
     * Decides whether Laravel should accept validation for this caller before the controller runs.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Returns Laravel validation rules for profile input. A failing rule prevents the controller
     * action.
     */
    public function rules(): array
    {
        return [
            'first_name' => ['sometimes', 'required', 'string', 'min:2', 'max:100', new NoProfanity],
            'last_name' => ['sometimes', 'required', 'string', 'min:2', 'max:100', new NoProfanity],
            'phone' => ['sometimes', 'nullable', 'string', 'regex:/^09\d{9}$/'],
            'email' => ['sometimes', 'required', 'string', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($this->user()->id)],
            'address_line' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Normalizes selected request fields before Laravel applies the rules.
     */
    protected function prepareForValidation(): void
    {
        $values = [];
        foreach (['first_name', 'last_name', 'email', 'address_line'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $values[$field] = trim($this->input($field));
            }
        }
        if (isset($values['email'])) {
            $values['email'] = mb_strtolower($values['email']);
        }
        $this->merge($values);
    }
}
