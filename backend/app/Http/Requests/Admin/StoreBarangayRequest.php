<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates and authorizes incoming data for store barangay before it reaches the API controller.
 */
class StoreBarangayRequest extends FormRequest
{
    /**
     * Decides whether Laravel should accept validation for this caller before the controller runs.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Returns Laravel validation rules for barangay input. A failing rule prevents the controller
     * action.
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'municipality' => ['required', 'string', 'max:100'],
            'province' => ['required', 'string', 'max:100'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ];
    }
}
