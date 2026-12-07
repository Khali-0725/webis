<?php

namespace App\Http\Requests\Provider;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates and authorizes incoming data for update provider service areas before it reaches the
 * API controller.
 */
class UpdateProviderServiceAreasRequest extends FormRequest
{
    /**
     * Decides whether Laravel should accept validation for this caller before the controller runs.
     */
    public function authorize(): bool
    {
        return $this->user()?->isProvider() ?? false;
    }

    /**
     * Returns Laravel validation rules for provider service areas input. A failing rule prevents
     * the controller action.
     */
    public function rules(): array
    {
        return [
            'barangay_ids' => ['present', 'array', 'max:41'],
            'barangay_ids.*' => ['integer', 'distinct', 'exists:barangays,id'],
        ];
    }
}
