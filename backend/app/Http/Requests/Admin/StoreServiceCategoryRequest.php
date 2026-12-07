<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates and authorizes incoming data for store service category before it reaches the API
 * controller.
 */
class StoreServiceCategoryRequest extends FormRequest
{
    /**
     * Decides whether Laravel should accept validation for this caller before the controller runs.
     */
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    /**
     * Returns Laravel validation rules for service category input. A failing rule prevents the
     * controller action.
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120', 'unique:service_categories,name'],
            'slug' => ['nullable', 'string', 'max:140', 'unique:service_categories,slug'],
            'description' => ['nullable', 'string', 'max:255'],
            'icon' => ['nullable', 'string', 'max:50'],
            'min_price' => ['nullable', 'numeric', 'min:0'],
            'max_price' => ['nullable', 'numeric', 'min:0', 'gte:min_price'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
