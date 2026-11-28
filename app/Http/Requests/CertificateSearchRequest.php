<?php

namespace App\Http\Requests;

use App\Http\Controllers\CertificateController;
use App\Services\AccessControl;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filters of the certificates dashboard. Every field is optional, so a bookmarked or
 * hand-edited URL with a bad value gets a clear validation error instead of an odd query.
 */
class CertificateSearchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return AccessControl::can('certificates.view');
    }

    public function rules(): array
    {
        return [
            'type' => ['nullable', Rule::in(array_keys(CertificateController::registry()))],
            'q' => ['nullable', 'string', 'max:100'],
            'year' => ['nullable', 'integer', 'between:2000,' . (now()->year + 1)],
            'month' => ['nullable', 'integer', 'between:1,12'],
            'day' => ['nullable', 'integer', 'between:1,31'],
            'region' => ['nullable', 'string', 'max:100'],
            'district' => ['nullable', 'string', 'max:100'],
            'county' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', Rule::in([25, 50, 100])],
        ];
    }

    /** The certificate type to show: the chosen one, otherwise the first in the registry. */
    public function certificateType(): string
    {
        return $this->validated('type') ?? array_key_first(CertificateController::registry());
    }
}
