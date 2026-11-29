<?php

namespace App\Http\Controllers;

use App\Models\DivorceApplication;
use App\Models\NikkahApplication;
use App\Services\AccessControl;
use App\Models\SearchIndex;
use App\Services\CertificateVerifier;
use App\Services\DivorceRecordEraser;
use App\Support\FormOptions;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Webpatser\Countries\Countries;

/**
 * The Divorce register: create, edit, and look up the marriage being dissolved.
 * Mirrors the Nikah form (same wizard components); validation runs in the browser
 * (public/js/umsc-form-kit.js) and again here as the backstop.
 */
class DivorceController extends Controller
{
    /** Length of the standard iddah (waiting period) after a divorce, in months. */
    public const IDDAH_MONTHS = 3;

    private function countries()
    {
        return Cache::rememberForever('countries.list', function () {
            return Countries::select('iso_3166_2', 'name', 'calling_code')->orderBy('name')->get();
        });
    }

    public function create()
    {
        return view('landing.divorce', ['countries' => $this->countries()]);
    }

    public function edit($id)
    {
        $application = AccessControl::scopeApplications(DivorceApplication::query())->findOrFail($id);

        if ($application->status === 'accomplished' && ! AccessControl::can('divorce.approve')) {
            return redirect()->route('divorce.status.applications', 100)
                ->with('error', 'A finalised divorce can only be changed by the Director.');
        }

        return view('landing.divorce', ['countries' => $this->countries(), 'application' => $application]);
    }

    /* ------------------------------------------------------------------ *
     *  Marriage lookup (used by the form to link a divorce to a Nikah)
     * ------------------------------------------------------------------ */

    public function lookupMarriage(Request $request): JsonResponse
    {
        $reference = strtoupper(trim((string) $request->query('reference')));
        $except = (int) $request->query('except');

        if (! preg_match('/^NK-UMSC[0-9]{6,20}$/', $reference)) {
            return response()->json([
                'state' => 'not_found',
                'message' => 'A Nikah reference looks like NK-UMSC28112637280510. Check it against the certificate.',
            ]);
        }

        $nikah = NikkahApplication::where('application_id', $reference)->first();
        if (! $nikah) {
            return response()->json([
                'state' => 'not_found',
                'message' => 'Check the reference and try again. A record that was deleted cannot be linked.',
            ]);
        }

        if ($nikah->status !== 'approved') {
            return response()->json([
                'state' => 'not_issued',
                'message' => 'Only a marriage with an issued certificate can be dissolved. This one is currently "'
                    . $nikah->status . '". Ask the registering office to finish it first.',
            ]);
        }

        $existing = $this->activeDivorceFor($reference, $except);
        if ($existing) {
            return response()->json([
                'state' => 'already_divorced',
                'message' => 'Application ' . $existing->application_id . ' (' . $this->statusLabel($existing->status)
                    . ') already covers this marriage. Open that record instead of registering a second one.',
            ]);
        }

        $couple = trim($nikah->groom_given_name . ' ' . $nikah->groom_surname) . ' & '
            . trim($nikah->bride_given_name . ' ' . $nikah->bride_surname);

        // A national register: the marriage may have been registered in another district. The
        // officer can still link it, but its personal details are not shown outside their area.
        $inScope = AccessControl::scopeApplications(NikkahApplication::query())->whereKey($nikah->id)->exists();
        if (! $inScope) {
            return response()->json([
                'state' => 'elsewhere',
                'couple' => CertificateVerifier::maskName(trim($nikah->groom_given_name . ' ' . $nikah->groom_surname)) . ' & '
                    . CertificateVerifier::maskName(trim($nikah->bride_given_name . ' ' . $nikah->bride_surname)),
                'message' => 'This marriage was registered outside your area, so its details are not shown. '
                    . 'The reference is valid and will be linked; enter the spouses\' details yourself.',
            ]);
        }

        $registered = $nikah->approved_at ?: $nikah->created_at;

        $fill = ['marriage_date' => $registered ? $registered->format('Y-m-d') : null];
        foreach (['groom' => ['NIN' => 'groomNIN', 'phone' => 'groom_telephone', 'municipality' => 'groom_county', 'plot' => 'groom_plot'],
                  'bride' => ['NIN' => 'brideNIN', 'phone' => 'bride_telephone', 'municipality' => 'bride_county', 'plot' => 'bride_plot']] as $who => $map) {
            foreach (['surname', 'given_name', 'country', 'id_type', 'id_type_other', 'email', 'tribe', 'district', 'sub_county', 'parish', 'village'] as $f) {
                $fill["{$who}_{$f}"] = $nikah->{"{$who}_{$f}"};
            }
            $fill["{$who}_nin"] = $nikah->{$map['NIN']};
            $fill["{$who}_phone"] = $nikah->{$map['phone']};
            $fill["{$who}_municipality"] = $nikah->{$map['municipality']};
            $fill["{$who}_plot_number"] = $nikah->{$map['plot']};
        }

        return response()->json([
            'state' => 'found',
            'reference' => $nikah->application_id,
            'couple' => $couple,
            'registered_on' => $registered ? $registered->format('j F Y') : null,
            'message' => 'The marriage date is taken from the registration date. Correct it if the Nikah was held earlier.',
            'fill' => array_filter($fill, fn ($v) => $v !== null && $v !== ''),
        ]);
    }

