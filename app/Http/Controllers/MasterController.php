<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Role;
use App\Models\Permission;
use App\Models\SearchIndex;
use App\Services\AccessControl;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use App\Models\DivorceApplication;
use App\Http\Controllers\Helper;
use Webpatser\Countries\Countries;
use App\Models\NikkahApplication;
use App\Models\ConvertApplication;
use App\Models\GuardianshipApplication;
use App\Models\InheritanceApplication;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Validator;
use Illuminate\Http\Request;
use Carbon\Carbon;

class MasterController extends Controller
{
    public function landingHomePage()
    {
        // Public homepage figures. Cached for 10 minutes and wrapped in try/catch
        // so the homepage never breaks if a table is missing or the DB is down.
        $data = Cache::remember('landing.public.data', now()->addMinutes(10), function () {
            try {
                return [
                    'stats' => [
                        'nikah'   => NikkahApplication::count(),
                        'mosques' => \App\Models\Mosque::count(),
                        'fatwas'  => \App\Models\Fatwa::published()->count(),
                    ],
                    'fatwas' => \App\Models\Fatwa::published()
                        ->latest('published_at')
                        ->take(3)
                        ->get(['id', 'title', 'slug', 'category', 'question', 'ruling']),
                ];
            } catch (\Throwable $e) {
                report($e);
                return ['stats' => [], 'fatwas' => collect()];
            }
        });

        return view('landing.index', $data);
    }

    public function nikahRegistration()
    {
        $countries = Cache::rememberForever('countries.list', function () {
            return Countries::select('iso_3166_2', 'name', 'calling_code')
                ->orderBy('name')
                ->get();
        });

        return view('landing.nikah', compact('countries'));
    }

    /**
     * Server-side rules for a NEW nikah application. The form validates the same things in the
     * browser (public/js/umsc-form-kit.js); this is the backstop for anything that skips it.
     */
    private function validateNikahSubmission(Request $request, ?NikkahApplication $existing = null)
    {
        // Phone numbers arrive combined, e.g. +256772123456. Uganda: exactly 9 digits after +256.
        $phone = function (string $attribute, $value, $fail) {
            if ($value === null || $value === '') {
                return; // required-ness is decided per field below
            }
            $label = str_replace('_', ' ', $attribute);
            if (!preg_match('/^\+\d{6,15}$/', $value)) {
                return $fail("The {$label} is not a valid phone number.");
            }
            if (str_starts_with($value, '+256') && !preg_match('/^\+256[2-9]\d{8}$/', $value)) {
                return $fail('A Ugandan telephone number must have 9 digits after +256.');
            }
        };

        $rules = [
            'groom_telephone' => ['required', $phone],
            'bride_telephone' => ['required', $phone],
            'witness1_telephone' => ['required', $phone],
            'witness2_telephone' => ['required', $phone],

            // Dowry: a type, and an amount (cash) or a description (asset), is mandatory
            'dowery_type' => ['required', 'in:cash,asset'],
            'dowery_specify' => ['required', 'string', 'max:255'],

            // Parents' and witnesses' NIN are optional
            'groom_father_nin' => ['nullable', 'string', 'max:20'],
            'groomMotherNIN' => ['nullable', 'string', 'max:20'],
            'brideFatherNIN' => ['nullable', 'string', 'max:20'],
            'brideMotherNIN' => ['nullable', 'string', 'max:20'],
            'witness1_nin' => ['nullable', 'string', 'max:20'],
            'witness2_nin' => ['nullable', 'string', 'max:20'],

            'groomMotherTribe' => ['nullable', 'string', 'max:100'],
            'brideMotherTribe' => ['nullable', 'string', 'max:100'],

            // Photographs: required for a new record, optional on edit when one is already stored
            'groomPhoto' => [
                ($existing && $existing->groom_photo_path) ? 'nullable' : 'required',
                'image', 'mimes:jpg,jpeg,png,webp', 'max:5120',
            ],
            'bridePhoto' => [
                ($existing && $existing->bride_photo_path) ? 'nullable' : 'required',
                'image', 'mimes:jpg,jpeg,png,webp', 'max:5120',
            ],
        ];

        if ($request->input('dowery_type') === 'cash') {
            $rules['dowery_specify'][] = function ($attribute, $value, $fail) {
                $amount = (int) preg_replace('/\D/', '', (string) $value);
                if (!preg_match('/^\d{1,3}(,\d{3})*$|^\d+$/', (string) $value) || $amount < 1 || $amount > 999999999999) {
                    $fail('Enter the dowry amount in UGX as a number greater than zero.');
                }
            };
        }

        // A non-Ugandan spouse gives a passport / refugee / permit number instead of a NIN
        foreach (['groom' => 'groomNIN', 'bride' => 'brideNIN'] as $who => $numberField) {
            $foreign = $request->filled("{$who}_country") && $request->input("{$who}_country") !== 'UG';

            if ($foreign) {
                $rules["{$who}_id_type"] = ['required', 'in:passport,refugee_id,residence_permit,other'];
                $rules["{$who}_id_type_other"] = [
                    $request->input("{$who}_id_type") === 'other' ? 'required' : 'nullable', 'string', 'max:100',
                ];
                $rules[$numberField] = ['required', 'string', 'min:4', 'max:20', 'regex:/^[A-Za-z0-9][A-Za-z0-9\/-]*$/'];
            } else {
                $rules[$numberField] = ['nullable', 'string', 'max:20'];
            }
        }

        return Validator::make($request->all(), $rules, [
            'dowery_specify.required' => $request->input('dowery_type') === 'asset'
                ? 'Describe the dowry asset.'
                : 'Enter the dowry amount.',
            'groom_id_type.required' => 'Choose the groom\'s ID document.',
            'bride_id_type.required' => 'Choose the bride\'s ID document.',
            'groomNIN.required' => 'Enter the groom\'s ID document number.',
            'brideNIN.required' => 'Enter the bride\'s ID document number.',
        ]);
    }

