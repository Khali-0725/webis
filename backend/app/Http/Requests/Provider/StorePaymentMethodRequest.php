<?php

namespace App\Http\Requests\Provider;

use App\Enums\PaymentMethodType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

/**
 * Validates and authorizes incoming data for store payment method before it reaches the API
 * controller.
 */
class StorePaymentMethodRequest extends FormRequest
{
    /**
     * Decides whether Laravel should accept validation for this caller before the controller runs.
     */
    public function authorize(): bool
    {
        return $this->user()?->isProvider() ?? false;
    }

    /**
     * Returns Laravel validation rules for payment method input. A failing rule prevents the
     * controller action.
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(PaymentMethodType::supportedValues())],
            'account_name' => ['required', 'string', 'max:150'],
            'account_ref_masked' => ['nullable', 'string', 'max:100'],
            'instructions' => ['nullable', 'string', 'max:1000'],
            'is_default' => ['sometimes', 'boolean'],
            'qr_image' => [
                Rule::requiredIf(fn () => PaymentMethodType::tryFrom((string) $this->input('type'))?->usesQrImage() ?? false),
                'nullable',
                File::types(config('webis.uploads.image_mimes'))->max(config('webis.uploads.image_max_kb')),
            ],
        ];
    }
}