    /** An application for this marriage that is still alive (not rejected, not deleted). */
    private function activeDivorceFor(string $reference, int $exceptId = 0): ?DivorceApplication
    {
        return DivorceApplication::where('nikah_reference', $reference)
            ->where('status', '!=', 'rejected')
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->first();
    }

    private function statusLabel(?string $status): string
    {
        return strtolower(FormOptions::divorceStatusLabels()[$status] ?? (string) $status);
    }

    /* ------------------------------------------------------------------ *
     *  Validation
     * ------------------------------------------------------------------ */

    private function validateSubmission(Request $request, ?DivorceApplication $existing = null)
    {
        $phone = function (string $attribute, $value, $fail) {
            if ($value === null || $value === '') {
                return;
            }
            $label = str_replace('_', ' ', $attribute);
            if (! preg_match('/^\+\d{6,15}$/', $value)) {
                return $fail("The {$label} is not a valid phone number.");
            }
            if (str_starts_with($value, '+256') && ! preg_match('/^\+256[2-9]\d{8}$/', $value)) {
                return $fail('A Ugandan telephone number must have 9 digits after +256.');
            }
        };

        $name = ['required', 'string', 'min:2', 'max:100', "regex:/^[\\p{L}][\\p{L} .'’-]*$/u"];
        $place = ['required', 'string', 'max:100'];

        $rules = [
            'nikah_reference' => ['nullable', 'string', 'max:50', 'regex:/^NK-UMSC[0-9]{6,20}$/', function ($attr, $value, $fail) use ($existing) {
                if ($value === null || $value === '') {
                    return;
                }
                $nikah = NikkahApplication::where('application_id', $value)->first();
                if (! $nikah) {
                    return $fail('No Nikah record has this reference.');
                }
                if ($nikah->status !== 'approved') {
                    return $fail('This marriage has no issued certificate yet, so it cannot be dissolved.');
                }
                if ($this->activeDivorceFor($value, $existing?->id ?? 0)) {
                    return $fail('A divorce is already registered for this marriage.');
                }
            }],
            'marriage_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after:1949-12-31'],
            'divorce_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:marriage_date'],

            'divorce_type' => ['required', 'in:' . implode(',', array_keys(FormOptions::divorceTypes()))],
            'talaq_count' => ['required_if:divorce_type,talaq', 'nullable', 'in:1,2,3'],
            'khul_compensation' => ['required_if:divorce_type,khul', 'nullable', 'regex:/^\d{1,3}(,\d{3})*$|^\d+$/'],
            'faskh_ground' => ['required_if:divorce_type,faskh', 'nullable', 'in:' . implode(',', array_keys(FormOptions::faskhGrounds()))],
            'divorce_initiated_by' => ['required', 'in:' . implode(',', array_keys(FormOptions::divorceInitiators()))],
            'divorce_place' => ['required', 'string', 'max:150'],
            'divorce_reason' => ['required', 'string', 'min:10', 'max:1000'],

