<?php

namespace App\Http\Requests;

use App\Enums\ReportReason;
use App\Models\Booking;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The reporter may only change *what they said* - the reported subject is
 * fixed at submission (file a new report to point at something else).
 */
class UpdateReportRequest extends FormRequest
{
    /**
     * Decides whether Laravel should accept validation for this caller before the controller runs.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Returns Laravel validation rules for report input. A failing rule prevents the controller
     * action.
     */
    public function rules(): array
    {
        return [
            'reason' => ['sometimes', 'required', Rule::in(ReportReason::values())],
            'details' => ['sometimes', 'required', 'string', 'min:10', 'max:2000'],
        ];
    }

    /**
     * Adds validation checks that need the request as a whole or related database records.
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->input('reason') === ReportReason::NonPayment->value
                && (! $this->user()->isProvider() || $this->route('report')?->reportable_type !== Booking::class)) {
                $validator->errors()->add('reason', 'Non-payment reports require your own provider booking.');
            }
        }];
    }
}
