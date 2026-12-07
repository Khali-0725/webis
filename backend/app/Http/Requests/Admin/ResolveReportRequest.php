<?php

namespace App\Http\Requests\Admin;

use App\Enums\ReportStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates and authorizes incoming data for resolve report before it reaches the API controller.
 */
class ResolveReportRequest extends FormRequest
{
    /**
     * Decides whether Laravel should accept validation for this caller before the controller runs.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Returns Laravel validation rules for resolve report input. A failing rule prevents the
     * controller action.
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in([ReportStatus::Reviewing->value, ReportStatus::Resolved->value, ReportStatus::Dismissed->value])],
            'reason_category' => ['sometimes', 'required', Rule::in(array_keys(\App\Support\DecisionReason::ACCOUNT))],
            'handling_notes' => [$this->has('reason_category') && $this->input('reason_category') !== 'other' ? 'nullable' : 'required', 'string', 'min:10', 'max:2000'],
        ];
    }
}
