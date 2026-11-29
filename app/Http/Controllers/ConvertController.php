<?php

namespace App\Http\Controllers;

use App\Models\ConvertApplication;
use App\Models\SearchIndex;
use App\Services\AccessControl;
use App\Services\ConvertRecordEraser;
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
 * The Converts register: create, edit, review and delete.
 * Mirrors the Nikah and Divorce forms (same wizard components); validation runs in the browser
 * (public/js/umsc-form-kit.js) and again here as the backstop.
 *
 * Status flow, like every other service: submitted -> accomplished (certified) | rejected.
 */
class ConvertController extends Controller
{
    /** A convert under this age needs a parent's or guardian's consent recorded. */
    public const ADULT_AGE = 18;

    private function countries()
    {
        return Cache::rememberForever('countries.list', function () {
            return Countries::select('iso_3166_2', 'name', 'calling_code')->orderBy('name')->get();
        });
    }

    public function create()
    {
        return view('landing.convert', ['countries' => $this->countries()]);
    }

    public function edit($id)
    {
        $application = AccessControl::scopeApplications(ConvertApplication::query())->findOrFail($id);

        if ($application->status === 'accomplished' && ! AccessControl::can('convert.approve')) {
            return redirect()->route('convert.status.applications', 100)
                ->with('error', 'A certified conversion can only be changed by the Director.');
        }

        return view('landing.convert', ['countries' => $this->countries(), 'application' => $application]);
    }

    /** The record as JSON for the quick-view panel. Stays inside the officer's own area. */
    public function details($id): JsonResponse
    {
        $application = AccessControl::scopeApplications(ConvertApplication::query())->findOrFail($id);

        return response()->json($application);
    }

    /* ------------------------------------------------------------------ *
     *  Validation
     * ------------------------------------------------------------------ */

    /** Age in whole years today, from a Y-m-d string; null if it cannot be worked out. */
    public static function ageFrom(?string $dob): ?int
    {
        if (! $dob || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $dob)) {
            return null;
        }

