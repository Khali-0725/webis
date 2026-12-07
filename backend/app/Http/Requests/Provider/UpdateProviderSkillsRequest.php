<?php

namespace App\Http\Requests\Provider;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates and authorizes incoming data for update provider skills before it reaches the API
 * controller.
 */
class UpdateProviderSkillsRequest extends FormRequest
{
    /**
     * Decides whether Laravel should accept validation for this caller before the controller runs.
     */
    public function authorize(): bool
    {
        return $this->user()?->isProvider() ?? false;
    }

    /**
     * Returns Laravel validation rules for provider skills input. A failing rule prevents the
     * controller action.
     */
    public function rules(): array
    {
        return [
            'skills' => ['present', 'array', 'max:20'],
            'skills.*' => ['string', 'min:2', 'max:100', 'distinct:ignore_case'],
        ];
    }
}
