<?php

namespace App\Http\Requests\Conversation;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates and authorizes incoming data for store conversation before it reaches the API
 * controller.
 */
class StoreConversationRequest extends FormRequest
{
    /**
     * Decides whether Laravel should accept validation for this caller before the controller runs.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Returns Laravel validation rules for conversation input. A failing rule prevents the
     * controller action.
     */
    public function rules(): array
    {
        return [
            'provider_profile_id' => ['required_without:booking_id', 'nullable', 'exists:provider_profiles,id'],
            'booking_id' => ['required_without:provider_profile_id', 'nullable', 'exists:bookings,id'],
        ];
    }
}