        try {
            return ConvertApplication::ageOn($dob);
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function validateSubmission(Request $request, ?ConvertApplication $existing = null)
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

        $name = ['required', 'string', 'min:2', 'max:150', "regex:/^[\\p{L}][\\p{L} .'’-]*$/u"];
        $place = ['required', 'string', 'max:100'];

        $age = self::ageFrom($request->input('date_of_birth'));
        $isMinor = $age !== null && $age < self::ADULT_AGE;

        $rules = [
            'former_names' => $name,
            'new_names' => ['nullable', 'string', 'min:2', 'max:150', "regex:/^[\\p{L}][\\p{L} .'’-]*$/u"],
            'gender' => ['required', 'in:' . implode(',', array_keys(FormOptions::genders()))],
            'date_of_birth' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after:1900-12-31'],
            'marital_status' => ['required', 'in:' . implode(',', array_keys(FormOptions::maritalStatuses()))],
            'tribe' => $place,
            'occupation' => ['required', 'string', 'max:100'],
            'contact' => ['required', $phone],
            'email' => ['nullable', 'email', 'max:150'],

            'former_religion' => ['required', 'in:' . implode(',', array_keys(FormOptions::formerReligions()))],
            'former_denomination' => ['nullable', 'string', 'max:100'],

            'current_residence' => ['required', 'string', 'max:150'],
            'father_name' => ['nullable', 'string', 'max:150'],
            'mother_name' => ['nullable', 'string', 'max:150'],

            'conversion_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:date_of_birth'],
            'conversion_place' => ['required', 'string', 'max:150'],
            'conversion_reasons' => ['nullable', 'string', 'max:1000'],
            'mosque_name' => ['nullable', 'string', 'max:150'],
            'imam_name' => ['nullable', 'string', 'max:150'],
            'imam_reg' => ['nullable', 'string', 'max:60'],

            'guardian_name' => ['nullable', 'string', 'max:150'],
            'guardian_occupation' => ['nullable', 'string', 'max:100'],
            'guardian_phone' => ['required_with:guardian_name', 'nullable', $phone],
            'guardian_relationship' => ['nullable', 'in:' . implode(',', array_keys(FormOptions::sponsorRelationships()))],
            'guardian_address' => ['nullable', 'string', 'max:200'],
            'guardian_declaration' => ['nullable', 'string', 'max:1000'],

            'family_aware' => ['required', 'in:' . implode(',', array_keys(FormOptions::familyAwareness()))],
            'support_needed' => ['required', 'in:' . implode(',', array_keys(FormOptions::convertSupportNeeds()))],
            'support_notes' => ['nullable', 'string', 'max:500'],

            'declaration_agreement' => ['required', 'in:Yes'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'signatureFile' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ];

        foreach (['district', 'county', 'sub_county', 'parish', 'village'] as $level) {
            $rules[$level] = $place;
        }

        // Identity document: a Ugandan NIN, or a passport / permit for a foreign national.
        $rules['country'] = ['required', 'string', 'size:2'];
        $foreign = $request->filled('country') && $request->input('country') !== 'UG';
        if ($foreign) {
            $rules['id_type'] = ['required', 'in:passport,refugee_id,residence_permit,other'];
            $rules['id_type_other'] = [$request->input('id_type') === 'other' ? 'required' : 'nullable', 'string', 'max:100'];
            $rules['nin'] = ['nullable', 'string', 'min:4', 'max:20', 'regex:/^[A-Za-z0-9][A-Za-z0-9\/-]*$/'];
        } else {
            $rules['nin'] = ['nullable', 'string', 'max:20'];
        }

        // Under 18: somebody with parental authority must have agreed.
        if ($isMinor) {
            $rules['consent_given_by'] = ['required', 'string', 'min:2', 'max:150'];
            $rules['consent_relationship'] = ['required', 'in:' . implode(',', array_keys(FormOptions::consentRelationships()))];
            $rules['consent_phone'] = ['required', $phone];
        }

        // Two Muslim witnesses to the shahada.
        foreach ([1, 2] as $i) {
            $rules["w{$i}_surname"] = $name;
            $rules["w{$i}_given_name"] = $name;
            $rules["w{$i}_nin"] = ['nullable', 'string', 'max:20'];
            $rules["w{$i}_phone"] = ['required', $phone];
            $rules["w{$i}_address"] = ['required', 'string', 'max:200'];
        }

        $validator = Validator::make($request->all(), $rules, [
            'conversion_date.after_or_equal' => 'The date of conversion cannot be before the date of birth.',
            'conversion_date.before_or_equal' => 'The date of conversion cannot be in the future.',
            'date_of_birth.before_or_equal' => 'The date of birth cannot be in the future.',
            'declaration_agreement.in' => 'The convert must confirm that they are entering Islam of their own free will.',
            'declaration_agreement.required' => 'The convert must confirm that they are entering Islam of their own free will.',
            'guardian_phone.required_with' => "Enter the sponsor's telephone number.",
            'consent_given_by.required' => 'Enter the name of the parent or guardian who agreed.',
            'consent_relationship.required' => 'Say how this person is related to the convert.',
            'consent_phone.required' => "Enter the parent or guardian's telephone number.",
        ]);

        $validator->after(function ($v) use ($request, $existing) {
            $w1 = strtoupper(trim((string) $request->input('w1_nin')));
            $w2 = strtoupper(trim((string) $request->input('w2_nin')));
            if ($w1 !== '' && $w1 === $w2) {
                $v->errors()->add('w2_nin', 'The two witnesses must be different people.');
            }

            // The same person cannot be on the register twice by NIN / ID document.
            $nin = strtoupper(trim((string) $request->input('nin')));
            if ($nin !== '' && ! $v->errors()->has('nin')) {
                $dup = ConvertApplication::where('nin', $nin)
                    ->where('status', '!=', 'rejected')
                    ->when($existing, fn ($q) => $q->where('id', '!=', $existing->id))
                    ->first();
                if ($dup) {
                    $v->errors()->add('nin', 'This ID number is already on the register (application ' . $dup->application_id . ').');
                }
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
        $data = $request->except(array_merge(ConvertApplication::PROTECTED_FIELDS, ['is_minor']));

        $data['declaration_agreement'] = $request->input('declaration_agreement') === 'Yes';

        if (($data['country'] ?? 'UG') === 'UG') {
            $data['id_type'] = null;
            $data['id_type_other'] = null;
        } elseif (($data['id_type'] ?? null) !== 'other') {
            $data['id_type_other'] = null;
        }
        $data['nin'] = filled($data['nin'] ?? null) ? strtoupper(trim($data['nin'])) : null;

        // Only the Christian denominations list applies to Christianity; anything else is cleared.
        if (($data['former_religion'] ?? null) !== 'Christianity') {
            $data['former_denomination'] = null;
        }

        // Consent only exists for a convert under 18.
        $age = self::ageFrom($request->input('date_of_birth'));
        if ($age === null || $age >= self::ADULT_AGE) {
            $data['consent_given_by'] = null;
            $data['consent_relationship'] = null;
            $data['consent_phone'] = null;
        }

        if (blank($data['guardian_name'] ?? null)) {
            foreach (['guardian_occupation', 'guardian_phone', 'guardian_relationship', 'guardian_address', 'guardian_declaration'] as $c) {
                $data[$c] = null;
            }
        }

        if (($data['support_needed'] ?? 'none') === 'none') {
            $data['support_notes'] = null;
        }

        // The place of the convert's home, kept as one line for lists and certificates.
        $data['home_address'] = collect([
            $data['village'] ?? null, $data['parish'] ?? null, $data['sub_county'] ?? null,
            $data['county'] ?? null, $data['district'] ?? null,
        ])->filter()->implode(', ');

        // The declaration is made on the day the record is entered unless the form says otherwise.
        $data['declaration_date'] = $data['declaration_date'] ?? $request->input('conversion_date');

        // An Imaam's name and masjid come from their account, whatever the browser sent.
        $officer = AccessControl::user();
        if (AccessControl::role()?->slug === 'imaam' && $officer) {
            $data['imam_name'] = trim($officer->firstname . ' ' . $officer->lastname);
            if (filled($officer->mosque_name)) {
                $data['mosque_name'] = $officer->mosque_name;
            }
        }

        return $data;
    }

    private function searchPayload(ConvertApplication $a): array
    {
        return [
            'module' => 'convert',
            'application_id' => $a->application_id,
            'reference_id' => $a->id,
            'title' => ConvertRecordEraser::searchTitle($a),
            'keywords' => ConvertRecordEraser::searchKeywords($a),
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
            $applicationId = 'CV-UMSC' . Carbon::now()->format('dmy') . random_int(1000000, 9999999);
        } while (ConvertApplication::withTrashed()->where('application_id', $applicationId)->exists());

        $data['application_id'] = $applicationId;
        $data['status'] = 'submitted';
        $data = array_merge($data, AccessControl::officerStamp());

        $stored = [];
        try {
            if ($request->hasFile('photo')) {
                $data['photo_path'] = $stored[] = $request->file('photo')->store('convert/photos', 'public');
            }
            if ($request->hasFile('signatureFile')) {
                $data['signature'] = $stored[] = $request->file('signatureFile')->store('convert/signatures', 'public');
            }

            $application = DB::transaction(function () use ($data) {
                $application = ConvertApplication::create($data);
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

        Helper::auditTrail('create', 'ConvertApplication', $application->id, 'success', null, null,
            'Registered convert application ' . $application->application_id);

        return response()->json([
            'success' => true,
            'message' => 'Conversion application submitted successfully',
            'id' => $application->id,
            'application_id' => $application->application_id,
        ]);
    }

    public function update(Request $request, $id): JsonResponse
    {
        $application = AccessControl::scopeApplications(ConvertApplication::query())->findOrFail($id);

        if ($application->status === 'accomplished' && ! AccessControl::can('convert.approve')) {
            return response()->json([
                'success' => false,
                'message' => 'A certified conversion can only be changed by the Director.',
            ], 403);
        }

        $validator = $this->validateSubmission($request, $application);
        if ($validator->fails()) {
            return $this->validationFailed($validator);
        }

        $data = $this->prepare($request);
        $before = $application->only(['former_names', 'new_names', 'conversion_date']);

        $replaced = [];
        $stored = [];
        if ($request->hasFile('photo')) {
            $data['photo_path'] = $stored[] = $request->file('photo')->store('convert/photos', 'public');
            $replaced[] = $application->photo_path;
        }
        if ($request->hasFile('signatureFile')) {
            $data['signature'] = $stored[] = $request->file('signatureFile')->store('convert/signatures', 'public');
            $replaced[] = $application->signature;
        }

        try {
            DB::transaction(function () use ($application, $data) {
                $application->update($data);
                Helper::syncSearchIndex($this->searchPayload($application->fresh()));
            });
        } catch (\Throwable $e) {
            report($e);
            foreach ($stored as $path) {
                Storage::disk('public')->delete($path);
            }

            return response()->json([
                'success' => false,
                'message' => 'The changes could not be saved. The record is unchanged. Please try again.',
            ], 500);
        }

        // Only now that the new files are safely recorded do the old ones go.
        foreach (array_filter($replaced) as $old) {
            if (collect(ConvertApplication::FILE_ROOTS)->contains(fn ($root) => str_starts_with($old, $root))) {
                Storage::disk('public')->delete($old);
            }
        }

        Helper::auditTrail('update', 'ConvertApplication', $application->id, 'success', $before,
            $application->only(['former_names', 'new_names', 'conversion_date']),
            'Updated convert application ' . $application->application_id);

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
    public function destroy(Request $request, $id, ConvertRecordEraser $eraser): JsonResponse
    {
        $data = $request->validate([
            'reason' => 'required|string|min:5|max:500',
        ], [
            'reason.required' => 'Please say why this application is being deleted.',
            'reason.min' => 'Please give a little more detail (at least 5 characters).',
        ]);

        $application = AccessControl::scopeApplications(ConvertApplication::query())->findOrFail($id);

        $eraser->trash($application, $data['reason']);

        return response()->json([
            'success' => true,
            'message' => 'Application ' . $application->application_id . ' moved to the recycle bin. '
                . 'It can be restored for ' . ConvertRecordEraser::RETENTION_DAYS . ' days.',
        ]);
    }

    /**
     * Director decision: submitted -> accomplished (certified) or rejected (reason required).
     * Certifying also fills in the officer-verification block (who, in what role, when), and
     * dates the decision so the public verification page can say which stage a record is at.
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

        $application = AccessControl::scopeApplications(ConvertApplication::query())->findOrFail($id);
        $old = $application->status;

        // Under an approval workflow? Then this click is a chain action (or a pointer to the case page).
        if ($bridged = \App\Services\Approvals\ApprovalBridge::handle('convert', $application, $new, $request->reason)) {
            return $bridged;
        }

        if ($old !== $new) {
            $officer = AccessControl::user();

            $changes = [
                'status' => $new,
                'reviewed_by' => $officer?->id,
                'approved_at' => $new === 'accomplished' ? now() : null,
                'rejected_at' => $new === 'rejected' ? now() : null,
                'rejection_reason' => $new === 'rejected' ? trim((string) $request->reason) : null,
            ];

            if ($new === 'accomplished') {
                $changes['officer_name'] = $officer ? trim($officer->firstname . ' ' . $officer->lastname) : $application->officer_name;
                $changes['officer_position'] = AccessControl::role()?->name ?? $application->officer_position;
                $changes['verification_date'] = now()->toDateString();
            }

            $application->forceFill($changes)->save();

            SearchIndex::where('module', 'convert')->where('reference_id', $application->id)->update(['status' => $new]);

            Helper::auditTrail(
                'convert.status_changed',
                'convert',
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
