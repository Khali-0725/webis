<?php

namespace App\Http\Requests\Payment;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\File;

/**
 * Validates and authorizes incoming data for submit payment proof before it reaches the API
 * controller.
 */
class SubmitPaymentProofRequest extends FormRequest
{
    /**
     * Decides whether Laravel should accept validation for this caller before the controller runs.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Returns Laravel validation rules for submit payment proof input. A failing rule prevents the
     * controller action.
     */
    public function rules(): array
    {
        return [
            'proof' => ['required', File::types(config('webis.uploads.image_mimes'))->max(config('webis.uploads.image_max_kb'))],
            'reference_number' => ['required', 'string', 'max:100'],
            'declared_amount' => ['required', 'regex:/^\d{1,8}(?:\.\d{1,2})?$/'],
            'paid_at' => ['nullable', 'date', 'before_or_equal:now'],
        ];
    }
}
