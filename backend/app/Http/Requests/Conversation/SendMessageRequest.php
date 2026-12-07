<?php

namespace App\Http\Requests\Conversation;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates and authorizes incoming data for send message before it reaches the API controller.
 */
class SendMessageRequest extends FormRequest
{
    /**
     * Decides whether Laravel should accept validation for this caller before the controller runs.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Returns Laravel validation rules for send message input. A failing rule prevents the
     * controller action.
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'min:1', 'max:2000'],
            'confirm_override' => ['sometimes', 'boolean'],
        ];
    }
}
