<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * One validated set of report filters, shared by the on-screen report and the
 * PDF / Excel / CSV exports so a date range or search can never mean one thing
 * on screen and another in the downloaded file.
 */
class ReportFilterRequest extends FormRequest
{
    public const PER_PAGE_OPTIONS = [15, 30, 50];

    public function authorize(): bool
    {
        // Module permission and data scope are enforced by ReportController.
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => 'nullable|string|max:40',
            'q' => 'nullable|string|max:80',
            'district' => 'nullable|string|max:80',
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date|after_or_equal:date_from',
            'sort' => 'nullable|in:newest,oldest',
            'per_page' => 'nullable|integer|in:' . implode(',', self::PER_PAGE_OPTIONS),
        ];
    }

    public function messages(): array
    {
        return [
            'date_to.after_or_equal' => 'The "To" date must be on or after the "From" date.',
            'date_from.date' => 'The "From" date is not a valid date.',
            'date_to.date' => 'The "To" date is not a valid date.',
        ];
    }

    /** Trimmed, defaulted filters. Status is checked against the module by the controller. */
    public function filters(): array
    {
        $v = $this->validated();

        return [
            'status' => trim((string) ($v['status'] ?? '')),
            'q' => trim((string) ($v['q'] ?? '')),
            'district' => trim((string) ($v['district'] ?? '')),
            'date_from' => (string) ($v['date_from'] ?? ''),
            'date_to' => (string) ($v['date_to'] ?? ''),
            'sort' => ($v['sort'] ?? 'newest') === 'oldest' ? 'oldest' : 'newest',
            'per_page' => (int) ($v['per_page'] ?? self::PER_PAGE_OPTIONS[0]),
        ];
    }
}
