<?php

namespace App\Http\Requests\Provider;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates and authorizes incoming data for store availability exception before it reaches the
 * API controller.
 */
class StoreAvailabilityExceptionRequest extends FormRequest
{
    /**
     * Decides whether Laravel should accept validation for this caller before the controller runs.
     */
    public function authorize(): bool
    {
        return $this->user()?->isProvider() ?? false;
    }

    /**
     * Returns Laravel validation rules for availability exception input. A failing rule prevents
     * the controller action.
     */
    public function rules(): array
    {
        return [
            'date' => ['required', 'date', 'after_or_equal:today'],
            'is_closed' => ['required', 'boolean'],
            'start_time' => ['required_if:is_closed,false', 'nullable', 'date_format:H:i'],
            'end_time' => ['required_if:is_closed,false', 'nullable', 'date_format:H:i', 'after:start_time'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }
}
