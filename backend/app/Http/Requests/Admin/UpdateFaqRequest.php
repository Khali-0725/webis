<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates and authorizes incoming data for update faq before it reaches the API controller.
 */
class UpdateFaqRequest extends FormRequest
{
    /**
     * Decides whether Laravel should accept validation for this caller before the controller runs.
     */
    public function authorize(): bool
    {
        return $this->user()?->isSuperAdmin() ?? false;
    }

    /**
     * Returns Laravel validation rules for faq input. A failing rule prevents the controller
     * action.
     */
    public function rules(): array
    {
        return [
            'question' => ['sometimes', 'required', 'string', 'min:3', 'max:255'],
            'answer' => ['sometimes', 'required', 'string', 'min:3', 'max:10000'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'is_published' => ['sometimes', 'boolean'],
        ];
    }
}
