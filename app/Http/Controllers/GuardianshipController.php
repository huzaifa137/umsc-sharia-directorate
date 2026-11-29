<?php

namespace App\Http\Controllers;

use App\Models\GuardianshipApplication;
use App\Models\SearchIndex;
use App\Services\AccessControl;
use App\Services\GuardianshipRecordEraser;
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
 * The Guardianship register: create, edit, details, review decisions and delete (recycle bin).
 * Mirrors the Nikah, Divorce and Inheritance forms (same wizard components); validation runs in the
 * browser (public/js/umsc-form-kit.js) and again here as the backstop.
 */
class GuardianshipController extends Controller
{
    /** The age at which a minor ward comes of age. */
    public const MAJORITY_AGE = 18;

    /**
     * Upload field => [stored column, folder]. Everything is stored under guardianship/ on the
     * public disk, which is also the only place GuardianshipRecordEraser will delete from.
     */
    private const FILES = [
        'ward_photo' => ['ward_photo_path', 'guardianship/ward_photos'],
        'guardian_photo' => ['guardian_photo_path', 'guardianship/guardian_photos'],
        'birth_certificate' => ['birth_certificate_path', 'guardianship/birth_certificates'],
        'death_certificate' => ['death_certificate_path', 'guardianship/documents'],
        'lc1_letter' => ['lc1_letter_path', 'guardianship/documents'],
        'court_order' => ['court_order_path', 'guardianship/documents'],
        'will_document' => ['will_document_path', 'guardianship/documents'],
    ];

    private function countries()
    {
        return Cache::rememberForever('countries.list', function () {
            return Countries::select('iso_3166_2', 'name', 'calling_code')->orderBy('name')->get();
        });
    }

    public function create()
    {
        return view('landing.guardianship', ['countries' => $this->countries()]);
    }

    public function edit($id)
    {
        $application = AccessControl::scopeApplications(GuardianshipApplication::query())->findOrFail($id);

        if ($this->isFinal($application->status) && ! AccessControl::can('guardianship.approve')) {
            return redirect()->route('guardianship.status.applications', 100)
                ->with('error', 'An approved guardianship can only be changed by the Director.');
        }

        return view('landing.guardianship', ['countries' => $this->countries(), 'application' => $application]);
    }

    /** JSON for the quick-view modal. */
    public function details($id): JsonResponse
    {
        $application = AccessControl::scopeApplications(GuardianshipApplication::query())->findOrFail($id);

        return response()->json($application);
    }

    private function isFinal(?string $status): bool
    {
        return in_array($status, ['accomplished', 'active'], true);
    }

    /* ------------------------------------------------------------------ *
     *  Duplicate check (the form calls this once the ward's name and date of birth are known)
     * ------------------------------------------------------------------ */

    public function checkDuplicate(Request $request): JsonResponse
    {
        $name = trim((string) $request->query('ward_name'));
        $dob = (string) $request->query('ward_dob');
        $except = (int) $request->query('except');

        if ($name === '' || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $dob)) {
            return response()->json(['state' => 'unknown']);
        }

        $existing = $this->duplicateFor($name, $dob, $except);
        if (! $existing) {
            return response()->json(['state' => 'clear']);
        }