    public function saveNikahApplication(Request $request)
    {
        $validator = $this->validateNikahSubmission($request);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Please correct the highlighted fields.',
                'errors' => $validator->errors(),
            ], 422);
        }

        // 1. Remove unwanted inputs
        $data = $request->except([
            '_token',
            'application_id',
            'groomPhoto',
            'bridePhoto',
        ]);

        // An Imaam's name and masjid come from his account, whatever the browser sent.
        $officer = AccessControl::user();
        if (AccessControl::role()?->slug === 'imaam' && $officer) {
            $data['imam_name'] = trim($officer->firstname . ' ' . $officer->lastname);
            if (filled($officer->mosque_name)) {
                $data['masjid_name'] = $officer->mosque_name;
            }
        }

        // 2. Generate Application ID
        $datePart = Carbon::now()->format('dmy'); // 260109
        $randomPart = random_int(1000000, 9999999); // 0551164-like
        $data['application_id'] = 'NK-UMSC' . $datePart . $randomPart;

        // 2b. Record who registered this Nikah and where they are stationed,
        // so role-based visibility (Imaam/County Sheikh/District Khadhi) works.
        $data = array_merge($data, AccessControl::officerStamp());

        // 3. Handle Groom Photo
        if ($request->hasFile('groomPhoto')) {
            $data['groom_photo_path'] = $request
                ->file('groomPhoto')
                ->store('nikkah/grooms', 'public');
        }

        // 4. Handle Bride Photo
        if ($request->hasFile('bridePhoto')) {
            $data['bride_photo_path'] = $request
                ->file('bridePhoto')
                ->store('nikkah/brides', 'public');
        }

        // 5. Store Application
        $application = NikkahApplication::create($data);

        $title = collect([
            trim($application->groom_given_name . ' ' . $application->groom_surname),
            trim($application->bride_given_name . ' ' . $application->bride_surname),
        ])->filter()->implode(' And ');

        Helper::syncSearchIndex([
            'module' => 'nikah',
            'application_id' => $application->application_id,
            'reference_id' => $application->id,
            'title' => 'Nikah Application - ' . $title,
            'keywords' => implode(' ', array_filter([
                $application->application_id,

                // Groom
                $application->groom_given_name,
                $application->groom_surname,
                $application->groomNIN,
                $application->groom_email,

                // Bride
                $application->bride_given_name,
                $application->bride_surname,
                $application->brideNIN,
                $application->bride_email,

                // Groom's Father
                $application->groom_father_given_name,
                $application->groom_father_surname,
                $application->groom_father_nin,
                $application->groomFatherDistrict,

                // Groom's Mother
                $application->groom_mother_given_name,
                $application->groom_mother_surname,
            ])),

            'status' => $application->status,
            'application_date' => @$application->created_at->toDateString(),
            'required_role' => 1, // Imaam
        ]);

        // 6. Return success (adjust as needed)
        return response()->json([
            'success' => true,
            'message' => 'Nikkah application submitted successfully',
            'id' => $application->id, // ✅ ADD THIS
            'application_id' => $application->application_id,
        ]);
    }

    public function divorceApplication()
    {
        $countries = Cache::rememberForever('countries.list', function () {
            return Countries::select('iso_3166_2', 'name')
                ->orderBy('name')
                ->get();
        });

        return view('divorce.divorce-application', compact('countries'));
    }

    public function saveDivorceApplication(Request $request)
    {
        DB::beginTransaction();

        try {
            $data = $request->except(['groomPhoto', 'bridePhoto']);

            // Generate Application ID (DV-UMSC)
            $datePart = Carbon::now()->format('dmy');
            $randomPart = random_int(1000000, 9999999);
            $data['application_id'] = 'DV-UMSC' . $datePart . $randomPart;
            $data['status'] = 'submitted';
            $data = array_merge($data, AccessControl::officerStamp());

            // Store photos
            if ($request->hasFile('groomPhoto')) {
                $data['groom_photo_path'] = $request
                    ->file('groomPhoto')
                    ->store('divorce/groom_photos', 'public');
            }

            if ($request->hasFile('bridePhoto')) {
                $data['bride_photo_path'] = $request
                    ->file('bridePhoto')
                    ->store('divorce/bride_photos', 'public');
            }

            $application = DivorceApplication::create($data);

            Helper::syncSearchIndex([
                'module' => 'divorce',
                'application_id' => $application->application_id,
                'reference_id' => $application->id,
                'title' => 'Divorce Application - ' .
                    trim($application->groom_given_name . ' ' . $application->groom_surname),

                'keywords' => implode(' ', array_filter([
                    // Application
                    $application->application_id,

                    // Groom
                    $application->groom_given_name,
                    $application->groom_surname,
                    $application->groom_nin,
                    $application->groom_phone,
                    $application->groom_email,

                    // Bride
                    $application->bride_given_name,
                    $application->bride_surname,
                    $application->bride_nin,
                    $application->bride_phone,
                    $application->bride_email,

                    // Imam / Mosque
                    $application->imam_name,
                    $application->imam_reg,
                    $application->qadhi_area,
                    $application->mosque_name,
                ])),

                'status' => $application->status,
                'application_date' => $application->created_at->toDateString(),
                'required_role' => 1, // Imaam
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'application_id' => $application->application_id,
                'message' => 'Divorce application submitted successfully'
            ]);

        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json([
                'success' => true,
                'application_id' => $application->application_id,
                'message' => 'Divorce Application Submitted'
            ]);
        }
    }

    public function saveUpdatedDivorceApplication(Request $request)
    {
        dd($request->all());
    }

    public function inheritanceApplication()
    {
        return view('inheritance.inheritance-application');
    }

    public function saveInheritanceApplication(Request $request)
    {
        // Ensure AJAX request
        if (!$request->ajax()) {
            abort(403);
        }

        // Validate request
        $validated = $request->validate([
            // Deceased
            'deceased_name' => 'required|string|max:255',
            'gender' => 'required|string',
            'date_of_death' => 'required|date',
            'place_of_death' => 'required|string|max:255',
            'cause_of_death' => 'nullable|string|max:255',
            'deceased_nin' => 'required|string|max:30',
            'marital_status' => 'required|string',
            'occupation' => 'nullable|string|max:255',
            'last_residence' => 'required|string',

            // Applicant
            'applicant_name' => 'required|string|max:255',
            'relationship' => 'required|string|max:100',
            'applicant_nin' => 'required|string|max:30',
            'applicant_phone' => 'required|string|max:20',

            // Estate
            'total_estate_value' => 'required|numeric',
            'outstanding_debts' => 'nullable|numeric',
            'funeral_expenses' => 'required|numeric',
            'unpaid_zakat' => 'nullable|numeric',
            'other_liabilities' => 'nullable|numeric',

            // Properties
            'property_type.*' => 'required|string',
            'property_description.*' => 'required|string',
            'property_value.*' => 'required|numeric',
            'property_location.*' => 'nullable|string',

            // Heirs
            'sons_count' => 'required|integer|min:0',
            'daughters_count' => 'required|integer|min:0',
            'father_alive' => 'required',
            'mother_alive' => 'required',
            'full_brothers' => 'nullable|integer|min:0',
            'full_sisters' => 'nullable|integer|min:0',
            'uterine_brothers' => 'nullable|integer|min:0',
            'uterine_sisters' => 'nullable|integer|min:0',
            'pregnant_heir' => 'required',
            'minor_heirs' => 'required',

            // Verification
            'imam_name' => 'required|string|max:255',
            'imam_reg_number' => 'nullable|string|max:100',
            'mosque_name' => 'required|string|max:255',

            // Upload
            'death_certificate' => 'required|file|mimes:pdf,jpg,jpeg,png|max:2048',
        ]);

        DB::beginTransaction();

        try {
            /* ===========================
             | Upload Death Certificate
             =========================== */
            $certificatePath = $request->file('death_certificate')
                ->store('death_certificates', 'public');

            /* ===========================
             | Create Application
             =========================== */

            $applicationId = 'INH-UMSC' . Carbon::now()->format('dmy') . random_int(1000000, 9999999);

            $application = InheritanceApplication::create(array_merge([
                'application_id' => $applicationId,
                'status' => 'submitted',

                'deceased_name' => $request->deceased_name,
                'gender' => $request->gender,
                'date_of_death' => $request->date_of_death,
                'place_of_death' => $request->place_of_death,
                'cause_of_death' => $request->cause_of_death,
                'deceased_nin' => $request->deceased_nin,
                'marital_status' => $request->marital_status,
                'occupation' => $request->occupation,
                'last_residence' => $request->last_residence,

                'applicant_name' => $request->applicant_name,
                'relationship' => $request->relationship,
                'applicant_nin' => $request->applicant_nin,
                'applicant_phone' => $request->applicant_phone,

                'total_estate_value' => $request->total_estate_value,
                'outstanding_debts' => $request->outstanding_debts,
                'funeral_expenses' => $request->funeral_expenses,
                'unpaid_zakat' => $request->unpaid_zakat,
                'other_liabilities' => $request->other_liabilities,

                'death_certificate_path' => $certificatePath,
            ], AccessControl::officerStamp()));

            /* ===========================
             | Save Properties
             =========================== */
            foreach ($request->property_type as $index => $type) {
                $application->properties()->create([
                    'type' => $type,
                    'description' => $request->property_description[$index],
                    'value' => $request->property_value[$index],
                    'location' => $request->property_location[$index] ?? null,
                ]);
            }

            /* ===========================
             | Save Heirs
             =========================== */
            $application->heirs()->create([
                'spouse_name' => $request->spouse_name,
                'spouse_nin' => $request->spouse_nin,
                'sons_count' => $request->sons_count,
                'daughters_count' => $request->daughters_count,
                'father_alive' => $request->father_alive,
                'father_name' => $request->father_name,
                'mother_alive' => $request->mother_alive,
                'mother_name' => $request->mother_name,
                'full_brothers' => $request->full_brothers ?? 0,
                'full_sisters' => $request->full_sisters ?? 0,
                'uterine_brothers' => $request->uterine_brothers ?? 0,
                'uterine_sisters' => $request->uterine_sisters ?? 0,
                'pregnant_heir' => $request->pregnant_heir,
                'minor_heirs' => $request->minor_heirs,
            ]);

            /* ===========================
             | Save Verification
             =========================== */
            $application->verification()->create([
                'imam_name' => $request->imam_name,
                'imam_reg_number' => $request->imam_reg_number,
                'mosque_name' => $request->mosque_name,
                'verification_date' => now(),
            ]);

            Helper::syncSearchIndex([
                'module' => 'inheritance',
                'application_id' => $application->application_id,
                'reference_id' => $application->id,
                'title' => 'Inheritance Application - ' . $application->deceased_name,
                'keywords' => implode(' ', array_filter([
                    $application->application_id,

                    // Deceased
                    $application->deceased_name,
                    $application->place_of_death,
                    $application->cause_of_death,
                    $application->deceased_nin,
                    $application->last_residence,

                    // Applicant
                    $application->applicant_name,
                    $application->applicant_phone,
                ])),

                'status' => $application->status,
                'application_date' => $application->created_at->toDateString(),
                'required_role' => 1,
            ]);

            DB::commit();

            /* ===========================
             | AJAX SUCCESS RESPONSE
             =========================== */
            return response()->json([
                'success' => true,
                'reference' => $application->application_id,
                'redirect_url' => route('inheritance.dashboard'),
            ]);

        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Failed to submit application',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function guardianshipApplication()
    {
        $countries = Cache::rememberForever('countries.list', function () {
            return Countries::select('iso_3166_2', 'name', 'calling_code')
                ->orderBy('name')
                ->get();
        });

        return view('guardianship.guardianship-application', compact(['countries']));
    }

    public function saveguardianshipApplication(Request $request)
    {
        // Validate the request
        $validated = $request->validate([
            // Ward Details
            'ward_name' => 'required|string|max:255',
            'ward_gender' => 'required|in:male,female',
            'ward_dob' => 'required|date',
            'ward_age' => 'required|integer|min:0',
            'birth_certificate_number' => 'nullable|string|max:255',
            'ward_type' => 'required|in:orphan,abandoned,special_needs,normal',
            'guardianship_type' => 'required|in:minor,incapacitated,testamentary,emergency',
            'health_conditions' => 'nullable|string',
            'ward_education_level' => 'nullable|in:none,nursery,primary,secondary,vocational,university',
            'ward_photo' => 'required|image|max:2048',

            // Parental Information
            'father_name' => 'required|string|max:255',
            'father_status' => 'required|in:alive,deceased,unknown,incapacitated',
            'mother_name' => 'nullable|string|max:255',
            'mother_status' => 'required|in:alive,deceased,unknown,incapacitated',
            'birth_certificate' => 'required|file|mimes:jpg,jpeg,png,pdf|max:2048',

            // Guardian Applicant Details
            'guardian_name' => 'required|string|max:255',
            'guardian_gender' => 'nullable|in:male,female',
            'guardian_dob' => 'required|date',
            'guardian_nin' => 'required|string|max:255',
            'relationship_to_ward' => 'required|in:father,mother,relative,other',
            'guardian_phone' => 'required|string|max:20',
            'guardian_address' => 'required|string',
            'previous_experience' => 'nullable|string',
            'criminal_record' => 'required|in:yes,no',
            'health_status' => 'nullable|string|max:255',
            'religious_background' => 'nullable|string',
            'motivation' => 'required|string',
            'guardian_photo' => 'required|image|max:2048',

            // Guardianship Terms
            'guardianship_duration' => 'required|in:until_majority,specific_period,indefinite',
            'reporting_frequency' => 'nullable|in:monthly,quarterly,annually,none',
            'powers_granted' => 'nullable|array',
            'restrictions' => 'nullable|string',

            // Verification
            'imam_name' => 'nullable|string|max:255',
            'imam_reg_number' => 'nullable|string|max:255',
            'mosque_name' => 'nullable|string|max:255',

            // Witnesses
            'witness1_name' => 'nullable|string|max:255',
            'witness1_nin' => 'nullable|string|max:255',
            'witness2_name' => 'nullable|string|max:255',
            'witness2_nin' => 'nullable|string|max:255',
        ]);

        // Handle file uploads
        $wardPhotoPath = null;
        $birthCertificatePath = null;
        $guardianPhotoPath = null;

        if ($request->hasFile('ward_photo')) {
            $wardPhotoPath = $request->file('ward_photo')->store('guardianship/ward_photos', 'public');
        }

        if ($request->hasFile('birth_certificate')) {
            $birthCertificatePath = $request->file('birth_certificate')->store('guardianship/birth_certificates', 'public');
        }

        if ($request->hasFile('guardian_photo')) {
            $guardianPhotoPath = $request->file('guardian_photo')->store('guardianship/guardian_photos', 'public');
        }

        $applicationId = 'GUI-UMSC' . Carbon::now()->format('dmy') . random_int(1000000, 9999999);
        // Prepare data for database
        $applicationData = [
            // Ward Details
            'application_id' => $applicationId,
            'ward_name' => $validated['ward_name'],
            'ward_gender' => $validated['ward_gender'],
            'ward_dob' => $validated['ward_dob'],
            'ward_age' => $validated['ward_age'],
            'birth_certificate_number' => $validated['birth_certificate_number'] ?? null,
            'ward_type' => $validated['ward_type'],
            'guardianship_type' => $validated['guardianship_type'],
            'health_conditions' => $validated['health_conditions'] ?? null,
            'ward_education_level' => $validated['ward_education_level'] ?? null,
            'ward_photo_path' => $wardPhotoPath,

            // Parental Information
            'father_name' => $validated['father_name'],
            'father_status' => $validated['father_status'],
            'mother_name' => $validated['mother_name'] ?? null,
            'mother_status' => $validated['mother_status'],
            'birth_certificate_path' => $birthCertificatePath,

            // Guardian Applicant Details
            'guardian_name' => $validated['guardian_name'],
            'guardian_gender' => $validated['guardian_gender'] ?? null,
            'guardian_dob' => $validated['guardian_dob'],
            'guardian_nin' => $validated['guardian_nin'],
            'relationship_to_ward' => $validated['relationship_to_ward'],
            'guardian_phone' => $validated['guardian_phone'],
            'guardian_address' => $validated['guardian_address'],
            'previous_experience' => $validated['previous_experience'] ?? null,
            'criminal_record' => $validated['criminal_record'],
            'health_status' => $validated['health_status'] ?? null,
            'religious_background' => $validated['religious_background'] ?? null,
            'motivation' => $validated['motivation'],
            'guardian_photo_path' => $guardianPhotoPath,

            // Guardianship Terms
            'guardianship_duration' => $validated['guardianship_duration'],
            'reporting_frequency' => $validated['reporting_frequency'] ?? null,
            'powers_granted' => $validated['powers_granted'] ?? null,
            'restrictions' => $validated['restrictions'] ?? null,

            // Verification
            'imam_name' => $validated['imam_name'] ?? null,
            'imam_reg_number' => $validated['imam_reg_number'] ?? null,
            'mosque_name' => $validated['mosque_name'] ?? null,

            // Witnesses
            'witness1_name' => $validated['witness1_name'] ?? null,
            'witness1_nin' => $validated['witness1_nin'] ?? null,
            'witness2_name' => $validated['witness2_name'] ?? null,
            'witness2_nin' => $validated['witness2_nin'] ?? null,

            // Status
            'status' => 'submitted',
        ];

        $applicationData = array_merge($applicationData, AccessControl::officerStamp());

        // Save to database
        try {
            $application = GuardianshipApplication::create($applicationData);

            Helper::syncSearchIndex([
                'module' => 'guardianship',
                'application_id' => $application->application_id,
                'reference_id' => $application->id,
                'title' => 'Guardianship Application - ' . $application->ward_name,
                'keywords' => implode(' ', array_filter([
                    $application->application_id,

                    // Ward
                    $application->ward_name,
                    $application->birth_certificate_number,

                    // Parents
                    $application->father_name,
                    $application->mother_name,

                    // Guardian
                    $application->guardian_name,
                    $application->guardian_nin,
                    $application->guardian_phone,
                ])),

                'status' => $application->status,
                'application_date' => $application->created_at->toDateString(),
                'required_role' => 1,
            ]);


            // Return success response
            return response()->json([
                'success' => true,
                'message' => 'Application submitted successfully!',
                'data' => $application,
                'redirect_url' => route('guardianship.dashboard'),
                'application_id' => $application->application_id,
            ]);

        } catch (\Exception $e) {
            // Rollback file uploads if database save fails
            if ($wardPhotoPath)
                Storage::disk('public')->delete($wardPhotoPath);
            if ($birthCertificatePath)
                Storage::disk('public')->delete($birthCertificatePath);
            if ($guardianPhotoPath)
                Storage::disk('public')->delete($guardianPhotoPath);

            return response()->json([
                'success' => false,
                'message' => 'Failed to save application: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function guardianshipDashboard()
    {
        // Fetch stats scoped to whatever the logged-in officer is allowed to see
        $stats = [
            'total' => AccessControl::scopeApplications(GuardianshipApplication::query())->count(),
            'pending' => AccessControl::scopeApplications(GuardianshipApplication::query())->where('status', 'submitted')->count(),
            'approved' => AccessControl::scopeApplications(GuardianshipApplication::query())->where('status', 'accomplished')->count(),
            'rejected' => AccessControl::scopeApplications(GuardianshipApplication::query())->where('status', 'rejected')->count(),
        ];

        $applications = AccessControl::scopeApplications(GuardianshipApplication::query())
            ->orderBy('created_at', 'desc')->paginate(10);

        return view('guardianship.guardianship-dashboard', compact('applications', 'stats'));
    }

    public function convertApplication()
    {
        $countries = Cache::rememberForever('countries.list', function () {
            return Countries::select('iso_3166_2', 'name', 'calling_code')
                ->orderBy('name')
                ->get();
        });

        return view('converts.convert-application', compact(['countries']));
    }

    public function saveConvertApplication(Request $request)
    {
        $data = $request->all();

        // Handle file uploads
        $fileFields = ['signature', 'officer_signature', 'official_stamp'];
        foreach ($fileFields as $field) {
            if ($request->hasFile($field)) {
                $file = $request->file($field);
                $filename = time() . '_' . $field . '.' . $file->getClientOriginalExtension();
                $file->storeAs('public/convert_applications', $filename);
                $data[$field] = 'convert_applications/' . $filename;
            }
        }

        // Generate unique application_id
        $applicationId = 'CV-UMSC' . Carbon::now()->format('dmy') . random_int(1000000, 9999999);
        $data['application_id'] = $applicationId;

        // Convert checkbox to boolean
        $data['declaration_agreement'] = $request->has('declaration_agreement');

        $data = array_merge($data, AccessControl::officerStamp());

        // Save
        $application = ConvertApplication::create($data);

        $title = collect([
            trim($application->former_names . ' ' . $application->new_names),
        ])->filter()->implode(' TO ');

        Helper::syncSearchIndex([
            'module' => 'convert',
            'application_id' => $application->application_id,
            'reference_id' => $application->id,
            'title' => 'Convert Application - ' . $title,

            'keywords' => implode(' ', array_filter([
                $application->application_id,

                // Names before & after
                $application->former_names,
                $application->new_names,

                // Parents
                $application->father_name,
                $application->mother_name,

                // Conversion / Guardian
                $application->conversion_place,
                $application->guardian_name,

                // Officer
                $application->officer_name,
            ])),

            'status' => 'submitted',
            'application_date' => $application->created_at->toDateString(),
            'required_role' => 1,
        ]);


        return response()->json([
            'success' => true,
            'message' => 'Conversion application submitted successfully',
            'id' => $application->id,
            'redirect_url' => route('convert.dashboard'),
            'application_id' => $application->application_id,
        ]);
    }

    public function divorceDashboard()
    {
        $all = AccessControl::scopeApplications(DivorceApplication::query())->count();
        $pending = AccessControl::scopeApplications(DivorceApplication::query())->where('status', 'submitted')->count();
        $Rejected = AccessControl::scopeApplications(DivorceApplication::query())->where('status', 'rejected')->count();
        $Finalised = AccessControl::scopeApplications(DivorceApplication::query())->where('status', 'accomplished')->count();

        return view('divorce.divorce-dashboard', compact(['all', 'pending', 'Rejected', 'Finalised']));
    }

    public function inheritanceDashboard()
    {

        $all = AccessControl::scopeApplications(InheritanceApplication::query())->count();
        $pending = AccessControl::scopeApplications(InheritanceApplication::query())->where('status', 'submitted')->count();
        $Rejected = AccessControl::scopeApplications(InheritanceApplication::query())->where('status', 'rejected')->count();
        $Finalised = AccessControl::scopeApplications(InheritanceApplication::query())->where('status', 'accomplished')->count();

        $applications = AccessControl::scopeApplications(InheritanceApplication::query())->latest()->paginate(5);

        return view('inheritance.inheritance-dashboard', compact(['all', 'pending', 'Rejected', 'Finalised', 'applications']));
    }

    public function nikahDashboard()
    {
        // Existing stats
        $totalNikah = AccessControl::scopeApplications(NikkahApplication::query())->count();
        $submittedNikah = AccessControl::scopeApplications(NikkahApplication::query())->where('status', 'submitted')->count();
        $approvedNikah = AccessControl::scopeApplications(NikkahApplication::query())->where('status', 'approved')->count();
        $rejectedNikah = AccessControl::scopeApplications(NikkahApplication::query())->where('status', 'rejected')->count();

        // Nikah management card
        $pendingNikah = $submittedNikah;

        $thisMonthNikah = AccessControl::scopeApplications(NikkahApplication::query())
            ->whereMonth('created_at', now()->month)
            ->whereYear('created_at', now()->year)
            ->count();

        // Recent registrations (latest 5)
        $recentNikah = AccessControl::scopeApplications(NikkahApplication::query())->latest()->take(5)->get();

        return view('nikah.nikah-dashboard', compact(
            'totalNikah',
            'submittedNikah',
            'approvedNikah',
            'rejectedNikah',
            'pendingNikah',
            'thisMonthNikah',
            'recentNikah'
        ));
    }

    public function nikahApplications()
    {
        $applications = AccessControl::scopeApplications(NikkahApplication::query())->latest()->paginate(10);

        return view('nikah.all-applications', compact('applications'));
    }

    public function shownikahApplicationInformation($id)
    {
        $application = AccessControl::scopeApplications(NikkahApplication::query())->findOrFail($id);

        return response()->json($application);
    }

    public function editNikahApplication($id)
    {
        $application = AccessControl::scopeApplications(NikkahApplication::query())->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $application
        ]);
    }

    /**
     * Opens the same wizard used for registration, pre-filled with an existing record.
     */
    public function editNikahForm($id)
    {
        $application = AccessControl::scopeApplications(NikkahApplication::query())->findOrFail($id);

        $countries = Cache::rememberForever('countries.list', function () {
            return Countries::select('iso_3166_2', 'name', 'calling_code')
                ->orderBy('name')
                ->get();
        });

        return view('landing.nikah', compact('countries', 'application'));
    }

    public function updateNikahApplication(Request $request, $id)
    {
        $application = AccessControl::scopeApplications(NikkahApplication::query())->findOrFail($id);

        $validator = $this->validateNikahSubmission($request, $application);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Please correct the highlighted fields.',
                'errors' => $validator->errors(),
            ], 422);
        }

        // Identity, ownership and workflow fields can never be changed from the edit form.
        $data = $request->except([
            '_token',
            '_method',
            'id',
            'application_id',
            'status',
            'created_by',
            'officer_region',
            'officer_district',
            'officer_county',
            'created_at',
            'updated_at',
            'groomPhoto',
            'bridePhoto',
            'groom_photo_path',
            'bride_photo_path',
        ]);


        if ($request->hasFile('groomPhoto')) {

            if (
                $application->groom_photo_path &&
                Storage::disk('public')->exists($application->groom_photo_path)
            ) {

                Storage::disk('public')->delete($application->groom_photo_path);
            }

            $data['groom_photo_path'] = $request
                ->file('groomPhoto')
                ->store('nikkah/grooms', 'public');
        }

        if ($request->hasFile('bridePhoto')) {

            if (
                $application->bride_photo_path &&
                Storage::disk('public')->exists($application->bride_photo_path)
            ) {

                Storage::disk('public')->delete($application->bride_photo_path);
            }

            $data['bride_photo_path'] = $request
                ->file('bridePhoto')
                ->store('nikkah/brides', 'public');
        }

        $application->update($data);

        return response()->json([
            'success' => true,
            'message' => 'Application updated successfully',
            'id' => $application->id,
            'application_id' => $application->application_id,
        ]);
    }

    public function deleteNikahApplication($id)
    {
        $application = AccessControl::scopeApplications(NikkahApplication::query())->findOrFail($id);

        if ($application->groom_photo_path && Storage::disk('public')->exists($application->groom_photo_path)) {
            Storage::disk('public')->delete($application->groom_photo_path);
        }

        if ($application->bride_photo_path && Storage::disk('public')->exists($application->bride_photo_path)) {
            Storage::disk('public')->delete($application->bride_photo_path);
        }

        $application->delete();

        return response()->json([
            'success' => true,
            'message' => 'Application and photos deleted successfully'
        ]);
    }

    public function viewCertificate($id)
    {
        $application = AccessControl::scopeApplications(NikkahApplication::query())->findOrFail($id);
        return view('certificates.nikah', compact('application'));
    }

    public function nikahStatusApplications($statusId)
    {
        $base = AccessControl::scopeApplications(NikkahApplication::query());

        if ($statusId == 0) {

            $applications = (clone $base)->where('status', 'submitted')
                ->orderBy('id', 'desc')
                ->paginate(10);

        } elseif ($statusId == 10) {

            $applications = (clone $base)->where('status', 'approved')
                ->orderBy('id', 'desc')
                ->paginate(10);

        } elseif ($statusId == -10) {

            $applications = (clone $base)->where('status', 'rejected')
                ->orderBy('id', 'desc')
                ->paginate(10);

        } elseif ($statusId == 100) {

            $applications = (clone $base)->orderBy('id', 'desc')
                ->paginate(10);
        }

        return view('nikah.status-applications', compact('applications', 'statusId'));
    }

    public function updateNikkahApplicationStatus(Request $request, $id)
    {
        $request->validate([
            'status' => 'required|in:submitted,pending,approved,rejected'
        ]);

        $application = AccessControl::scopeApplications(NikkahApplication::query())->findOrFail($id);
        // "Pending" is stored as 'submitted' everywhere else (lists, dashboard, counts).
        $application->status = $request->status === 'pending' ? 'submitted' : $request->status;
        $application->save();

        return response()->json(['success' => true, 'status' => $application->status]);
    }

    public function divorceStatusApplications($statusId)
    {
        $base = AccessControl::scopeApplications(DivorceApplication::query());

        if ($statusId == 0) {
            $applications = (clone $base)->where('status', 'submitted')->paginate(10);
            return view('divorce.status-applications', compact('applications', 'statusId'));
        } elseif ($statusId == 10) {
            $applications = (clone $base)->where('status', 'accomplished')->paginate(10);
            return view('divorce.status-applications', compact('applications', 'statusId'));
        } elseif ($statusId == -10) {
            $applications = (clone $base)->where('status', 'rejected')->paginate(10);
            return view('divorce.status-applications', compact('applications', 'statusId'));
        } elseif ($statusId == 100) {
            $applications = (clone $base)->orderBy('created_at', 'desc')->paginate(10);
            return view('divorce.status-applications', compact('applications', 'statusId'));
        }
    }

    public function inheritanceStatusApplications($statusId)
    {
        $base = AccessControl::scopeApplications(InheritanceApplication::query());

        if ($statusId == 0) {
            $applications = (clone $base)->where('status', 'submitted')->paginate(10);
            return view('inheritance.status-applications', compact('applications', 'statusId'));
        } elseif ($statusId == 10) {

            $applications = (clone $base)->where('status', 'accomplished')->paginate(10);
            return view('inheritance.status-applications', compact('applications', 'statusId'));
        } elseif ($statusId == -10) {

            $applications = (clone $base)->where('status', 'rejected')->paginate(10);
            return view('inheritance.status-applications', compact('applications', 'statusId'));
        } elseif ($statusId == 100) {

            $applications = (clone $base)->orderBy('created_at', 'desc')->paginate(10);
            return view('inheritance.status-applications', compact('applications', 'statusId'));
        }
    }

    public function guardianshipStatusApplications($statusId)
    {
        $base = AccessControl::scopeApplications(GuardianshipApplication::query());

        if ($statusId == 0) {

            $applications = (clone $base)->where('status', 'submitted')->paginate(10);
            return view('guardianship.status-applications', compact('applications', 'statusId'));
        } elseif ($statusId == 10) {

            $applications = (clone $base)->where('status', 'accomplished')->paginate(10);
            return view('guardianship.status-applications', compact('applications', 'statusId'));
        } elseif ($statusId == -10) {

            $applications = (clone $base)->where('status', 'rejected')->paginate(10);
            return view('guardianship.status-applications', compact('applications', 'statusId'));
        } elseif ($statusId == 100) {

            $applications = (clone $base)->orderBy('created_at', 'desc')->paginate(10);
            return view('guardianship.status-applications', compact('applications', 'statusId'));
        }
    }


    public function convertDashboard()
    {

        $currentMonth = now()->month;
        $currentYear = now()->year;

        $total_converts = AccessControl::scopeApplications(ConvertApplication::query())->count();

        $this_month = AccessControl::scopeApplications(ConvertApplication::query())
            ->whereMonth('created_at', $currentMonth)
            ->whereYear('created_at', $currentYear)
            ->count();

        $pending = AccessControl::scopeApplications(ConvertApplication::query())->where('status', 'pending')->count();
        $accomplished = AccessControl::scopeApplications(ConvertApplication::query())->where('status', 'accomplished')->count();

        $sources = AccessControl::scopeApplications(ConvertApplication::query())->distinct('former_religion')->count();
        $applications = AccessControl::scopeApplications(ConvertApplication::query())->latest()->paginate(10);

        $religions = AccessControl::scopeApplications(ConvertApplication::query())
            ->select('former_religion')
            ->get()
            ->groupBy('former_religion')
            ->map(function ($group) use ($total_converts) {
                return round(($group->count() / max($total_converts, 1)) * 100);
            });

        $stats = [
            'total_converts' => $total_converts,
            'this_month' => $this_month,
            'pending' => $pending,
            'sources' => $sources,
            'religions' => $religions,
        ];

        return view('converts.convert-dashboard', compact('stats', 'applications', 'accomplished'));
    }

    public function convertStatusApplications($statusId)
    {
        $base = AccessControl::scopeApplications(ConvertApplication::query());

        if ($statusId == 0) {
            $applications = (clone $base)->where('status', 'pending')->paginate(10);
            return view('converts.status-applications', compact('applications', 'statusId'));
        } elseif ($statusId == 10) {

            $applications = (clone $base)->where('status', 'accomplished')->paginate(10);
            return view('converts.status-applications', compact('applications', 'statusId'));
        } elseif ($statusId == -10) {

            $applications = (clone $base)->where('status', 'rejected')->paginate(10);
            return view('converts.status-applications', compact('applications', 'statusId'));
        } elseif ($statusId == 100) {

            $applications = (clone $base)->orderBy('created_at', 'desc')->paginate(10);
            return view('converts.status-applications', compact('applications', 'statusId'));
        }
    }

    // No internet

    public function editDivorceApplication($id)
    {
        $application = AccessControl::scopeApplications(DivorceApplication::query())->findOrFail($id);
        return view('divorce.edit-application', compact('application'));
    }


    public function viewDivorceApplication($id)
    {

        $application = AccessControl::scopeApplications(DivorceApplication::query())->findOrFail($id);

        return view('divorce.view-application', compact('application'));
    }


    public function deleteDivorceApplication($id)
    {

        $application = AccessControl::scopeApplications(DivorceApplication::query())->findOrFail($id);
        $application_id = $application->application_id;

        $application->delete();

        return response()->json([
            'success' => true,
            'message' => 'Divorce application Deleted successfully',
            'application_id' => $application_id,
        ]);
    }

    public function showdivorceApplicationInformation($id)
    {
        $application = AccessControl::scopeApplications(DivorceApplication::query())->findOrFail($id);

        return response()->json($application);
    }


    public function usersDashboard()
    {
        // Define the status messages as an array
        $statusMessages = [
            0 => 'Your account has been banned.',
            8 => 'Your account is locked.',
            9 => 'Your account is suspended.',
        ];

        // Build per-role stat rows from whichever roles the logged-in
        // officer is actually allowed to see (Director sees every role,
        // a District Khadhi sees County Sheikh + Imaam, etc.)
        $visibleUsersBase = AccessControl::visibleUsersQuery();

        $roleStats = Role::orderByDesc('level')->get()
            ->filter(function ($role) {
                $me = AccessControl::user();
                return AccessControl::hasFullAccess() || $role->level < ($me->role?->level ?? 0);
            })
            ->map(function ($role) {
                $base = AccessControl::visibleUsersQuery()->where('role_id', $role->id);

                return [
                    'title' => $role->name,
                    'icon' => $role->icon,
                    'color' => $role->color,
                    'slug' => $role->slug,
                    'scope' => $role->visibilityLabel(),
                    'level' => $role->level,
                    'stats' => [
                        'users' => (clone $base)->count(),
                        'active' => (clone $base)->where('account_status', 10)->count(),
                        'pending' => (clone $base)->whereNotIn('account_status', [10, 9, 8, 0])->count(),
                        'suspended' => (clone $base)->whereIn('account_status', [9, 8, 0])->count(),
                    ],
                ];
            })
            ->values()
            ->all();

        $totalUsers = (clone $visibleUsersBase)->count();
        $recentUsers = (clone $visibleUsersBase)->orderBy('id', 'desc')->limit(8)->get();

        return view('admin.user-dashboard', compact('roleStats', 'statusMessages', 'recentUsers', 'totalUsers'));
    }


    public function addUsers()
    {
        $assignableRoles = AccessControl::assignableRoles();

        return view('admin.add-users', compact('assignableRoles'));
    }


    public function manageUsers(Request $request)
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'status' => (string) $request->query('status', ''),
        ];

        // Per-role counts are taken before any filter is applied, so the
        // role tabs always show the true size of each group.
        $userCounts = AccessControl::visibleUsersQuery()
            ->toBase()
            ->selectRaw('role_id, COUNT(*) as aggregate')
            ->groupBy('role_id')
            ->pluck('aggregate', 'role_id');

        $query = AccessControl::visibleUsersQuery();

        $activeRole = null;
        if ($request->filled('role')) {
            $activeRole = Role::where('slug', $request->query('role'))->first();
            if ($activeRole) {
                $query->where('role_id', $activeRole->id);
            }
        }

        $statusMap = ['active' => [10], 'suspended' => [9], 'locked' => [8], 'banned' => [0]];
        if (isset($statusMap[$filters['status']])) {
            $query->whereIn('account_status', $statusMap[$filters['status']]);
        } elseif ($filters['status'] === 'pending') {
            $query->whereNotIn('account_status', [10, 9, 8, 0]);
        }

        if ($filters['q'] !== '') {
            $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $filters['q']) . '%';
            $query->where(function ($q) use ($like) {
                foreach (['username', 'firstname', 'lastname', 'email', 'phonenumber', 'mosque_name', 'county', 'district', 'region'] as $col) {
                    $q->orWhere($col, 'like', $like);
                }
            });
        }

        $users = $query->orderBy('id', 'desc')->paginate(15)->withQueryString();
        $assignableRoles = AccessControl::assignableRoles();

        // Every role currently visible to this officer, which powers the
        // role tabs at the top of the page.
        $visibleRoles = Role::orderByDesc('level')->get()->filter(function ($role) {
            $me = AccessControl::user();
            return AccessControl::hasFullAccess() || $role->level < ($me->role?->level ?? 0);
        })->values();

        return view('admin.manage-users', compact('users', 'assignableRoles', 'activeRole', 'visibleRoles', 'userCounts', 'filters'));
    }


    public function saveNewUser(Request $request)
    {
        $me = AccessControl::user();

        $data = $request->validate([
            'username' => 'required|unique:users,username',
            'email' => 'nullable|email|unique:users,email',
            'password' => 'required|min:6',
            'firstname' => 'required|string',
            'lastname' => 'nullable|string',
            'gender' => 'nullable|in:male,female,other',
            'phonenumber' => 'nullable|string',
            'country' => 'nullable|string',
            'profile_photo' => 'nullable|image|max:2048',
            'role_id' => 'required|integer|exists:roles,id',
            'region' => 'nullable|string',
            'district' => 'nullable|string',
            'county' => 'nullable|string',
            'mosque_name' => 'nullable|string',
            'account_status' => 'nullable|integer',
            'registration_status' => 'nullable|integer',
        ]);

        // Every scope below "global" rolls its case records up through
        // region -> district -> county, all the way to the Regional
        // Assistant and Director. If region is left blank here, this
        // account's records become invisible to their Regional Assistant,
        // so it's required for every role except a global (Director) one.
        $targetRole = Role::find($data['role_id']);

        if ($targetRole && $targetRole->data_scope !== 'global' && empty($data['region'])) {
            return response()->json([
                'status' => 'error',
                'message' => 'Region is required for this role.',
                'errors' => ['region' => ['Region is required for this role.']],
            ], 422);
        }

        // The role being granted must be one this officer is actually
        // allowed to hand out (Director -> anyone, District Khadhi ->
        // County Sheikh/Imaam only, everyone else -> nobody).
        $assignableRoleIds = AccessControl::assignableRoles()->pluck('id')->all();

        if (!in_array((int) $data['role_id'], $assignableRoleIds, true)) {
            return response()->json([
                'status' => 'error',
                'message' => 'You are not permitted to create an account with that role.',
            ], 403);
        }

        // Officers below full access may only onboard staff into their own
        // jurisdiction — this is enforced server-side regardless of what the
        // form submits. Region always inherits from the creator, since it's
        // the top-level grouping every scope below Director rolls up into —
        // leaving it to free-text entry at every level would let a typo
        // ("Busoga" vs "busoga") silently break the Regional Assistant's
        // and Director's visibility into records several levels down.
        if (!AccessControl::hasFullAccess()) {
            $scope = $me->role?->data_scope;

            $data['region'] = $me->region;

            if ($scope === 'district') {
                $data['district'] = $me->district;
            } elseif ($scope === 'county') {
                $data['district'] = $me->district;
                $data['county'] = $me->county;
            }
        }

        if ($request->hasFile('profile_photo')) {
            $data['profile_photo'] = $request->file('profile_photo')->store('profiles', 'public');
        }

        $role = Role::find($data['role_id']);

        $data['password'] = bcrypt($data['password']);
        $data['user_role'] = match ($role->slug) {
            'imaam' => 1,
            'district_khadhi' => 2,
            'director' => 3,
            'regional_assistant' => 4,
            default => 1,
        };
        $data['account_status'] = $data['account_status'] ?? 10;
        $data['registration_status'] = $data['registration_status'] ?? 1;
        $data['created_by'] = $me?->id;

        $user = User::create($data);

        Helper::auditTrail('User Created', 'User', $user->id, 'success', null, ['role' => $role->name], "Created account for {$user->full_name} ({$role->name}).");

        return response()->json([
            'status' => 'success',
            'message' => 'User created successfully!'
        ]);
    }

    /**
     * Suspend, unsuspend, or ban an account. Re-uses the same jurisdiction
     * rules as account creation: a Director can act on anyone, a District
     * Khadhi only on County Sheikhs/Imaams within his own district.
     */
    public function changeUserStatus(Request $request, $id)
    {
        $data = $request->validate([
            'status' => 'required|in:0,9,10',
        ]);

        $target = User::with('role')->findOrFail($id);
        $me = AccessControl::user();

        if ($me && $me->id === $target->id) {
            return response()->json(['status' => 'error', 'message' => 'You cannot change the status of your own account.'], 403);
        }

        if (!AccessControl::canManageUser($target)) {
            return response()->json(['status' => 'error', 'message' => 'You are not permitted to manage this account.'], 403);
        }

        $requiredPermission = match ((int) $data['status']) {
            0 => 'users.ban',
            default => 'users.suspend',
        };

        if (!AccessControl::can($requiredPermission)) {
            return response()->json(['status' => 'error', 'message' => 'You do not have permission to perform this action.'], 403);
        }

        $previous = $target->account_status;
        $target->account_status = $data['status'];
        $target->save();

        $labels = [0 => 'Banned', 9 => 'Suspended', 10 => 'Activated'];

        Helper::auditTrail(
            'Account ' . ($labels[$data['status']] ?? 'Updated'),
            'User',
            $target->id,
            'success',
            ['account_status' => $previous],
            ['account_status' => $data['status']],
            "{$labels[$data['status']]} the account for {$target->full_name}."
        );

        return response()->json([
            'status' => 'success',
            'message' => "Account {$labels[$data['status']]} successfully.",
        ]);
    }

    public function smartSearch(Request $request)
    {
        $adminId = Session::get('LoggedAdmin');

        if (!$adminId) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        // 3️⃣ Build query
        $query = SearchIndex::query();

        // Category filter
        if ($request->filled('scope')) {
            $query->where('module', $request->scope);
        }

        // Keyword search
        if ($request->filled('keyword')) {
            $keyword = $request->keyword;

            $query->where(function ($q) use ($keyword) {
                $q->where('application_id', 'like', "%$keyword%")
                    ->orWhere('keywords', 'like', "%$keyword%")
                    ->orWhere('title', 'like', "%$keyword%");
            });
        }

        // Date filters
        if ($request->filled('date_from')) {
            $query->whereDate('application_date', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('application_date', '<=', $request->date_to);
        }

        // 4️⃣ Jurisdiction-based filtering — an officer can only search within
        // the same scope (own records / county / district / global) that
        // governs their module dashboards.
        $query = AccessControl::scopeApplications($query);

        // 5️⃣ Execute
        $results = $query
            ->orderByDesc('application_date')
            ->limit(50)
            ->get();

        return response()->json($results);
    }

    public function viewNikahRecords($id)
    {
        $application = AccessControl::scopeApplications(NikkahApplication::query())->findOrFail($id);
        Helper::auditTrail('view', 'NikkahApplication', $application->id, 'success', null, null, 'Viewed Nikah application ' . $application->application_id);

        return view(
            'nikah.view-research-records',
            ['applications' => collect([$application])]
        );
    }

    public function viewDivorceRecords($id)
    {

        $application = AccessControl::scopeApplications(DivorceApplication::query())->findOrFail($id);

        Helper::auditTrail('view', 'DivorceApplication', $application->id, 'success', null, null, 'Viewed Divorce application ' . $application->application_id);

        return view(
            'divorce.view-research-records',
            ['applications' => collect([$application])]
        );
    }

    public function viewInheritanceRecords($id)
    {
        $application = AccessControl::scopeApplications(InheritanceApplication::query())->findOrFail($id);

        Helper::auditTrail('view', 'InheritanceApplication', $application->id, 'success', null, null, 'Viewed Inheritance application ' . $application->application_id);

        return view(
            'inheritance.view-research-records',
            ['applications' => collect([$application])]
        );
    }

    public function viewGuardianshipRecords($id)
    {
        $application = AccessControl::scopeApplications(GuardianshipApplication::query())->findOrFail($id);

        Helper::auditTrail('view', 'GuardianshipApplication', $application->id, 'success', null, null, 'Viewed Guardianship application ' . $application->application_id);

        return view(
            'guardianship.view-research-records',
            ['applications' => collect([$application])]
        );
    }

    public function viewConvertRecords($id)
    {
        $application = AccessControl::scopeApplications(ConvertApplication::query())->findOrFail($id);

        Helper::auditTrail('view', 'ConvertApplication', $application->id, 'success', null, null, 'Viewed Convert application ' . $application->application_id);

        return view(
            'converts.view-research-records',
            ['applications' => collect([$application])]
        );
    }

    public function showDivorceInformation($id)
    {
        $application = AccessControl::scopeApplications(DivorceApplication::query())->findOrFail($id);

        return response()->json($application);
    }

    public function editDivorceInformation($id)
    {
        return AccessControl::scopeApplications(DivorceApplication::query())->findOrFail($id);
    }

    public function updateDivorceInformation(Request $request, $id)
    {
        $application = AccessControl::scopeApplications(DivorceApplication::query())->findOrFail($id);

        $application->update($request->except(['_token']));

        return response()->json([
            'success' => true,
            'message' => 'Application updated successfully'
        ]);
    }

    public function deleteApplication($id)
    {
        $application = AccessControl::scopeApplications(DivorceApplication::query())->findOrFail($id);

        // Delete groom photo if exists
        if ($application->groom_photo_path && Storage::disk('public')->exists($application->groom_photo_path)) {
            Storage::disk('public')->delete($application->groom_photo_path);
        }

        // Delete bride photo if exists
        if ($application->bride_photo_path && Storage::disk('public')->exists($application->bride_photo_path)) {
            Storage::disk('public')->delete($application->bride_photo_path);
        }

        // OPTIONAL: remove from search index if you have it
        Helper::removeFromSearchIndex('divorce', $application->id);

        // Delete application record
        $application->delete();

        return response()->json([
            'success' => true
        ]);
    }

    /**
     * Director-only: update the status of a case in one of the four
     * modules. The target model is resolved from an explicit `type` route
     * parameter (see routes/web.php) — NOT by guessing which of the four
     * tables happens to contain a row with this numeric $id.
     *
     * Guessing was the actual bug here: each of these four tables has its
     * own independent auto-increment id column, so the same $id (e.g. 7)
     * routinely exists in all four simultaneously. The old version always
     * tried Divorce first, so finalizing a Guardianship/Inheritance/Convert
     * application whose id collided with an existing Divorce row silently
     * updated that unrelated Divorce row instead — leaving the intended
     * application stuck at its old status forever, which is exactly why
     * the Certificates module could never find any "accomplished" records
     * for those three modules.
     */
    public function updateApplicationStatus(Request $request, $id)
    {
        $request->validate(['status' => 'required|string']);

        $typeMap = [
            'divorce' => DivorceApplication::class,
            'inheritance' => InheritanceApplication::class,
            'guardianship' => GuardianshipApplication::class,
            'convert' => ConvertApplication::class,
        ];

        $type = $request->route('type');
        $model = $typeMap[$type] ?? null;

        if (!$model) {
            return response()->json([
                'success' => false,
                'message' => 'Unknown application type.',
            ], 404);
        }

        $application = AccessControl::scopeApplications($model::query())->find($id);

        if (!$application) {
            return response()->json([
                'success' => false,
                'message' => 'Application not found.',
            ], 404);
        }

        $newStatus = $request->status;
        $application->update(['status' => $newStatus]);

        Helper::auditTrail(
            'Status Updated',
            class_basename($model),
            $id,
            'success',
            null,
            ['status' => $newStatus],
            'Director updated application status to ' . $newStatus
        );

        return response()->json([
            'success' => true,
            'message' => 'Status updated successfully.',
        ]);
    }

    public function detailsInheritanceApplication($id)
    {
        $application = AccessControl::scopeApplications(InheritanceApplication::with(['properties', 'heirs', 'verification']))->findOrFail($id);

        return response()->json([
            'application_id' => $application->application_id,
            'deceased_name' => $application->deceased_name,
            'deceased_nin' => $application->deceased_nin,
            'gender' => $application->gender,
            'date_of_death' => $application->date_of_death,
            'place_of_death' => $application->place_of_death,
            'cause_of_death' => $application->cause_of_death,
            'marital_status' => $application->marital_status,
            'occupation' => $application->occupation,
            'last_residence' => $application->last_residence,

            'applicant_name' => $application->applicant_name,
            'relationship' => $application->relationship,
            'applicant_nin' => $application->applicant_nin,
            'applicant_phone' => $application->applicant_phone,

            'total_estate_value' => $application->total_estate_value,
            'outstanding_debts' => $application->outstanding_debts,
            'funeral_expenses' => $application->funeral_expenses,
            'unpaid_zakat' => $application->unpaid_zakat,
            'other_liabilities' => $application->other_liabilities,

            'death_certificate_path' => $application->death_certificate_path,

            'properties' => $application->properties->map(function ($p) {
                return [
                    'type' => $p->type,
                    'description' => $p->description,
                    'value' => $p->value,
                    'location' => $p->location,
                ];
            }),

            'sons_count' => $application->heirs->sons_count,
            'daughters_count' => $application->heirs->daughters_count,
            'father_alive' => $application->heirs->father_alive,
            'father_name' => $application->heirs->father_name,
            'mother_alive' => $application->heirs->mother_alive,
            'mother_name' => $application->heirs->mother_name,
            'full_brothers' => $application->heirs->full_brothers,
            'full_sisters' => $application->heirs->full_sisters,
            'uterine_brothers' => $application->heirs->uterine_brothers,
            'uterine_sisters' => $application->heirs->uterine_sisters,
            'pregnant_heir' => $application->heirs->pregnant_heir,
            'minor_heirs' => $application->heirs->minor_heirs,

            'imam_name' => $application->verification->imam_name ?? null,
            'imam_reg_number' => $application->verification->imam_reg_number ?? null,
            'mosque_name' => $application->verification->mosque_name ?? null,
            'verification_date' => $application->verification->verification_date ?? null,
        ]);
    }

    // Delete Application
    public function deleteInheritanceApplication($id)
    {
        $application = AccessControl::scopeApplications(InheritanceApplication::query())->findOrFail($id);

        // Optional: remove from search index
        Helper::removeFromSearchIndex('inheritance', $application->id);

        // Delete related records if needed
        $application->properties()->delete();
        $application->heirs()->delete();
        $application->verification()->delete();

        $application->delete();

        return response()->json([
            'success' => true
        ]);
    }

    // InheritanceController.php

    public function getInheritanceDetails($id)
    {

        $app = AccessControl::scopeApplications(InheritanceApplication::with(['properties', 'heirs', 'verification']))->findOrFail($id);

        return response()->json([
            'id' => $app->id,
            'application_id' => $app->application_id,
            'deceased_name' => $app->deceased_name,
            'deceased_nin' => $app->deceased_nin,
            'gender' => $app->gender,
            'date_of_death' => $app->date_of_death,
            'place_of_death' => $app->place_of_death,
            'cause_of_death' => $app->cause_of_death,
            'marital_status' => $app->marital_status,
            'occupation' => $app->occupation,
            'last_residence' => $app->last_residence,
            'death_certificate_path' => $app->death_certificate_path,
            'applicant_name' => $app->applicant_name,
            'relationship' => $app->relationship,
            'applicant_nin' => $app->applicant_nin,
            'applicant_phone' => $app->applicant_phone,
        ]);
    }

    public function updateInheritanceInformation(Request $request, $id)
    {

        $app = AccessControl::scopeApplications(InheritanceApplication::query())->findOrFail($id);

        $validated = $request->validate([
            'deceased_name' => 'required|string|max:255',
            'deceased_nin' => 'required|string|max:30',
            'gender' => 'required|string',
            'date_of_death' => 'required|date',
            'place_of_death' => 'required|string|max:255',
            'marital_status' => 'required|string',
            'last_residence' => 'required|string',
            'applicant_name' => 'required|string|max:255',
            'relationship' => 'required|string|max:100',
            'applicant_nin' => 'required|string|max:30',
            'applicant_phone' => 'required|string|max:20',
            'death_certificate' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:2048',
        ]);

        if ($request->hasFile('death_certificate')) {
            $path = $request->file('death_certificate')->store('death_certificates', 'public');
            $validated['death_certificate_path'] = $path;
        }

        $app->update($validated);

        return response()->json(['success' => true]);
    }

    // Guardianship crud
    public function getGuardianshipDetails($id)
    {
        $app = AccessControl::scopeApplications(GuardianshipApplication::query())->findOrFail($id);

        return response()->json($app);
    }

    public function updateGuardianshipApplication(Request $request, $id)
    {
        $application = AccessControl::scopeApplications(GuardianshipApplication::query())->findOrFail($id);

        $validated = $request->validate([
            'ward_name' => 'nullable',
            'ward_gender' => 'nullable',
            'ward_age' => 'nullable',
            'ward_type' => 'nullable',
            'guardianship_type' => 'nullable',

            'father_name' => 'nullable',
            'father_status' => 'nullable',

            'guardian_name' => 'nullable',
            'guardian_nin' => 'nullable',
            'guardian_phone' => 'nullable',
            'guardian_address' => 'nullable',

            'guardianship_duration' => 'nullable',
            'motivation' => 'nullable',
        ]);

        $application->update($validated);

        return response()->json([
            'success' => true
        ]);
    }

    public function deleteGuardianshipApplication($id)
    {
        $app = AccessControl::scopeApplications(GuardianshipApplication::query())->findOrFail($id);

        Helper::removeFromSearchIndex('guardianship', $app->id);

        $app->delete();

        return response()->json([
            'success' => true
        ]);
    }

    public function showUser($id)
    {
        $user = User::with('role')->findOrFail($id);

        if (!AccessControl::hasFullAccess() && !AccessControl::canManageUser($user) && AccessControl::user()?->id !== $user->id) {
            return response()->json(['status' => 'error', 'message' => 'You are not permitted to view this account.'], 403);
        }

        $viewerRole = AccessControl::role();
        $canSeeCredentials = AccessControl::hasFullAccess()
            || ($viewerRole && in_array($viewerRole->data_scope, ['district', 'region'], true));

        $payload = $user->toArray();

        if (!$canSeeCredentials) {
            $payload['generated_password'] = null;
            $payload['credentials_status'] = null;
        }

        return response()->json($payload);
    }

    public function updateUser(Request $request, $id)
    {
        $user = User::with('role')->findOrFail($id);
        $me = AccessControl::user();

        if (!AccessControl::canManageUser($user)) {
            return response()->json(['status' => 'error', 'message' => 'You are not permitted to edit this account.'], 403);
        }

        try {
            $data = $request->validate([
                'username' => 'required|unique:users,username,' . $user->id,
                'email' => 'nullable|email|unique:users,email,' . $user->id,
                'firstname' => 'required|string',
                'lastname' => 'nullable|string',
                'gender' => 'nullable|in:male,female,other',
                'phonenumber' => 'nullable|string',
                'country' => 'nullable|string',
                'role_id' => 'required|integer|exists:roles,id',
                'region' => 'nullable|string',
                'district' => 'nullable|string',
                'county' => 'nullable|string',
                'mosque_name' => 'nullable|string',
                'registration_status' => 'nullable|integer',
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->errors() // sends validation errors as JSON
            ], 422);
        }

        $assignableRoleIds = AccessControl::assignableRoles()->pluck('id')->all();

        if ((int) $data['role_id'] !== (int) $user->role_id && !in_array((int) $data['role_id'], $assignableRoleIds, true)) {
            return response()->json(['status' => 'error', 'message' => 'You are not permitted to assign that role.'], 403);
        }

        // Same rule as account creation: region is required for every role
        // except a global (Director) one, since it's what lets the Regional
        // Assistant/Director see records several levels down the hierarchy.
        $targetRole = Role::find($data['role_id']);

        if ($targetRole && $targetRole->data_scope !== 'global' && empty($data['region'])) {
            return response()->json([
                'status' => 'error',
                'message' => 'Region is required for this role.',
                'errors' => ['region' => ['Region is required for this role.']],
            ], 422);
        }

        if (!AccessControl::hasFullAccess()) {
            $scope = $me->role?->data_scope;

            $data['region'] = $me->region;

            if ($scope === 'district') {
                $data['district'] = $me->district;
            } elseif ($scope === 'county') {
                $data['district'] = $me->district;
                $data['county'] = $me->county;
            }
        }

        if ($request->hasFile('profile_photo')) {
            $data['profile_photo'] = $request->file('profile_photo')->store('profiles', 'public');
        }

        $user->update($data);

        Helper::auditTrail('User Updated', 'User', $user->id, 'success', null, $data, "Updated account for {$user->full_name}.");

        return response()->json([
            'status' => 'success',
            'message' => 'User updated successfully!',
            'redirect_url' => '/manage-users'
        ]);
    }


    public function deleteUser($id)
    {
        $user = User::with('role')->findOrFail($id);

        if (!AccessControl::canManageUser($user) || !AccessControl::can('users.delete')) {
            return response()->json(['status' => 'error', 'message' => 'You are not permitted to delete this account.'], 403);
        }

        $name = $user->full_name;
        $user->delete();

        Helper::auditTrail('User Deleted', 'User', $id, 'success', null, null, "Deleted account for {$name}.");

        return response()->json([
            'status' => 'success',
            'message' => 'User deleted successfully!'
        ]);
    }

    /** Route-model-bound records skip scopeApplications(), so check jurisdiction explicitly. */
    private function ensureInScope($application): void
    {
        abort_unless(
            AccessControl::scopeApplications($application::query())->whereKey($application->getKey())->exists(),
            404
        );
    }

    public function show(ConvertApplication $application)
    {
        $this->ensureInScope($application);

        // Return JSON for AJAX requests (modal view)
        if (request()->expectsJson()) {
            return response()->json([
                'success' => true,
                'application' => $application
            ]);
        }

        // Return view for regular requests
        return view('applications.show', compact('application'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, ConvertApplication $application)
    {
        $this->ensureInScope($application);

        $validator = Validator::make($request->all(), [
            'former_names' => 'required|string|max:255',
            'former_religion' => 'required|string|max:255',
            'date_of_birth' => 'required|date',
            'occupation' => 'required|string|max:255',
            'current_residence' => 'required|string|max:255',
            'contact' => 'required|string|max:20',
            'father_name' => 'required|string|max:255',
            'mother_name' => 'required|string|max:255',
            'home_address' => 'required|string',
            'county' => 'required|string|max:255',
            'district' => 'required|string|max:255',

            // Step B - Optional fields
            'new_names' => 'nullable|string|max:255',
            'conversion_date' => 'nullable|date',
            'conversion_place' => 'nullable|string|max:255',
            'guardian_name' => 'nullable|string|max:255',
            'guardian_occupation' => 'nullable|string|max:255',
            'guardian_declaration_date' => 'nullable|date',
            'conversion_reasons' => 'nullable|string',
            'guardian_declaration' => 'nullable|string',

            // Step C - Optional fields
            'declaration_date' => 'nullable|date',
            'declaration_agreement' => 'nullable|boolean',
            'signature' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:2048',

            // Step D - Optional fields
            'officer_name' => 'nullable|string|max:255',
            'officer_position' => 'nullable|string|max:255',
            'registration_number' => 'nullable|string|max:255',
            'verification_date' => 'nullable|date',
            'officer_remarks' => 'nullable|string',
            'officer_signature' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:2048',
            'official_stamp' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:2048',
            'status' => 'nullable|in:pending,approved,rejected,completed',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $data = $request->except(['signature', 'officer_signature', 'official_stamp', '_method']);

            // Handle file uploads
            if ($request->hasFile('signature')) {
                // Delete old file if exists
                if ($application->signature && Storage::disk('public')->exists($application->signature)) {
                    Storage::disk('public')->delete($application->signature);
                }

                $signaturePath = $request->file('signature')->store('signatures', 'public');
                $data['signature'] = $signaturePath;
            }

            if ($request->hasFile('officer_signature')) {
                // Delete old file if exists
                if ($application->officer_signature && Storage::disk('public')->exists($application->officer_signature)) {
                    Storage::disk('public')->delete($application->officer_signature);
                }

                $officerSignaturePath = $request->file('officer_signature')->store('officer-signatures', 'public');
                $data['officer_signature'] = $officerSignaturePath;
            }

            if ($request->hasFile('official_stamp')) {
                // Delete old file if exists
                if ($application->official_stamp && Storage::disk('public')->exists($application->official_stamp)) {
                    Storage::disk('public')->delete($application->official_stamp);
                }

                $stampPath = $request->file('official_stamp')->store('stamps', 'public');
                $data['official_stamp'] = $stampPath;
            }

            // Handle boolean field
            $data['declaration_agreement'] = $request->has('declaration_agreement') ? 1 : 0;

            // Update application
            $application->update($data);

            return response()->json([
                'success' => true,
                'message' => 'Application updated successfully!',
                'application' => $application
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to update application: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(ConvertApplication $application)
    {
        $this->ensureInScope($application);

        try {
            // Delete associated files
            $files = ['signature', 'officer_signature', 'official_stamp'];

            foreach ($files as $file) {
                if ($application->$file && Storage::disk('public')->exists($application->$file)) {
                    Storage::disk('public')->delete($application->$file);
                }
            }

            // Delete the application
            $application->delete();

            return response()->json([
                'success' => true,
                'message' => 'Application deleted successfully!'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete application: ' . $e->getMessage()
            ], 500);
        }
    }

}