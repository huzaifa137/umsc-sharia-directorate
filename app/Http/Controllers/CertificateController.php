<?php

namespace App\Http\Controllers;

use App\Http\Requests\CertificateSearchRequest;
use App\Models\ConvertApplication;
use App\Models\DivorceApplication;
use App\Models\GuardianshipApplication;
use App\Models\InheritanceApplication;
use App\Models\NikkahApplication;
use App\Services\AccessControl;
use App\Services\CertificateVerifier;
use Illuminate\Http\Request;

class CertificateController extends Controller
{
    /**
     * One entry per certificate type. This is the single source of truth for
     * which model backs it, which Blade view renders it, what a "ready to
     * certify" record looks like for that module, and which fields are safe
     * for the Director to touch from the quick-edit modal before printing.
     *
     * `completed_status` is a list, not a single value — the status
     * vocabulary is NOT consistent across modules (Nikah uses "approved",
     * most others use "accomplished"), and Guardianship specifically has an
     * extra intermediate "active" status (an ongoing, not-yet-concluded
     * guardianship) that's also certificate-eligible, alongside
     * "accomplished" (a concluded one).
     */
    private const MODULES = [
        'nikah' => [
            'model' => NikkahApplication::class,
            'view' => 'certificates.nikah',
            'label' => 'Nikah (Marriage)',
            'completed_status' => ['approved'],
            'name_fields' => ['groom_given_name', 'groom_surname', 'bride_given_name', 'bride_surname'],
            'name_format' => '%s %s & %s %s',
            'editable_fields' => ['imam_name', 'masjid_name'],
            'search' => ['application_id', 'groom_given_name', 'groom_surname', 'bride_given_name', 'bride_surname', 'masjid_name'],
        ],
        'divorce' => [
            'model' => DivorceApplication::class,
            'view' => 'certificates.divorce',
            'label' => 'Divorce',
            'completed_status' => ['accomplished'],
            'name_fields' => ['groom_given_name', 'groom_surname', 'bride_given_name', 'bride_surname'],
            'name_format' => '%s %s & %s %s',
            'editable_fields' => ['imam_name', 'divorce_place'],
            'search' => ['application_id', 'groom_given_name', 'groom_surname', 'bride_given_name', 'bride_surname'],
        ],
        'inheritance' => [
            'model' => InheritanceApplication::class,
            'view' => 'certificates.inheritance',
            'label' => 'Inheritance',
            'completed_status' => ['accomplished'],
            'name_fields' => ['deceased_name', 'applicant_name'],
            'name_format' => 'Estate of %s (applicant: %s)',
            'editable_fields' => ['place_of_death'],
            'search' => ['application_id', 'deceased_name', 'applicant_name', 'place_of_death'],
        ],
        'guardianship' => [
            'model' => GuardianshipApplication::class,
            'view' => 'certificates.guardianship',
            'label' => 'Guardianship',
            'completed_status' => ['active', 'accomplished'],
            'name_fields' => ['ward_name', 'guardian_name'],
            'name_format' => '%s (guardian: %s)',
            'editable_fields' => ['imam_name', 'mosque_name'],
            'search' => ['application_id', 'ward_name', 'guardian_name'],
        ],
        'convert' => [
            'model' => ConvertApplication::class,
            'view' => 'certificates.convert',
            'label' => 'Convert to Islam',
            'completed_status' => ['accomplished'],
            'name_fields' => ['former_names', 'new_names'],
            'name_format' => '%s (now %s)',
            'editable_fields' => ['conversion_place', 'officer_name'],
            'search' => ['application_id', 'former_names', 'new_names', 'conversion_place'],
        ],
    ];

    /** Read-only view of the type registry, for the verification service. */
    public static function registry(): array
    {
        return self::MODULES;
    }

    /** Most certificates one bulk print may carry; the browser merges them into a single PDF, so keep it sane. */
    public const BULK_PRINT_LIMIT = 100;

    /** Longest value a quick edit may store on a certificate field. */
    private const FIELD_MAX_LENGTH = 150;

    private function guard()
    {
        abort_unless(AccessControl::can('certificates.view'), 403, 'This module is restricted to the Director for Sharia.');
    }

    private function moduleOrFail(string $type): array
    {
        abort_unless(isset(self::MODULES[$type]), 404, 'Unknown certificate type.');

        return self::MODULES[$type];
    }

    /**
     * Applications of one type that actually hold a certificate: completed status only, and only
     * the ones the signed-in officer may see. Every read on this page goes through here, so a
     * record that is pending, rejected or outside the officer's scope can never be previewed,
     * edited or printed by guessing its id.
     */
    private function certified(string $type): \Illuminate\Database\Eloquent\Builder
    {
        $module = $this->moduleOrFail($type);

        return AccessControl::scopeApplications($module['model']::query())
            ->whereIn('status', $module['completed_status']);
    }

