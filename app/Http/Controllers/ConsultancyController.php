<?php
// app/Http/Controllers/ConsultancyController.php

namespace App\Http\Controllers;

use App\Models\ConsultancyApplication;
use App\Models\SearchIndex;
use App\Services\AccessControl;
use App\Services\ConsultancyRecordEraser;
use App\Services\ModuleDashboardData;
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
 * The Consultancy register: a wizard form (create and edit), quick-view data, the review / sign / reject
 * workflow, status changes and delete (recycle bin). Built the same way as Guardianship, Inheritance, Divorce
 * and Nikah: the same <x-form.*> wizard components, validation in the browser (public/js/umsc-form-kit.js)
 * and again here as the backstop.
 *
 * Workflow:  submitted -> under_review -> reviewed (guidance written) -> approved (signed by the Director) -> accomplished.
 *            A request can be rejected (with a reason) at any open stage.
 */
class ConsultancyController extends Controller
{
    /** Upload field => [stored column, folder]. Everything lives under consultancy/ on the public disk. */
    private const FILES = [
        'attachment' => ['attachment_path', 'consultancy/attachments'],
        'id_document' => ['id_document_path', 'consultancy/id_documents'],
    ];

    /** Statuses in which an officer without full access can still edit the request. */
    private const EDITABLE = ['submitted', 'under_review'];

    private function countries()
    {
        return Cache::rememberForever('countries.list', function () {
            return Countries::select('iso_3166_2', 'name', 'calling_code')->orderBy('name')->get();
        });
    }

    /** One request, limited to what the signed-in officer may see. */
    private function scoped(int|string $id): ConsultancyApplication
    {
        return AccessControl::scopeApplications(ConsultancyApplication::query())->findOrFail($id);
    }

    private function statusLabel(?string $status): string
    {
        return strtolower(FormOptions::consultancyStatusLabels()[$status] ?? (string) $status);
    }

    /** May the signed-in officer still change this request through the form? */
    private function canEditRecord(ConsultancyApplication $c): bool
    {
        return in_array($c->status, self::EDITABLE, true) || AccessControl::hasFullAccess();
    }

    /* ------------------------------------------------------------------ *
     *  Pages
     * ------------------------------------------------------------------ */

    /** Dashboard: shared registry dashboard plus the latest requests with their action buttons. */
    public function dashboard()
    {
        $applications = AccessControl::scopeApplications(ConsultancyApplication::query())->latest()->paginate(5);
        $dash = ModuleDashboardData::build('consultancy', request('period'));

        return view('consultancy.dashboard', compact('applications', 'dash'));
    }

    /** The old list address. Opens the shared status list, keeping the filters people had bookmarked. */
    public function index(Request $request)
    {
        $statusId = match ((string) $request->query('status')) {
            'submitted', 'under_review', 'reviewed' => 0,
            'approved', 'accomplished' => 10,
            'rejected' => -10,
            default => 100,
        };

        return redirect()->route('consultancy.status.applications', array_filter([
            'statusId' => $statusId,
            'q' => $request->query('search', $request->query('q')),
        ], fn ($v) => $v !== null && $v !== ''));
    }

    public function create()
    {
        return view('landing.consultancy', ['countries' => $this->countries()]);
    }

    public function edit($id)
    {
        $application = $this->scoped($id);

        if (! $this->canEditRecord($application)) {
            return redirect()->route('consultancy.show', $application->id)
                ->with('error', 'This consultation has already been reviewed. Only the Director can change it now.');
        }

        return view('landing.consultancy', ['countries' => $this->countries(), 'application' => $application]);
    }

    public function show($id)
    {
        $consultancy = $this->scoped($id);

        Helper::auditTrail('view', 'ConsultancyApplication', $consultancy->id, 'success', null, null,
            'Viewed consultancy request ' . $consultancy->application_id);

        return view('consultancy.show', compact('consultancy'));
    }

    /** JSON for the quick-view modal. */
    public function details($id): JsonResponse
    {
        $c = $this->scoped($id);

        return response()->json($c->toArray() + [
            'consultation_type_label' => $c->consultation_type_label,
            'status_label' => $c->status_label,
            'reviewer' => $c->reviewer?->full_name,
            'signatory' => $c->signatory?->full_name,
            'creator_name' => $c->creator?->full_name,
        ]);
    }