            'reconciliation_attempted' => ['required', 'in:Yes,No'],
            'reconciliation_details' => ['required_if:reconciliation_attempted,Yes', 'nullable', 'string', 'min:10', 'max:1000'],
            'wife_pregnant' => ['required', 'in:no,yes,unknown'],

            'children_involved' => ['required', 'in:Yes,No'],
            'num_children' => ['required_if:children_involved,Yes', 'nullable', 'integer', 'min:1', 'max:30'],
            'custody_arrangement' => ['required_if:children_involved,Yes', 'nullable', 'string', 'max:100'],
            'child_maintenance' => ['nullable', 'string', 'max:500'],
            'mahr_status' => ['required', 'in:' . implode(',', array_keys(FormOptions::mahrStatus()))],
            'mahr_notes' => ['nullable', 'string', 'max:500'],

            'imam_name' => ['nullable', 'string', 'max:150'],
            'imam_reg' => ['nullable', 'string', 'max:60'],
            'qadhi_area' => ['nullable', 'string', 'max:150'],
            'mosque_name' => ['nullable', 'string', 'max:150'],

            'groomPhoto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'bridePhoto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];

        foreach (['groom', 'bride'] as $who) {
            $rules["{$who}_surname"] = $name;
            $rules["{$who}_given_name"] = $name;
            $rules["{$who}_phone"] = ['required', $phone];
            $rules["{$who}_email"] = ['nullable', 'email', 'max:150'];
            $rules["{$who}_tribe"] = $place;
            foreach (['district', 'municipality', 'sub_county', 'parish', 'village'] as $level) {
                $rules["{$who}_{$level}"] = $place;
            }
            $rules["{$who}_plot_number"] = ['nullable', 'string', 'max:60'];
            $rules["{$who}_country"] = ['required', 'string', 'size:2'];

            $foreign = $request->filled("{$who}_country") && $request->input("{$who}_country") !== 'UG';
            if ($foreign) {
                $rules["{$who}_id_type"] = ['required', 'in:passport,refugee_id,residence_permit,other'];
                $rules["{$who}_id_type_other"] = [$request->input("{$who}_id_type") === 'other' ? 'required' : 'nullable', 'string', 'max:100'];
                $rules["{$who}_nin"] = ['required', 'string', 'min:4', 'max:20', 'regex:/^[A-Za-z0-9][A-Za-z0-9\/-]*$/'];
            } else {
                $rules["{$who}_nin"] = ['nullable', 'string', 'max:20'];
            }
        }

        foreach ([1, 2] as $i) {
            $rules["w{$i}_surname"] = $name;
            $rules["w{$i}_given_name"] = $name;
            $rules["w{$i}_nin"] = ['nullable', 'string', 'max:20'];
            $rules["w{$i}_phone"] = ['required', $phone];
            $rules["w{$i}_address"] = ['required', 'string', 'max:200'];
        }

        $validator = Validator::make($request->all(), $rules, [
            'divorce_date.after_or_equal' => 'The divorce date cannot be before the marriage date.',
            'marriage_date.before_or_equal' => 'The marriage date cannot be in the future.',
            'reconciliation_details.required_if' => 'Say who tried to reconcile the couple and what came of it.',
            'khul_compensation.required_if' => "Enter the khul' compensation (0 if none).",
            'faskh_ground.required_if' => 'Choose the ground for the judicial dissolution.',
            'talaq_count.required_if' => 'Say which talaq this is.',
            'num_children.required_if' => 'Enter the number of children.',
            'custody_arrangement.required_if' => 'Enter the custody arrangement.',
            'groom_nin.required' => "Enter the husband's ID document number.",
            'bride_nin.required' => "Enter the wife's ID document number.",
        ]);

        // Cross-field sanity checks that cannot be expressed as single-field rules.
        $validator->after(function ($v) use ($request) {
            $g = strtoupper(trim((string) $request->input('groom_nin')));
            $b = strtoupper(trim((string) $request->input('bride_nin')));
            if ($g !== '' && $g === $b) {
                $v->errors()->add('bride_nin', 'The husband and wife cannot have the same ID number.');
            }
            $w1 = strtoupper(trim((string) $request->input('w1_nin')));
            $w2 = strtoupper(trim((string) $request->input('w2_nin')));
            if ($w1 !== '' && $w1 === $w2) {
                $v->errors()->add('w2_nin', 'The two witnesses must be different people.');
            }
        });

        return $validator;
    }

    /**
     * The values to store, with everything that does not apply to the chosen answers cleared.
     * (Hidden form fields are not submitted, so on edit a stale value would otherwise survive.)
     */
    private function prepare(Request $request): array
    {
        $data = $request->except(DivorceApplication::PROTECTED_FIELDS);
        unset($data['nikah_reference']);

        $type = $request->input('divorce_type');
        $data['talaq_count'] = $type === 'talaq' ? (int) $request->input('talaq_count') : null;
        $data['khul_compensation'] = $type === 'khul'
            ? (int) preg_replace('/\D/', '', (string) $request->input('khul_compensation')) : null;
        $data['faskh_ground'] = $type === 'faskh' ? $request->input('faskh_ground') : null;

        $data['reconciliation_details'] = $request->input('reconciliation_attempted') === 'Yes'
            ? trim((string) $request->input('reconciliation_details')) : null;

        if ($request->input('children_involved') === 'Yes') {
            $data['num_children'] = (int) $request->input('num_children');
        } else {
            $data['num_children'] = null;
            $data['custody_arrangement'] = null;
            $data['child_maintenance'] = null;
        }

        if (! in_array($request->input('mahr_status'), ['partly_paid', 'unpaid'], true)) {
            $data['mahr_notes'] = null;
        }

        foreach (['groom', 'bride'] as $who) {
            if (($data["{$who}_country"] ?? 'UG') === 'UG') {
                $data["{$who}_id_type"] = null;
                $data["{$who}_id_type_other"] = null;
            } elseif (($data["{$who}_id_type"] ?? null) !== 'other') {
                $data["{$who}_id_type_other"] = null;
            }
        }

        // Iddah: three months from the divorce, or until delivery when the wife is pregnant.
        $data['iddah_end_date'] = ($request->input('wife_pregnant') === 'yes' || ! $request->filled('divorce_date'))
            ? null
            : Carbon::parse($request->input('divorce_date'))->addMonthsNoOverflow(self::IDDAH_MONTHS)->format('Y-m-d');

        // An Imaam's name and masjid come from their account, whatever the browser sent.
        $officer = AccessControl::user();
        if (AccessControl::role()?->slug === 'imaam' && $officer) {
            $data['imam_name'] = trim($officer->firstname . ' ' . $officer->lastname);
            if (filled($officer->mosque_name)) {
                $data['mosque_name'] = $officer->mosque_name;
            }
        }

        // The link to the marriage is always re-derived from the reference, never trusted from input.
        $reference = strtoupper(trim((string) $request->input('nikah_reference')));
        $nikah = $reference !== '' ? NikkahApplication::where('application_id', $reference)->first() : null;
        $data['nikah_reference'] = $nikah?->application_id;
        $data['nikah_application_id'] = $nikah?->id;

        return $data;
    }

    private function searchPayload(DivorceApplication $a): array
    {
        $title = collect([
            trim($a->groom_given_name . ' ' . $a->groom_surname),
            trim($a->bride_given_name . ' ' . $a->bride_surname),
        ])->filter()->implode(' And ');

        return [
            'module' => 'divorce',
            'application_id' => $a->application_id,
            'reference_id' => $a->id,
            'title' => 'Divorce Application - ' . $title,
            'keywords' => implode(' ', array_filter([
                $a->application_id, $a->nikah_reference,
                $a->groom_given_name, $a->groom_surname, $a->groom_nin, $a->groom_phone, $a->groom_email,
                $a->bride_given_name, $a->bride_surname, $a->bride_nin, $a->bride_phone, $a->bride_email,
                $a->imam_name, $a->imam_reg, $a->qadhi_area, $a->mosque_name,
            ])),
            'status' => $a->status,
            'application_date' => optional($a->created_at)->toDateString(),
            'required_role' => 1, // Imaam
        ];
    }

    private function validationFailed($validator): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Please correct the highlighted fields.',
            'errors' => $validator->errors(),
        ], 422);
    }

    /* ------------------------------------------------------------------ *
     *  Save
     * ------------------------------------------------------------------ */

    public function store(Request $request): JsonResponse
    {
        $validator = $this->validateSubmission($request);
        if ($validator->fails()) {
            return $this->validationFailed($validator);
        }

        $data = $this->prepare($request);

        do {
            $applicationId = 'DV-UMSC' . Carbon::now()->format('dmy') . random_int(1000000, 9999999);
        } while (DivorceApplication::withTrashed()->where('application_id', $applicationId)->exists());

        $data['application_id'] = $applicationId;
        $data['status'] = 'submitted';
        $data = array_merge($data, AccessControl::officerStamp());

        $stored = [];
        try {
            foreach (['groom' => ['groomPhoto', 'divorce/groom_photos'], 'bride' => ['bridePhoto', 'divorce/bride_photos']] as $who => [$input, $dir]) {
                if ($request->hasFile($input)) {
                    $data["{$who}_photo_path"] = $stored[] = $request->file($input)->store($dir, 'public');
                } elseif (! empty($data['nikah_application_id'])) {
                    // Reuse the photograph from the Nikah record, as an independent copy so that
                    // erasing one record never breaks the other.
                    $copy = $this->copyNikahPhoto($data['nikah_application_id'], $who, $dir);
                    if ($copy) {
                        $data["{$who}_photo_path"] = $stored[] = $copy;
                    }
                }
            }

            $application = DB::transaction(function () use ($data) {
                $application = DivorceApplication::create($data);
                Helper::syncSearchIndex($this->searchPayload($application));
                return $application;
            });
        } catch (\Throwable $e) {
            report($e);
            foreach ($stored as $path) {
                Storage::disk('public')->delete($path);
            }

            return response()->json([
                'success' => false,
                'message' => 'The application could not be saved. Nothing was recorded; your draft is still on this device. Please try again.',
            ], 500);
        }

        Helper::auditTrail('create', 'DivorceApplication', $application->id, 'success', null, null,
            'Registered divorce application ' . $application->application_id
            . ($application->nikah_reference ? ' for marriage ' . $application->nikah_reference : ''));

        return response()->json([
            'success' => true,
            'message' => 'Divorce application submitted successfully',
            'id' => $application->id,
            'application_id' => $application->application_id,
        ]);
    }

    private function copyNikahPhoto(int $nikahId, string $who, string $dir): ?string
    {
        $nikah = NikkahApplication::find($nikahId);
        $path = $nikah?->{"{$who}_photo_path"};
        if (! $path || ! Storage::disk('public')->exists($path)) {
            return null;
        }

        $target = $dir . '/' . bin2hex(random_bytes(10)) . '.' . pathinfo($path, PATHINFO_EXTENSION);

        return Storage::disk('public')->copy($path, $target) ? $target : null;
    }

    public function update(Request $request, $id): JsonResponse
    {
        $application = AccessControl::scopeApplications(DivorceApplication::query())->findOrFail($id);

        if ($application->status === 'accomplished' && ! AccessControl::can('divorce.approve')) {
            return response()->json([
                'success' => false,
                'message' => 'A finalised divorce can only be changed by the Director.',
            ], 403);
        }

        $validator = $this->validateSubmission($request, $application);
        if ($validator->fails()) {
            return $this->validationFailed($validator);
        }

        $data = $this->prepare($request);
        $before = $application->only(['divorce_type', 'divorce_date', 'nikah_reference']);

        $replaced = [];
        foreach (['groom' => ['groomPhoto', 'divorce/groom_photos'], 'bride' => ['bridePhoto', 'divorce/bride_photos']] as $who => [$input, $dir]) {
            if ($request->hasFile($input)) {
                $new = $request->file($input)->store($dir, 'public');
                $data["{$who}_photo_path"] = $new;
                $replaced[] = $application->{"{$who}_photo_path"};
            }
        }

        try {
            DB::transaction(function () use ($application, $data) {
                $application->update($data);
                Helper::syncSearchIndex($this->searchPayload($application->fresh()));
            });
        } catch (\Throwable $e) {
            report($e);
            foreach (['groom_photo_path', 'bride_photo_path'] as $col) {
                if (isset($data[$col]) && $data[$col] !== $application->getOriginal($col)) {
                    Storage::disk('public')->delete($data[$col]);
                }
            }

            return response()->json([
                'success' => false,
                'message' => 'The changes could not be saved. The record is unchanged. Please try again.',
            ], 500);
        }

        // Only now that the new photos are safely recorded do the old files go.
        foreach (array_filter($replaced) as $old) {
            Storage::disk('public')->delete($old);
        }

        Helper::auditTrail('update', 'DivorceApplication', $application->id, 'success', $before,
            $application->only(['divorce_type', 'divorce_date', 'nikah_reference']),
            'Updated divorce application ' . $application->application_id);

        return response()->json([
            'success' => true,
            'message' => 'Application updated successfully',
            'id' => $application->id,
            'application_id' => $application->application_id,
        ]);
    }

    /* ------------------------------------------------------------------ *
     *  Delete (recycle bin) and review decisions
     * ------------------------------------------------------------------ */

    /** "Delete" moves the record to the recycle bin (reason required); erasing happens there. */
    public function destroy(Request $request, $id, DivorceRecordEraser $eraser): JsonResponse
    {
        $data = $request->validate([
            'reason' => 'required|string|min:5|max:500',
        ], [
            'reason.required' => 'Please say why this application is being deleted.',
            'reason.min' => 'Please give a little more detail (at least 5 characters).',
        ]);

        $application = AccessControl::scopeApplications(DivorceApplication::query())->findOrFail($id);

        $eraser->trash($application, $data['reason']);

        return response()->json([
            'success' => true,
            'message' => 'Application ' . $application->application_id . ' moved to the recycle bin. '
                . 'It can be restored for ' . DivorceRecordEraser::RETENTION_DAYS . ' days.',
        ]);
    }

    /**
     * Director decision: submitted -> accomplished (finalised) or rejected (reason required).
     * Dates the decision so the public verification page can say which stage a record is at.
     */
    public function updateStatus(Request $request, $id): JsonResponse
    {
        $request->validate([
            'status' => 'required|in:submitted,pending,accomplished,rejected',
            'reason' => 'nullable|string|max:500',
        ]);

        $new = $request->status === 'pending' ? 'submitted' : $request->status;

        if ($new === 'rejected' && strlen(trim((string) $request->reason)) < 5) {
            return response()->json([
                'success' => false,
                'message' => 'Please give a reason for rejecting this application (at least 5 characters).',
            ], 422);
        }

        $application = AccessControl::scopeApplications(DivorceApplication::query())->findOrFail($id);
        $old = $application->status;

        // Under an approval workflow? Then this click is a chain action (or a pointer to the case page).
        if ($bridged = \App\Services\Approvals\ApprovalBridge::handle('divorce', $application, $new, $request->reason)) {
            return $bridged;
        }

        if ($old !== $new) {
            // A divorce can only be finalised once the marriage it dissolves is on record.
            if ($new === 'accomplished' && $application->nikah_reference) {
                $marriage = NikkahApplication::where('application_id', $application->nikah_reference)->first();
                if (! $marriage || $marriage->status !== 'approved') {
                    return response()->json([
                        'success' => false,
                        'message' => 'The linked Nikah record ' . $application->nikah_reference
                            . ' no longer has an issued certificate, so this divorce cannot be finalised.',
                    ], 422);
                }
            }

            $application->forceFill([
                'status' => $new,
                'reviewed_by' => AccessControl::user()?->id,
                'approved_at' => $new === 'accomplished' ? now() : null,
                'rejected_at' => $new === 'rejected' ? now() : null,
                'rejection_reason' => $new === 'rejected' ? trim((string) $request->reason) : null,
            ])->save();

            SearchIndex::where('module', 'divorce')->where('reference_id', $application->id)->update(['status' => $new]);

            Helper::auditTrail(
                'divorce.status_changed',
                'divorce',
                (int) $application->id,
                'success',
                ['application_id' => $application->application_id, 'status' => $old],
                ['status' => $new],
                $new === 'rejected' ? 'Rejected. Reason: ' . trim((string) $request->reason) : null
            );
        }

        return response()->json(['success' => true, 'status' => $application->status]);
    }
}