    /**
     * The dashboard: certificate type tabs (with counts), filters and the certified records.
     * One GET request and one page, so the URL can be bookmarked or shared.
     */
    public function index(CertificateSearchRequest $request)
    {
        $this->guard();

        $type = $request->certificateType();
        $module = self::MODULES[$type];
        $filters = $request->validated();

        // One cheap COUNT per type for the tabs and the banner.
        $tabs = collect(self::MODULES)->map(fn ($m, $slug) => [
            'slug' => $slug,
            'label' => $m['label'],
            'count' => $this->certified($slug)->count(),
        ])->values();

        $results = $this->filtered($type, $filters)
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 25))
            ->withQueryString();

        return view('admin.certificates', [
            'tabs' => $tabs,
            'type' => $type,
            'typeLabel' => $module['label'],
            'filters' => $filters,
            'filtersActive' => collect($filters)->except(['type', 'per_page'])->filter(fn ($v) => filled($v))->isNotEmpty(),
            'results' => $results,
            'editableFields' => $module['editable_fields'] ?? [],
            'bulkLimit' => self::BULK_PRINT_LIMIT,
        ]);
    }

    /** Applies the dashboard filters to the certified records of one type. */
    private function filtered(string $type, array $f): \Illuminate\Database\Eloquent\Builder
    {
        $query = $this->certified($type);

        foreach (preg_split('/\s+/', trim((string) ($f['q'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $like = '%' . addcslashes($word, '%_\\') . '%';
            $query->where(function ($w) use ($type, $like) {
                foreach (self::MODULES[$type]['search'] as $column) {
                    $w->orWhere($column, 'like', $like);
                }
            });
        }

        // Date filters become ranges, so an index on created_at stays usable.
        $year = $f['year'] ?? null;
        $month = $f['month'] ?? null;
        $day = $f['day'] ?? null;

        if ($year && $month && $day && ! checkdate((int) $month, (int) $day, (int) $year)) {
            return $query->whereRaw('1 = 0');   // e.g. 31 February: no such day, so nothing matches
        }

        if ($year) {
            $start = \Carbon\Carbon::create((int) $year, $month ? (int) $month : 1, $month && $day ? (int) $day : 1)->startOfDay();
            $end = $month ? ($day ? $start->copy()->endOfDay() : $start->copy()->endOfMonth()) : $start->copy()->endOfYear();
            $query->whereBetween('created_at', [$start, $end]);
        } else {
            if ($month) {
                $query->whereMonth('created_at', (int) $month);
            }
            if ($day) {
                $query->whereDay('created_at', (int) $day);
            }
        }

        foreach (['region' => 'officer_region', 'district' => 'officer_district', 'county' => 'officer_county'] as $input => $column) {
            if (filled($f[$input] ?? null)) {
                $query->where($column, 'like', '%' . addcslashes(trim($f[$input]), '%_\\') . '%');
            }
        }

        return $query;
    }

    /**
     * Render one certificate for preview or single-record printing: the same template used for
     * bulk printing, so what the Director previews is identical to what gets printed.
     *
     * Also supplies $certificateNumber and $qrCode to every certificate view, so any template can
     * rely on them. No server-side QR package is installed in this project, so $qrCode is a URL to a
     * free QR-image API rather than a locally generated data URI; swap it for a package (for
     * example simplesoftwareio/simple-qrcode) if offline rendering or privacy ever matters.
     */
    public function preview(string $type, int $id)
    {
        $this->guard();
        $module = $this->moduleOrFail($type);

        // Certified records only: a pending or rejected application has no certificate to print.
        $application = $this->certified($type)->findOrFail($id);

        $certificateNumber = $application->application_id
            ?? ('UMSC-' . strtoupper($type) . '-' . $application->id);

        $verifyUrl = CertificateVerifier::url($type, $application->id);
        $qrCode = 'https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=' . urlencode($verifyUrl);

        Helper::auditTrail('certificate.opened', $type, (int) $application->id, 'success', null, null, "Opened {$module['label']} certificate {$certificateNumber} for printing.");

        return view($module['view'], compact('application', 'certificateNumber', 'qrCode'));
    }

    /**
     * Quick-edit one whitelisted field (single-field endpoint, kept for compatibility).
     * New code should use updateFields(), which saves several fields in one request.
     */
    public function updateField(Request $request, string $type, int $id)
    {
        $request->merge(['fields' => [(string) $request->input('field') => (string) $request->input('value', '')]]);

        return $this->updateFields($request, $type, $id);
    }

    /**
     * Quick-edit a small whitelist of certificate-relevant fields (the officiating Imam, the venue...)
     * straight from the certificates dashboard. All fields are validated first and saved together or
     * not at all, and every change is written to the audit trail with the old and new value.
     */
    public function updateFields(Request $request, string $type, int $id)
    {
        $this->guard();
        $module = $this->moduleOrFail($type);
        $allowed = $module['editable_fields'];

        $request->validate([
            'fields' => ['required', 'array', 'min:1'],
            'fields.*' => ['nullable', 'string', 'max:' . self::FIELD_MAX_LENGTH],
        ]);

        $incoming = collect($request->input('fields'))
            ->map(fn ($v) => trim((string) $v));

        $unknown = $incoming->keys()->diff($allowed);
        if ($unknown->isNotEmpty()) {
            return response()->json([
                'status' => 'error',
                'message' => 'That field is not editable from here: ' . $unknown->implode(', ') . '.',
            ], 422);
        }

        // A certificate field must never be blanked out from here: an empty box means "leave as it is".
        $changes = $incoming->filter(fn ($v) => $v !== '');

        $application = $this->certified($type)->findOrFail($id);
        $old = [];
        $new = [];

        foreach ($changes as $field => $value) {
            if ((string) $application->{$field} !== $value) {
                $old[$field] = $application->{$field};
                $new[$field] = $value;
                $application->{$field} = $value;
            }
        }

        if ($new) {
            $application->save();

            Helper::auditTrail(
                'certificate.fields_updated',
                $type,
                (int) $application->id,
                'success',
                $old,
                $new,
                'Corrected ' . implode(', ', array_keys($new)) . " on {$module['label']} certificate " . ($application->application_id ?? $application->id) . '.'
            );
        }

        return response()->json([
            'status' => 'ok',
            'changed' => (bool) $new,
            'values' => collect($allowed)->mapWithKeys(fn ($f) => [$f => $application->{$f}]),
            'message' => $new ? 'Certificate details saved.' : 'Nothing to change.',
        ]);
    }

    /**
     * The bulk-print landing page: takes a type + list of ids from the dashboard and loads each
     * certificate in a hidden iframe client-side to merge them into one PDF.
     * Only certified records are printed, in the order they were selected.
     */
    public function bulkPrint(Request $request)
    {
        $this->guard();

        $type = (string) $request->query('type');
        $module = $this->moduleOrFail($type);

        $ids = collect(explode(',', (string) $request->query('ids', '')))
            ->map(fn ($id) => (int) $id)->filter()->unique()->values();

        abort_if($ids->isEmpty(), 422, 'No certificates were selected.');
        abort_if($ids->count() > self::BULK_PRINT_LIMIT, 422, 'Select at most ' . self::BULK_PRINT_LIMIT . ' certificates per print.');

        $found = $this->certified($type)->whereIn('id', $ids)->get()->keyBy('id');
        $applications = $ids->map(fn ($id) => $found->get($id))->filter()->values();

        abort_if($applications->isEmpty(), 404, 'None of the selected records has a certificate.');

        Helper::auditTrail('certificate.bulk_print', $type, null, 'success', null, ['ids' => $applications->pluck('id')->all()], "Opened {$applications->count()} {$module['label']} certificates for bulk printing.");

        return view('admin.certificates-bulk-print', [
            'type' => $type,
            'label' => $module['label'],
            'applications' => $applications,
        ]);
    }

    /**
     * Public: what a scanned QR code lands on. No login, rate limited by the
     * route. Shows masked names only, and says plainly when a code is wrong.
     */
    public function verify(Request $request, string $type, int $id)
    {
        abort_unless(in_array($type, CertificateVerifier::types(), true), 404);

        $result = CertificateVerifier::find($type, $id);
        $given = $request->query('c');
        $codeMatches = $result ? CertificateVerifier::codeMatches($type, $id, $given) : false;

        $view = CertificateVerifier::assess($result, [
            'type' => $type,
            'reference' => '',
            'source' => 'link',
            'codeGiven' => filled($given),
            'codeMatches' => $codeMatches,
        ]);

        return $this->renderVerify($result, $type, '', $view);
    }

    /**
     * Public: the "Check a certificate" form on the homepage. Looks a record
     * up by the reference printed on the paper, then shows the same page.
     * Without the authenticity code this can only say "on record", never
     * "verified".
     */
    public function verifyLookup(Request $request)
    {
        $type = (string) $request->query('type', 'nikah');
        abort_unless(in_array($type, CertificateVerifier::types(), true), 404);

        $reference = CertificateVerifier::normalizeReference($request->query('reference', ''));
        $result = $reference !== '' ? CertificateVerifier::findByReference($type, $reference) : null;

        $view = CertificateVerifier::assess($result, [
            'type' => $type,
            'reference' => $reference,
            'source' => 'reference',
            'codeGiven' => false,
            'codeMatches' => false,
            'otherType' => ($reference !== '' && ! $result) ? CertificateVerifier::otherTypeFor($reference, $type) : null,
        ]);

        return $this->renderVerify($result, $type, $reference, $view);
    }

    private function renderVerify(?array $result, string $type, string $reference, array $view)
    {
        return response()
            ->view('certificates.verify', [
                'result' => $result,
                'type' => $type,
                'reference' => $reference,
                'view' => $view,
                'checkedAt' => now(),
            ])
            // A verdict must never be served from a browser or proxy cache.
            ->header('Cache-Control', 'no-store, max-age=0');
    }
}