    /* ------------------------------------------------------------------ *
     *  Duplicate check (the form calls this once the phone, type and subject are known)
     * ------------------------------------------------------------------ */

    public function checkDuplicate(Request $request): JsonResponse
    {
        $phone = trim((string) $request->query('phone'));
        $type = (string) $request->query('type');
        $subject = trim((string) $request->query('subject'));
        $except = (int) $request->query('except');

        if ($phone === '' || $subject === '' || ! array_key_exists($type, FormOptions::consultationTypes())) {
            return response()->json(['state' => 'unknown']);
        }

        $existing = $this->duplicateFor($phone, $type, $subject, $except);
        if (! $existing) {
            return response()->json(['state' => 'clear']);
        }

        return response()->json([
            'state' => 'duplicate',
            'reference' => $existing->application_id,
            'message' => 'Request ' . $existing->application_id . ' (' . $this->statusLabel($existing->status)
                . ') from this telephone number already asks about the same subject. Open that request instead of lodging a second one.',
        ]);
    }

    /** A live (still open) request from the same number about the same subject and type, anywhere in the country. */
    private function duplicateFor(string $phone, string $type, string $subject, int $exceptId = 0): ?ConsultancyApplication
    {
        return ConsultancyApplication::where('applicant_phone', $phone)
            ->where('consultation_type', $type)
            ->whereRaw('LOWER(TRIM(subject)) = ?', [mb_strtolower(trim($subject))])
            ->whereIn('status', ConsultancyApplication::OPEN_STATUSES)
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->first();
    }

    /* ------------------------------------------------------------------ *
     *  Validation
     * ------------------------------------------------------------------ */

    private function validateSubmission(Request $request, ?ConsultancyApplication $existing = null)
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
        $document = ['file', 'mimes:pdf,doc,docx,jpg,jpeg,png', 'max:5120'];
        $keys = fn (array $options) => implode(',', array_keys($options));

        $rules = [
            // The applicant
            'applicant_name' => $name,
            'applicant_gender' => ['required', 'in:male,female'],
            'applicant_country' => ['required', 'string', 'size:2'],
            'applicant_phone' => ['required', $phone],
            'applicant_email' => ['nullable', 'email', 'max:150'],
            'applicant_occupation' => ['nullable', 'string', 'max:150'],

            'applicant_district' => $place,
            'applicant_municipality' => $place,
            'applicant_sub_county' => $place,
            'applicant_parish' => $place,
            'applicant_village' => $place,

            // Who is asking
            'capacity' => ['required', 'in:' . $keys(FormOptions::consultationCapacities())],
            'on_behalf_name' => array_merge([$request->input('capacity') === 'on_behalf' ? 'required' : 'nullable'], ['string', 'min:2', 'max:150']),
            'on_behalf_relationship' => [$request->input('capacity') === 'on_behalf' ? 'required' : 'nullable', 'string', 'max:100'],

            // The matter
            'consultation_type' => ['required', 'in:' . $keys(FormOptions::consultationTypes())],
            'consultation_type_other' => [$request->input('consultation_type') === 'other' ? 'required' : 'nullable', 'string', 'max:255'],
            'subject' => ['required', 'string', 'min:5', 'max:500'],
            'description' => ['required', 'string', 'min:20', 'max:5000'],
            'background_info' => ['nullable', 'string', 'max:5000'],
            'other_party_involved' => ['required', 'in:yes,no'],
            'other_party_details' => [$request->input('other_party_involved') === 'yes' ? 'required' : 'nullable', 'string', 'min:5', 'max:1000'],

            // How it should be handled
            'urgency' => ['required', 'in:' . $keys(FormOptions::consultationUrgencies())],
            'consultation_mode' => ['required', 'in:' . $keys(FormOptions::consultationModes())],
            'preferred_date' => ['nullable', 'date_format:Y-m-d'],
            'referral_source' => ['required', 'in:' . $keys(FormOptions::consultationReferrals())],
            'referral_detail' => [in_array($request->input('referral_source'), ['office', 'other'], true) ? 'required' : 'nullable', 'string', 'max:150'],
            'mosque_name' => ['nullable', 'string', 'max:150'],

            // Documents
            'attachment' => array_merge(['nullable'], $document),
            'id_document' => array_merge(['nullable'], $document),
        ];

