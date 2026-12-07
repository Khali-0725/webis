<?php

namespace App\Http\Requests\Provider;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates and authorizes incoming data for update work experience before it reaches the API
 * controller.
 */
class UpdateWorkExperienceRequest extends FormRequest
{
    /**
     * Decides whether Laravel should accept validation for this caller before the controller runs.
     */
    public function authorize(): bool
    {
        return $this->user()?->isProvider() ?? false;
    }

    /**
     * Returns Laravel validation rules for work experience input. A failing rule prevents the
     * controller action.
     */
    public function rules(): array
    {
        return [
            'role_title' => ['required', 'string', 'max:150'],
            'employer_name' => ['nullable', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'started_on' => ['required', 'date', 'before_or_equal:today'],
            'ended_on' => ['nullable', 'date', 'after_or_equal:started_on', 'before_or_equal:today'],
        ];
    }
}
