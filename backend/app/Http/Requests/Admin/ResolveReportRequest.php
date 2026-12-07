<?php

namespace App\Http\Requests\Admin;

use App\Enums\ReportStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ResolveReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in([ReportStatus::Reviewing->value, ReportStatus::Resolved->value, ReportStatus::Dismissed->value])],
            'reason_category' => ['sometimes', 'required', Rule::in(array_keys(\App\Support\DecisionReason::ACCOUNT))],
            'handling_notes' => [$this->has('reason_category') && $this->input('reason_category') !== 'other' ? 'nullable' : 'required', 'string', 'min:10', 'max:2000'],
        ];
    }
}