        $foreign = $request->filled('applicant_country') && $request->input('applicant_country') !== 'UG';
        if ($foreign) {
            $rules['applicant_id_type'] = ['required', 'in:passport,refugee_id,residence_permit,other'];
            $rules['applicant_id_type_other'] = [$request->input('applicant_id_type') === 'other' ? 'required' : 'nullable', 'string', 'max:100'];
            $rules['applicant_nin'] = ['nullable', 'string', 'min:4', 'max:20', 'regex:/^[A-Za-z0-9][A-Za-z0-9\/-]*$/'];
        } else {
            // The NIN is optional: when given, it must still be a valid 14-character NIN.
            $rules['applicant_nin'] = ['nullable', 'string', 'size:14', 'regex:/^[A-Za-z0-9]{14}$/'];
        }

        $validator = Validator::make($request->all(), $rules, [
            'on_behalf_name.required' => 'Enter the name of the person this consultation is for.',
            'on_behalf_relationship.required' => 'Say how you are related to that person, or who you are to them.',
            'consultation_type_other.required' => 'Say what kind of matter this is.',
            'other_party_details.required' => 'Say who else is involved in the matter.',
            'referral_detail.required' => 'Say who referred the applicant.',
            'subject.min' => 'Give the subject in a few words (at least 5 characters).',
            'description.min' => 'Describe the matter in a little more detail (at least 20 characters), so the Sheikh can advise properly.',
            'applicant_nin.size' => 'A Ugandan NIN has 14 letters and digits.',
        ]);

