<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates and authorizes incoming data for store review before it reaches the API controller.
 */
class StoreReviewRequest extends FormRequest
{
    /**
     * Decides whether Laravel should accept validation for this caller before the controller runs.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Returns Laravel validation rules for review input. A failing rule prevents the controller
     * action.
     */
    public function rules(): array
    {
        return [
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