        return response()->json([
            'state' => 'duplicate',
            'reference' => $existing->application_id,
            'message' => 'Application ' . $existing->application_id . ' (' . $this->statusLabel($existing->status)
                . ') already covers a ward with this name and date of birth. Open that record instead of registering a second one.',
        ]);
    }

    /** A live (not rejected, not deleted) application for the same ward, anywhere in the country. */
    private function duplicateFor(string $wardName, string $dob, int $exceptId = 0): ?GuardianshipApplication
    {
        return GuardianshipApplication::whereRaw('LOWER(TRIM(ward_name)) = ?', [mb_strtolower(trim($wardName))])
            ->whereDate('ward_dob', $dob)
            ->where('status', '!=', 'rejected')
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->first();
    }

    private function statusLabel(?string $status): string
    {
        return strtolower(FormOptions::guardianshipStatusLabels()[$status] ?? (string) $status);
    }

    /* ------------------------------------------------------------------ *
     *  Validation
     * ------------------------------------------------------------------ */

    private function validateSubmission(Request $request, ?GuardianshipApplication $existing = null)
    {
        // The form sends the chosen powers as one comma-separated field (the form kit has no checkbox groups).
        if ($request->has('powers_csv')) {
            $request->merge(['powers_granted' => array_values(array_filter(array_map('trim', explode(',', (string) $request->input('powers_csv')))))]);
        }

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
        $type = (string) $request->input('guardianship_type');
        $kind = in_array($type, array_keys(FormOptions::guardianshipTypes()), true) ? $type : null;

        // A file field is required on a new record, or on an edit that has nothing stored yet.
        $needsFile = fn (string $input, bool $condition = true) => $condition && ! ($existing && filled($existing->{self::FILES[$input][0]}));
        $image = ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'];
        $document = ['file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'];

        $rules = [
            // The ward
            'ward_name' => $name,
            'ward_gender' => ['required', 'in:male,female'],
            'ward_dob' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after:1900-12-31'],
            'ward_country' => ['required', 'string', 'size:2'],
            'birth_certificate_number' => ['nullable', 'string', 'max:100'],
            'ward_type' => ['required', 'in:' . implode(',', array_keys(FormOptions::wardTypes()))],
            'guardianship_type' => ['required', 'in:' . implode(',', array_keys(FormOptions::guardianshipTypes()))],
            'health_conditions' => [in_array($request->input('ward_type'), ['special_needs'], true) || $kind === 'incapacitated' ? 'required' : 'nullable', 'string', 'min:5', 'max:1000'],
            'ward_education_level' => ['nullable', 'in:' . implode(',', array_keys(FormOptions::educationLevels()))],
            'lives_with_guardian' => ['required', 'in:yes,no'],
            'household_size' => ['nullable', 'integer', 'min:1', 'max:60'],
            'ward_has_property' => ['required', 'in:yes,no'],
            'ward_property_summary' => ['required_if:ward_has_property,yes', 'nullable', 'string', 'min:5', 'max:1000'],

            // Parents
            'father_name' => ['nullable', 'string', 'max:150'],
            'father_status' => ['required', 'in:' . implode(',', array_keys(FormOptions::parentStatuses()))],
            'mother_name' => ['nullable', 'string', 'max:150'],
            'mother_status' => ['required', 'in:' . implode(',', array_keys(FormOptions::parentStatuses()))],

            // The guardian
            'guardian_name' => $name,
            'guardian_gender' => ['required', 'in:male,female'],
            'guardian_dob' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after:1900-12-31'],
            'guardian_country' => ['required', 'string', 'size:2'],
            'guardian_phone' => ['required', $phone],
            'guardian_email' => ['nullable', 'email', 'max:150'],
            'guardian_occupation' => ['nullable', 'string', 'max:150'],
            'guardian_marital_status' => ['required', 'in:' . implode(',', array_keys(FormOptions::guardianMaritalStatuses()))],
            'guardian_tribe' => ['nullable', 'string', 'max:100'],
            'relationship_to_ward' => ['required', 'in:' . implode(',', array_keys(FormOptions::guardianRelationships()))],
            'relationship_detail' => ['required_if:relationship_to_ward,relative,other', 'nullable', 'string', 'max:100'],
            'guardian_plot_number' => ['nullable', 'string', 'max:60'],
            'previous_experience' => ['nullable', 'string', 'max:1000'],
            'criminal_record' => ['required', 'in:yes,no'],
            'criminal_record_details' => ['required_if:criminal_record,yes', 'nullable', 'string', 'min:10', 'max:1000'],
            'health_status' => ['nullable', 'string', 'max:255'],
            'religious_background' => ['nullable', 'string', 'max:1000'],
            'motivation' => ['required', 'string', 'min:10', 'max:1500'],

            // Why and how the guardian is appointed
            'testator_name' => [$kind === 'testamentary' ? 'required' : 'nullable', 'string', 'max:150'],
            'will_date' => [$kind === 'testamentary' ? 'required' : 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'emergency_reason' => [$kind === 'emergency' ? 'required' : 'nullable', 'string', 'min:10', 'max:1000'],
            'family_consent' => ['required', 'in:' . implode(',', array_keys(FormOptions::familyConsent()))],
            'family_consent_notes' => ['required_if:family_consent,no', 'nullable', 'string', 'min:5', 'max:500'],

            // Terms
            'guardianship_duration' => ['required', 'in:' . implode(',', array_keys(FormOptions::guardianshipDurations()))],
            'duration_months' => ['required_if:guardianship_duration,specific_period', 'nullable', 'integer', 'min:1', 'max:240'],
            'reporting_frequency' => ['required', 'in:' . implode(',', array_keys(FormOptions::reportingFrequencies()))],
            'powers_granted' => ['required', 'array', 'min:1'],
            'powers_granted.*' => ['in:' . implode(',', array_keys(FormOptions::guardianshipPowers()))],
            'restrictions' => ['nullable', 'string', 'max:1000'],

            // Authority
            'imam_name' => ['nullable', 'string', 'max:150'],
            'imam_reg_number' => ['nullable', 'string', 'max:60'],
            'mosque_name' => ['nullable', 'string', 'max:150'],
            'qadhi_area' => ['nullable', 'string', 'max:150'],

            // Files
            'ward_photo' => array_merge([$needsFile('ward_photo') ? 'required' : 'nullable'], $image),
            'guardian_photo' => array_merge([$needsFile('guardian_photo') ? 'required' : 'nullable'], $image),
            'birth_certificate' => array_merge([$needsFile('birth_certificate') ? 'required' : 'nullable'], $document),
            'death_certificate' => array_merge([$needsFile('death_certificate', $request->input('ward_type') === 'orphan') ? 'required' : 'nullable'], $document),
            'lc1_letter' => array_merge(['nullable'], $document),
            'court_order' => array_merge(['nullable'], $document),
            'will_document' => array_merge([$needsFile('will_document', $kind === 'testamentary') ? 'required' : 'nullable'], $document),
        ];

        foreach (['guardian'] as $who) {
            $rules["{$who}_district"] = $place;
            foreach (['municipality', 'sub_county', 'parish', 'village'] as $level) {
                $rules["{$who}_{$level}"] = $place;
            }

            $foreign = $request->filled("{$who}_country") && $request->input("{$who}_country") !== 'UG';
            if ($foreign) {
                $rules["{$who}_id_type"] = ['required', 'in:passport,refugee_id,residence_permit,other'];
                $rules["{$who}_id_type_other"] = [$request->input("{$who}_id_type") === 'other' ? 'required' : 'nullable', 'string', 'max:100'];
                $rules["{$who}_nin"] = ['nullable', 'string', 'min:4', 'max:20', 'regex:/^[A-Za-z0-9][A-Za-z0-9\/-]*$/'];
            } else {
                // The NIN is optional: when given, it must still be a valid 14-character NIN.
                $rules["{$who}_nin"] = ['nullable', 'string', 'size:14', 'regex:/^[A-Za-z0-9]{14}$/'];
            }
        }

        foreach ([1, 2] as $i) {
            $rules["witness{$i}_name"] = $name;
            $rules["witness{$i}_nin"] = ['nullable', 'string', 'max:20'];
            $rules["witness{$i}_phone"] = ['required', $phone];
            $rules["witness{$i}_address"] = ['required', 'string', 'max:200'];
        }

        $validator = Validator::make($request->all(), $rules, [
            'ward_dob.before_or_equal' => 'The ward\'s date of birth cannot be in the future.',
            'guardian_dob.before_or_equal' => 'The guardian\'s date of birth cannot be in the future.',
            'relationship_detail.required_if' => 'Say how the guardian is related to the ward, or who they are.',
            'criminal_record_details.required_if' => 'Give the details of the criminal record.',
            'duration_months.required_if' => 'Enter how many months the guardianship should run.',
            'ward_property_summary.required_if' => 'Describe the ward\'s property briefly.',
            'family_consent_notes.required_if' => 'Say what the disagreement is about.',
            'health_conditions.required' => 'Describe the ward\'s condition, so the Directorate can see why care is needed.',
            'guardian_nin.size' => 'A Ugandan NIN has 14 letters and digits.',
            'powers_granted.required' => 'Choose at least one power the guardian will hold.',
            'powers_granted.min' => 'Choose at least one power the guardian will hold.',
            'ward_photo.required' => 'Please upload the ward\'s photograph.',
            'guardian_photo.required' => 'Please upload the guardian\'s photograph.',
            'birth_certificate.required' => 'Upload the ward\'s birth certificate (or ID for an adult ward).',
            'death_certificate.required' => 'Upload the father\'s death certificate for an orphan.',
            'will_document.required' => 'Upload the will that names the guardian.',
        ]);

        // Cross-field sanity checks that cannot be expressed as single-field rules.
        $validator->after(function ($v) use ($request, $existing, $kind) {
            $ward = $this->parseDate($request->input('ward_dob'));
            $guardian = $this->parseDate($request->input('guardian_dob'));
            $wardAge = $ward ? (int) $ward->age : null;
            $guardianAge = $guardian ? (int) $guardian->age : null;

            if ($wardAge !== null && $kind && $kind !== 'incapacitated' && $wardAge >= self::MAJORITY_AGE) {
                $v->errors()->add('ward_dob', 'This ward is already ' . $wardAge . '. Only an incapacitated person can be placed under guardianship after 18.');
            }
            if ($guardianAge !== null && $guardianAge < self::MAJORITY_AGE) {
                $v->errors()->add('guardian_dob', 'A guardian must be at least ' . self::MAJORITY_AGE . ' years old.');
            }
            if ($ward && $guardian && $guardian->gte($ward)) {
                $v->errors()->add('guardian_dob', 'The guardian must be older than the ward.');
            }

            $duration = $request->input('guardianship_duration');
            if ($duration === 'until_majority' && $wardAge !== null && $wardAge >= self::MAJORITY_AGE) {
                $v->errors()->add('guardianship_duration', 'The ward is already an adult, so "until the ward reaches 18" cannot apply.');
            }
            if ($duration === 'indefinite' && $kind && $kind !== 'incapacitated') {
                $v->errors()->add('guardianship_duration', 'Indefinite guardianship applies only to an incapacitated person.');
            }

            if ($request->input('ward_type') === 'orphan' && $request->filled('father_status') && $request->input('father_status') !== 'deceased') {
                $v->errors()->add('father_status', 'An orphan (yatim) is a child whose father has died. Choose another ward type, or correct the father\'s status.');
            }

            $relation = $request->input('relationship_to_ward');
            if ($relation === 'father' && $request->input('father_status') && $request->input('father_status') !== 'alive') {
                $v->errors()->add('relationship_to_ward', 'The father cannot apply as guardian: his status is not "alive".');
            }
            if ($relation === 'mother' && $request->input('mother_status') && $request->input('mother_status') !== 'alive') {
                $v->errors()->add('relationship_to_ward', 'The mother cannot apply as guardian: her status is not "alive".');
            }

            // Nobody can play two roles in one file.
            $nin = fn (string $f) => strtoupper(trim((string) $request->input($f)));
            $nm = fn (string $f) => mb_strtolower(trim((string) $request->input($f)));
            if ($nin('witness1_nin') !== '' && $nin('witness1_nin') === $nin('witness2_nin')) {
                $v->errors()->add('witness2_nin', 'The two witnesses must be different people.');
            }
            foreach ([1, 2] as $i) {
                if ($nin("witness{$i}_nin") !== '' && $nin("witness{$i}_nin") === $nin('guardian_nin')) {
                    $v->errors()->add("witness{$i}_nin", 'The guardian cannot also be a witness.');
                }
            }
            if ($nm('witness1_name') !== '' && $nm('witness1_name') === $nm('witness2_name')) {
                $v->errors()->add('witness2_name', 'The two witnesses must be different people.');
            }
            if ($nm('guardian_name') !== '' && in_array($nm('guardian_name'), [$nm('witness1_name'), $nm('witness2_name')], true)) {
                $v->errors()->add('witness1_name', 'The guardian cannot also be a witness.');
            }

            // One live application per ward.
            if ($request->filled('ward_name') && $ward) {
                $dupe = $this->duplicateFor((string) $request->input('ward_name'), $ward->format('Y-m-d'), $existing?->id ?? 0);
                if ($dupe) {
                    $v->errors()->add('ward_name', 'A guardianship application for this ward already exists (' . $dupe->application_id . ').');
                }
            }
        });

        return $validator;
    }

    private function parseDate($value): ?Carbon
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? Carbon::parse($value)->startOfDay() : null;
    }

    /**
     * The values to store, with everything that does not apply to the chosen answers cleared.
     * (Hidden form fields are not submitted, so on edit a stale value would otherwise survive.)
     */
    private function prepare(Request $request, ?GuardianshipApplication $existing = null): array
    {
        $data = $request->except(GuardianshipApplication::PROTECTED_FIELDS);
        $type = $request->input('guardianship_type');

        // Age is worked out here, never taken from the browser.
        $dob = $this->parseDate($request->input('ward_dob'));
        $data['ward_age'] = $dob ? (int) $dob->age : 0;

        if ($type !== 'testamentary') {
            $data['testator_name'] = null;
            $data['will_date'] = null;
        }
        if ($type !== 'emergency') {
            $data['emergency_reason'] = null;
        }
        if ($request->input('family_consent') !== 'no') {
            $data['family_consent_notes'] = null;
        }
        if ($request->input('ward_has_property') !== 'yes') {
            $data['ward_property_summary'] = null;
        }
        if ($request->input('criminal_record') !== 'yes') {
            $data['criminal_record_details'] = null;
        }
        if (! in_array($request->input('relationship_to_ward'), ['relative', 'other'], true)) {
            $data['relationship_detail'] = null;
        }
        if (! in_array($request->input('ward_type'), ['special_needs'], true) && $type !== 'incapacitated' && ! $request->filled('health_conditions')) {
            $data['health_conditions'] = null;
        }

        // An unknown father or mother has no name to keep.
        foreach (['father', 'mother'] as $parent) {
            if ($request->input("{$parent}_status") === 'unknown' && ! $request->filled("{$parent}_name")) {
                $data["{$parent}_name"] = null;
            }
        }

        $duration = $request->input('guardianship_duration');
        $data['duration_months'] = $duration === 'specific_period' ? (int) $request->input('duration_months') : null;
        $data['powers_granted'] = array_values(array_intersect(
            array_keys(FormOptions::guardianshipPowers()),
            (array) $request->input('powers_granted', [])
        ));

        if (($data['guardian_country'] ?? 'UG') === 'UG') {
            $data['guardian_id_type'] = null;
            $data['guardian_id_type_other'] = null;
        } elseif (($data['guardian_id_type'] ?? null) !== 'other') {
            $data['guardian_id_type_other'] = null;
        }
        $data['guardian_nin'] = filled($request->input('guardian_nin')) ? strtoupper(trim((string) $request->input('guardian_nin'))) : null;

        // The older single-line address stays filled in, for reports and for records read by older screens.
        $data['guardian_address'] = collect([
            $request->input('guardian_plot_number') ? 'Plot ' . trim($request->input('guardian_plot_number')) : null,
            $request->input('guardian_village'), $request->input('guardian_parish'),
            $request->input('guardian_sub_county'), $request->input('guardian_municipality'), $request->input('guardian_district'),
        ])->filter(fn ($p) => filled($p))->implode(', ');

        // When the guardianship ends. "Until 18" is known today; a fixed period starts when it is approved.
        $data['expiry_date'] = match (true) {
            $duration === 'until_majority' && $dob => $dob->copy()->addYears(self::MAJORITY_AGE)->format('Y-m-d'),
            $duration === 'specific_period' && $existing?->approved_at => $existing->approved_at->copy()->addMonths((int) $request->input('duration_months'))->format('Y-m-d'),
            default => null,
        };

        // An Imaam's name and masjid come from their account, whatever the browser sent.
        $officer = AccessControl::user();
        if (AccessControl::role()?->slug === 'imaam' && $officer) {
            $data['imam_name'] = trim($officer->firstname . ' ' . $officer->lastname);
            if (filled($officer->mosque_name)) {
                $data['mosque_name'] = $officer->mosque_name;
            }
        }

        foreach (['ward_name', 'guardian_name', 'father_name', 'mother_name', 'witness1_name', 'witness2_name'] as $f) {
            if (isset($data[$f])) {
                $data[$f] = trim(preg_replace('/\s+/', ' ', (string) $data[$f]));
            }
        }

        return $data;
    }

    private function searchPayload(GuardianshipApplication $a): array
    {
        return [
            'module' => 'guardianship',
            'application_id' => $a->application_id,
            'reference_id' => $a->id,
            'title' => 'Guardianship Application - ' . $a->ward_name,
            'keywords' => implode(' ', array_filter([
                $a->application_id, $a->ward_name, $a->birth_certificate_number,
                $a->father_name, $a->mother_name,
                $a->guardian_name, $a->guardian_nin, $a->guardian_phone, $a->guardian_email,
                $a->imam_name, $a->imam_reg_number, $a->mosque_name, $a->qadhi_area,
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
            $applicationId = 'GUI-UMSC' . Carbon::now()->format('dmy') . random_int(1000000, 9999999);
        } while (GuardianshipApplication::withTrashed()->where('application_id', $applicationId)->exists());

        $data['application_id'] = $applicationId;
        $data['status'] = 'submitted';
        $data = array_merge($data, AccessControl::officerStamp());

        $stored = [];
        try {
            foreach (self::FILES as $input => [$column, $dir]) {
                if ($request->hasFile($input)) {
                    $data[$column] = $stored[] = $request->file($input)->store($dir, 'public');
                }
            }

            $application = DB::transaction(function () use ($data) {
                $application = GuardianshipApplication::create($data);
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

        Helper::auditTrail('create', 'GuardianshipApplication', $application->id, 'success', null, null,
            'Registered guardianship application ' . $application->application_id);

        return response()->json([
            'success' => true,
            'message' => 'Guardianship application submitted successfully',
            'id' => $application->id,
            'application_id' => $application->application_id,
        ]);
    }

    public function update(Request $request, $id): JsonResponse
    {
        $application = AccessControl::scopeApplications(GuardianshipApplication::query())->findOrFail($id);

        if ($this->isFinal($application->status) && ! AccessControl::can('guardianship.approve')) {
            return response()->json([
                'success' => false,
                'message' => 'An approved guardianship can only be changed by the Director.',
            ], 403);
        }

        $validator = $this->validateSubmission($request, $application);
        if ($validator->fails()) {
            return $this->validationFailed($validator);
        }

        $data = $this->prepare($request, $application);
        $keys = ['guardianship_type', 'guardian_name', 'guardianship_duration', 'expiry_date'];
        $before = $application->only($keys);

        $newFiles = [];
        $replaced = [];
        try {
            foreach (self::FILES as $input => [$column, $dir]) {
                if ($request->hasFile($input)) {
                    $new = $request->file($input)->store($dir, 'public');
                    $data[$column] = $newFiles[] = $new;
                    $replaced[] = $application->{$column};
                }
            }

            DB::transaction(function () use ($application, $data) {
                $application->update($data);
                Helper::syncSearchIndex($this->searchPayload($application->fresh()));
            });
        } catch (\Throwable $e) {
            report($e);
            foreach ($newFiles as $path) {
                Storage::disk('public')->delete($path);
            }

            return response()->json([
                'success' => false,
                'message' => 'The changes could not be saved. The record is unchanged. Please try again.',
            ], 500);
        }

        // Only now that the new files are safely recorded do the old ones go.
        foreach (array_filter($replaced) as $old) {
            if (str_starts_with($old, 'guardianship/') && ! str_contains($old, '..')) {
                Storage::disk('public')->delete($old);
            }
        }

        Helper::auditTrail('update', 'GuardianshipApplication', $application->id, 'success', $before,
            $application->fresh()->only($keys),
            'Updated guardianship application ' . $application->application_id);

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
    public function destroy(Request $request, $id, GuardianshipRecordEraser $eraser): JsonResponse
    {
        $data = $request->validate([
            'reason' => 'required|string|min:5|max:500',
        ], [
            'reason.required' => 'Please say why this application is being deleted.',
            'reason.min' => 'Please give a little more detail (at least 5 characters).',
        ]);

        $application = AccessControl::scopeApplications(GuardianshipApplication::query())->findOrFail($id);

        $eraser->trash($application, $data['reason']);

        return response()->json([
            'success' => true,
            'message' => 'Application ' . $application->application_id . ' moved to the recycle bin. '
                . 'It can be restored for ' . GuardianshipRecordEraser::RETENTION_DAYS . ' days.',
        ]);
    }

    /**
     * Director decision: submitted -> accomplished (approved) or rejected (reason required).
     * Dates the decision so the public verification page can say which stage a record is at.
     * ("active" is still accepted: older records and the certificates page use it for an approved guardianship.)
     */
    public function updateStatus(Request $request, $id): JsonResponse
    {
        $request->validate([
            'status' => 'required|in:submitted,pending,accomplished,active,rejected',
            'reason' => 'nullable|string|max:500',
        ]);

        $new = $request->status === 'pending' ? 'submitted' : $request->status;

        if ($new === 'rejected' && strlen(trim((string) $request->reason)) < 5) {
            return response()->json([
                'success' => false,
                'message' => 'Please give a reason for rejecting this application (at least 5 characters).',
            ], 422);
        }

        $application = AccessControl::scopeApplications(GuardianshipApplication::query())->findOrFail($id);
        $old = $application->status;

        // Under an approval workflow? Then this click is a chain action (or a pointer to the case page).
        if ($bridged = \App\Services\Approvals\ApprovalBridge::handle('guardianship', $application, $new, $request->reason)) {
            return $bridged;
        }

        if ($old !== $new) {
            $approving = $this->isFinal($new);

            // A guardian cannot be appointed for a ward who has since come of age, unless the case is about incapacity.
            if ($approving && $application->guardianship_type !== 'incapacitated' && $application->ward_dob
                && (int) $application->ward_dob->age >= self::MAJORITY_AGE) {
                return response()->json([
                    'success' => false,
                    'message' => 'The ward is now over ' . self::MAJORITY_AGE . ', so this guardianship cannot be approved.',
                ], 422);
            }

            $application->forceFill([
                'status' => $new,
                'reviewed_by' => AccessControl::user()?->id,
                'approved_at' => $approving ? ($this->isFinal($old) ? $application->approved_at : now()) : null,
                'rejected_at' => $new === 'rejected' ? now() : null,
                'rejection_reason' => $new === 'rejected' ? trim((string) $request->reason) : null,
            ]);

            // A fixed period starts the day it is approved.
            if ($application->guardianship_duration === 'specific_period') {
                $application->expiry_date = $approving && $application->duration_months
                    ? $application->approved_at->copy()->addMonths((int) $application->duration_months)->format('Y-m-d')
                    : null;
            }

            $application->save();

            SearchIndex::where('module', 'guardianship')->where('reference_id', $application->id)->update(['status' => $new]);

            Helper::auditTrail(
                'guardianship.status_changed',
                'guardianship',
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