        // Cross-field sanity checks that cannot be expressed as single-field rules.
        $validator->after(function ($v) use ($request, $existing) {
            $mode = $request->input('consultation_mode');
            $urgency = $request->input('urgency');

            if ($urgency === 'emergency' && $mode === 'written') {
                $v->errors()->add('consultation_mode', 'An emergency needs a conversation. Choose a call, a video call or a meeting.');
            }

            // A preferred date must not be in the past, unless the saved record already had that date.
            $preferred = $request->input('preferred_date');
            if (is_string($preferred) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $preferred)) {
                $date = Carbon::parse($preferred)->startOfDay();
                $unchanged = $existing && $existing->preferred_date && $existing->preferred_date->format('Y-m-d') === $preferred;
                if (! $unchanged && $date->lt(Carbon::today())) {
                    $v->errors()->add('preferred_date', 'The preferred date cannot be in the past.');
                }
                if ($date->gt(Carbon::today()->addYear())) {
                    $v->errors()->add('preferred_date', 'Choose a date within the next year.');
                }
            }

            // Someone asking for another person should say so: the names cannot be identical.
            if ($request->input('capacity') === 'on_behalf') {
                $applicant = mb_strtolower(trim((string) $request->input('applicant_name')));
                $other = mb_strtolower(trim((string) $request->input('on_behalf_name')));
                if ($applicant !== '' && $applicant === $other) {
                    $v->errors()->add('on_behalf_name', 'This is the applicant\'s own name. Choose "For myself", or enter the other person\'s name.');
                }
            }

            // One open request per number, type and subject.
            if ($request->filled('applicant_phone') && $request->filled('subject') && $request->filled('consultation_type')) {
                $dupe = $this->duplicateFor(
                    (string) $request->input('applicant_phone'),
                    (string) $request->input('consultation_type'),
                    (string) $request->input('subject'),
                    $existing?->id ?? 0
                );
                if ($dupe) {
                    $v->errors()->add('subject', 'A request about this subject from this telephone number is already open (' . $dupe->application_id . ').');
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
        $data = $request->except(ConsultancyApplication::PROTECTED_FIELDS);

        if ($request->input('capacity') !== 'on_behalf') {
            $data['on_behalf_name'] = null;
            $data['on_behalf_relationship'] = null;
        }
        if ($request->input('consultation_type') !== 'other') {
            $data['consultation_type_other'] = null;
        }
        if ($request->input('other_party_involved') !== 'yes') {
            $data['other_party_details'] = null;
        }
        if (! in_array($request->input('referral_source'), ['office', 'other'], true) && ! $request->filled('referral_detail')) {
            $data['referral_detail'] = null;
        }
        if (($data['applicant_country'] ?? 'UG') === 'UG') {
            $data['applicant_id_type'] = null;
            $data['applicant_id_type_other'] = null;
        } elseif (($data['applicant_id_type'] ?? null) !== 'other') {
            $data['applicant_id_type_other'] = null;
        }
        $data['applicant_nin'] = filled($request->input('applicant_nin')) ? strtoupper(trim((string) $request->input('applicant_nin'))) : null;
        $data['preferred_date'] = filled($request->input('preferred_date')) ? $request->input('preferred_date') : null;

        // The older single-line address stays filled in, for reports and for records read by older screens.
        $data['applicant_address'] = collect([
            $request->input('applicant_village'), $request->input('applicant_parish'),
            $request->input('applicant_sub_county'), $request->input('applicant_municipality'), $request->input('applicant_district'),
        ])->filter(fn ($p) => filled($p))->implode(', ');

        // An Imaam's masjid comes from their account, whatever the browser sent.
        $officer = AccessControl::user();
        if (AccessControl::role()?->slug === 'imaam' && $officer && filled($officer->mosque_name)) {
            $data['mosque_name'] = $officer->mosque_name;
        }

        foreach (['applicant_name', 'on_behalf_name'] as $f) {
            if (isset($data[$f])) {
                $data[$f] = trim(preg_replace('/\s+/', ' ', (string) $data[$f]));
            }
        }
        foreach (['subject', 'description', 'background_info'] as $f) {
            if (isset($data[$f])) {
                $data[$f] = trim((string) $data[$f]);
            }
        }

        return $data;
    }

    private function searchPayload(ConsultancyApplication $a): array
    {
        return [
            'module' => 'consultancy',
            'application_id' => $a->application_id,
            'reference_id' => $a->id,
            'title' => 'Consultation - ' . $a->consultation_type_label,
            'keywords' => ConsultancyApplication::searchKeywords($a),
            'status' => $a->status,
            'application_date' => optional($a->created_at)->toDateString(),
            'required_role' => 1,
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
        $data['application_id'] = ConsultancyApplication::generateApplicationId();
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
                $application = ConsultancyApplication::create($data);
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
                'message' => 'The request could not be saved. Nothing was recorded; your draft is still on this device. Please try again.',
            ], 500);
        }

        Helper::auditTrail('create', 'ConsultancyApplication', $application->id, 'success', null, null,
            'Registered consultancy request ' . $application->application_id);

        return response()->json([
            'success' => true,
            'message' => 'Consultation request submitted successfully',
            'id' => $application->id,
            'application_id' => $application->application_id,
        ]);
    }

    public function update(Request $request, $id): JsonResponse
    {
        $application = $this->scoped($id);

        if (! $this->canEditRecord($application)) {
            return response()->json([
                'success' => false,
                'message' => 'This consultation has already been reviewed. Only the Director can change it now.',
            ], 403);
        }

        $validator = $this->validateSubmission($request, $application);
        if ($validator->fails()) {
            return $this->validationFailed($validator);
        }

        $data = $this->prepare($request);
        $keys = ['consultation_type', 'subject', 'urgency', 'consultation_mode', 'capacity'];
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
            if (str_starts_with($old, 'consultancy/') && ! str_contains($old, '..')) {
                Storage::disk('public')->delete($old);
            }
        }

        Helper::auditTrail('update', 'ConsultancyApplication', $application->id, 'success', $before,
            $application->fresh()->only($keys),
            'Updated consultancy request ' . $application->application_id);

