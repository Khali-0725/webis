<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * Validates and authorizes incoming data for set password before it reaches the API controller.
 */
class SetPasswordRequest extends FormRequest
{
    /**
     * Decides whether Laravel should accept validation for this caller before the controller runs.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Returns Laravel validation rules for set password input. A failing rule prevents the
     * controller action.
     */
    public function rules(): array
    {
        return [
            'current_password' => $this->user()?->getRawOriginal('password_setup_required') ? ['exclude'] : ['required', 'string', 'current_password:web'],
            'password' => ['required', 'string', 'confirmed', Password::min(8), new \App\Rules\StrongPassword],
        ];
    }
}
