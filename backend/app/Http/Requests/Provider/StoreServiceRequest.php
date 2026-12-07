<?php

namespace App\Http\Requests\Provider;

use App\Enums\PricingType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates and authorizes incoming data for store service before it reaches the API controller.
 */
class StoreServiceRequest extends FormRequest
{
    /**
     * Decides whether Laravel should accept validation for this caller before the controller runs.
     */
    public function authorize(): bool
    {
        return $this->user()?->isProvider() ?? false;
    }

    /**
     * Returns Laravel validation rules for service input. A failing rule prevents the controller
     * action.
     */
    public function rules(): array
    {
        return [
            'service_category_id' => ['required', 'exists:service_categories,id'],
            'title' => ['required', 'string', 'min:5', 'max:150'],
            'description' => ['required', 'string', 'min:20', 'max:5000'],
            'pricing_type' => ['required', Rule::in(PricingType::values())],
            'price' => ['required_if:pricing_type,fixed,hourly', 'nullable', 'numeric', 'min:0'],
            'min_price' => ['nullable', 'numeric', 'min:0'],
            'max_price' => ['nullable', 'numeric', 'min:0', 'gte:min_price'],
            'duration_minutes' => ['nullable', 'integer', 'min:5', 'max:1440'],
        ];
    }
}