        return response()->json([
            'success' => true,
            'message' => 'Request updated successfully',
            'id' => $application->id,
            'application_id' => $application->application_id,
        ]);
    }

    /* ------------------------------------------------------------------ *
     *  Delete (recycle bin)
     * ------------------------------------------------------------------ */

    /** "Delete" moves the record to the recycle bin (reason required); erasing happens there. */
    public function destroy(Request $request, $id, ConsultancyRecordEraser $eraser): JsonResponse
    {
        $data = $request->validate([
            'reason' => 'required|string|min:5|max:500',
        ], [
            'reason.required' => 'Please say why this request is being deleted.',
            'reason.min' => 'Please give a little more detail (at least 5 characters).',
        ]);

        $application = $this->scoped($id);

        // Someone without full access may only delete what they could still edit or what was turned down.
        if (! AccessControl::hasFullAccess() && ! in_array($application->status, ['submitted', 'under_review', 'rejected'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'A request that has been reviewed can only be deleted by the Director.',
            ], 403);
        }

        $eraser->trash($application, $data['reason']);

        return response()->json([
            'success' => true,
            'message' => 'Request ' . $application->application_id . ' moved to the recycle bin. '
                . 'It can be restored for ' . ConsultancyRecordEraser::RETENTION_DAYS . ' days.',
        ]);
    }

    /* ------------------------------------------------------------------ *
     *  Workflow: review -> sign, reject, change status
     * ------------------------------------------------------------------ */

    /** Review: the Sheikh writes the Islamic guidance. Status becomes "reviewed" and waits for the Director's signature. */
    public function review(Request $request, $id)
    {
        $consultancy = $this->scoped($id);
        abort_unless($consultancy->isOpen(), 403, 'This consultation has already been decided.');

        $data = $request->validate([
            'islamic_guidance' => 'required|string|min:10|max:10000',
            'recommendation' => 'nullable|string|max:5000',
            'conditions' => 'nullable|string|max:5000',
            'restrictions' => 'nullable|string|max:5000',
            'quran_reference' => 'nullable|string|max:1000',
            'hadith_reference' => 'nullable|string|max:1000',
            'scholar_reference' => 'nullable|string|max:1000',
            'follow_up_date' => 'nullable|date_format:Y-m-d|after_or_equal:today',
        ]);

        $old = $consultancy->status;

        $consultancy->forceFill($data + [
            'reviewed_at' => now(),
            'reviewed_by' => AccessControl::user()?->id,
            'status' => 'reviewed',
            'rejected_at' => null,
            'rejection_reason' => null,
        ])->save();

        $this->afterStatusChange($consultancy, $old, 'Guidance written.');

        return redirect()->route('consultancy.show', $consultancy->id)
            ->with('success', 'Guidance saved. The consultation now waits for the Director\'s signature.');
    }

    /** Approve and sign (Director). */
    public function sign($id)
    {
        $consultancy = $this->scoped($id);
        abort_unless($consultancy->status === 'reviewed', 403, 'This consultation must be reviewed before signing.');

        $old = $consultancy->status;
        $consultancy->forceFill([
            'signed_at' => now(),
            'signed_by' => AccessControl::user()?->id,
            'status' => 'approved',
        ])->save();

        $this->afterStatusChange($consultancy, $old, 'Approved and signed.');

        return redirect()->route('consultancy.show', $consultancy->id)
            ->with('success', 'Consultation approved and signed successfully.');
    }

    /** Reject with a reason (form post from the record page). */
    public function reject(Request $request, $id)
    {
        $request->validate(['reason' => 'required|string|min:5|max:500'], [
            'reason.required' => 'Please give a reason for rejecting this consultation (at least 5 characters).',
            'reason.min' => 'Please give a reason for rejecting this consultation (at least 5 characters).',
        ]);

        $consultancy = $this->scoped($id);
        [$ok, $message] = $this->applyStatus($consultancy, 'rejected', (string) $request->input('reason'));

        return redirect()->route('consultancy.show', $consultancy->id)->with($ok ? 'warning' : 'error', $message);
    }

    /** Change status from the record page (form post). */
    public function updateStatus(Request $request, $id)
    {
        $request->validate([
            'status' => 'required|in:submitted,under_review,reviewed,approved,rejected,accomplished',
            'reason' => 'nullable|string|max:500',
        ]);

        $consultancy = $this->scoped($id);
        [$ok, $message] = $this->applyStatus($consultancy, (string) $request->input('status'), (string) $request->input('reason'));

        return redirect()->route('consultancy.show', $consultancy->id)->with($ok ? 'success' : 'error', $message);
    }

    /** Change status from the lists (JSON, used by the shared Change-Status modal). */
    public function updateStatusJson(Request $request, $id): JsonResponse
    {
        $request->validate([
            'status' => 'required|in:submitted,pending,under_review,reviewed,approved,rejected,accomplished',
            'reason' => 'nullable|string|max:500',
        ]);

        $consultancy = $this->scoped($id);
        $new = $request->input('status') === 'pending' ? 'submitted' : (string) $request->input('status');
        [$ok, $message, $code] = $this->applyStatus($consultancy, $new, (string) $request->input('reason'));

        return response()->json(
            ['success' => $ok, 'message' => $message, 'status' => $consultancy->status],
            $ok ? 200 : $code
        );
    }

    /**
     * The single place where a status changes, so the record page and the lists behave identically.
     *
     * @return array{0:bool,1:string,2:int}  [changed, message, HTTP code when it was refused]
     */
    private function applyStatus(ConsultancyApplication $c, string $new, string $reason): array
    {
        $reason = trim($reason);
        $old = $c->status;

        if ($new === 'rejected' && mb_strlen($reason) < 5) {
            return [false, 'Please give a reason for rejecting this consultation (at least 5 characters).', 422];
        }
        if ($old === $new) {
            return [true, 'Status is already ' . $this->statusLabel($new) . '.', 200];
        }

        // Guidance has to exist before the request can be reviewed, approved or completed.
        if (in_array($new, ['reviewed', 'approved', 'accomplished'], true) && ! filled($c->islamic_guidance)) {
            return [false, 'Write the Islamic guidance first. Open the request and choose "Write review".', 422];
        }
        // Only the Director signs.
        if (in_array($new, ConsultancyApplication::ISSUED_STATUSES, true) && ! (AccessControl::hasFullAccess() || AccessControl::can('consultancy.sign'))) {
            return [false, 'Only the Director can approve and sign guidance.', 403];
        }

        $issuing = in_array($new, ConsultancyApplication::ISSUED_STATUSES, true);

        $c->forceFill([
            'status' => $new,
            'reviewed_at' => in_array($new, ['reviewed', 'approved', 'accomplished'], true) ? ($c->reviewed_at ?? now()) : $c->reviewed_at,
            'reviewed_by' => in_array($new, ['reviewed', 'approved', 'accomplished'], true) ? ($c->reviewed_by ?? AccessControl::user()?->id) : $c->reviewed_by,
            // A signature only stands while the guidance is issued; moving the request back or rejecting it withdraws it.
            'signed_at' => $issuing ? ($c->signed_at ?? now()) : null,
            'signed_by' => $issuing ? ($c->signed_by ?? AccessControl::user()?->id) : null,
            'rejected_at' => $new === 'rejected' ? now() : null,
            'rejection_reason' => $new === 'rejected' ? $reason : null,
        ])->save();

        $this->afterStatusChange($c, $old, $new === 'rejected' ? 'Rejected. Reason: ' . $reason : null);

        return [true, $new === 'rejected'
            ? 'Consultation request rejected.'
            : 'Status changed to ' . $this->statusLabel($new) . '.', 200];
    }

    private function afterStatusChange(ConsultancyApplication $c, ?string $old, ?string $note): void
    {
        SearchIndex::where('module', 'consultancy')->where('reference_id', $c->id)->update(['status' => $c->status]);

        Helper::auditTrail(
            'consultancy.status_changed',
            'consultancy',
            (int) $c->id,
            'success',
            ['application_id' => $c->application_id, 'status' => $old],
            ['status' => $c->status],
            $note
        );
    }

    /** Printable guidance document, for requests whose guidance has been issued. */
    public function printCertificate($id)
    {
        $consultancy = $this->scoped($id);
        abort_unless($consultancy->isIssued(), 403, 'Guidance can only be printed once it has been approved and signed.');

        $certificateNumber = $consultancy->application_id;
        $qrCode = 'https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=' . urlencode(url('/consultancy/verify/' . $consultancy->id));

        return view('consultancy.certificate', compact('consultancy', 'certificateNumber', 'qrCode'));
    }
}
