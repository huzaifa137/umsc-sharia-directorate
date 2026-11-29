<?php

namespace App\Http\Controllers;

use App\Models\DivorceApplication;
use App\Models\InheritanceApplication;
use App\Models\NikkahApplication;
use App\Models\SearchIndex;
use App\Services\AccessControl;
use App\Services\CertificateVerifier;
use App\Services\EstateCalculator;
use App\Services\FaraidCalculator;
use App\Services\InheritanceRecordEraser;
use App\Services\InheritanceSettlement;
use App\Support\FormOptions;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Webpatser\Countries\Countries;

/**
 * The Inheritance (estate) register: create, edit, look up the marriage, settle the estate.
 * Same wizard components as the Nikah and Divorce forms (public/js/umsc-form-kit.js); validation runs
 * in the browser and again here as the backstop.
 *
 * What it adds over Divorce: a list of properties and of named heirs (repeating rows), the estate
 * waterfall and Fara'id shares computed from what was entered (see InheritanceSettlement), a link to
 * the Nikah record of the marriage, and a national duplicate check so one estate is registered once.
 */
class InheritanceController extends Controller
{
    /** Which head-count a named heir counts against. */
    private const MEMBER_COUNT_FIELD = [
        'wife' => 'spouse_count', 'husband' => 'spouse_count',
        'son' => 'sons_count', 'daughter' => 'daughters_count',
        'grandson' => 'grandsons_count', 'granddaughter' => 'granddaughters_count',
        'full_brother' => 'full_brothers', 'full_sister' => 'full_sisters',
        'paternal_brother' => 'paternal_brothers', 'paternal_sister' => 'paternal_sisters',
        'uterine_brother' => 'uterine_brothers', 'uterine_sister' => 'uterine_sisters',
    ];

    /** The columns of inheritance_heirs that come from the form. */
    private const HEIR_COUNTS = [
        'spouse_count', 'sons_count', 'daughters_count', 'grandsons_count', 'granddaughters_count',
        'full_brothers', 'full_sisters', 'paternal_brothers', 'paternal_sisters', 'uterine_brothers', 'uterine_sisters',
    ];

    private const HEIR_FLAGS = [
        'father_alive', 'mother_alive', 'paternal_grandfather_alive', 'paternal_grandmother_alive',
        'maternal_grandmother_alive', 'pregnant_heir', 'minor_heirs',
    ];

    private function countries()
    {
        return Cache::rememberForever('countries.list', function () {
            return Countries::select('iso_3166_2', 'name', 'calling_code')->orderBy('name')->get();
        });
    }

    /* ------------------------------------------------------------------ *
     *  Pages
     * ------------------------------------------------------------------ */

    public function create()
    {
        return view('landing.inheritance', ['countries' => $this->countries()]);
    }

    public function edit($id)
    {
        $application = AccessControl::scopeApplications(InheritanceApplication::with(['properties', 'heirs', 'members', 'verification']))
            ->findOrFail($id);

        if ($application->status === 'accomplished' && ! AccessControl::can('inheritance.approve')) {
            return redirect()->route('inheritance.status.applications', 100)
                ->with('error', 'A finalised estate can only be changed by the Director.');
        }

        return view('landing.inheritance', [
            'countries' => $this->countries(),
            'application' => $application,
            'prefill' => $this->flatten($application),
        ]);
    }

    /**
     * One flat {field-name: value} map for the form, in the names the inputs carry. The repeating
     * rows use the same bracket names as their inputs (properties[0][type]), which is what lets the
     * wizard's proven prefill path restore them without special cases.
     */
    private function flatten(InheritanceApplication $a): array
    {
        $out = Arr::except($a->toArray(), ['properties', 'heirs', 'members', 'verification']);

        if ($a->heirs) {
            $out = array_merge($out, Arr::except($a->heirs->toArray(), ['id', 'inheritance_application_id', 'created_at', 'updated_at']));
        }
        if ($a->verification) {
            $out['imam_name'] = $a->verification->imam_name;
            $out['imam_reg_number'] = $a->verification->imam_reg_number;
            $out['mosque_name'] = $a->verification->mosque_name;
        }
        foreach ($a->properties as $i => $p) {
            foreach (['type', 'description', 'value', 'location', 'reference', 'ownership_percent'] as $f) {
                $out["properties[{$i}][{$f}]"] = $p->{$f};
            }
            $out["properties[{$i}][is_disputed]"] = $p->is_disputed ? '1' : '0';
        }
        foreach ($a->members as $i => $m) {
            foreach (['full_name', 'relationship', 'gender', 'date_of_birth', 'nin', 'phone', 'guardian_name', 'notes'] as $f) {
                $out["members[{$i}][{$f}]"] = $m->{$f};
            }
        }

        return array_filter($out, fn ($v) => $v !== null && $v !== '' && ! is_array($v));
    }

    /* ------------------------------------------------------------------ *
     *  Lookups used by the form
     * ------------------------------------------------------------------ */

    /**
     * Find the Nikah record of the marriage and offer to fill in the deceased and the surviving spouse
     * (either spouse may be the one who died, so the form gets both ways round).
     */
    public function lookupMarriage(Request $request): JsonResponse
    {
        $reference = strtoupper(trim((string) $request->query('reference')));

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
                'message' => 'This marriage has no issued certificate yet (it is "' . $nikah->status . '"). Ask the registering office to finish it first.',
            ]);
        }

        $divorce = DivorceApplication::where('nikah_reference', $reference)->where('status', 'accomplished')->first();
        if ($divorce) {
            return response()->json([
                'state' => 'dissolved',
                'message' => 'This marriage was dissolved by divorce (' . $divorce->application_id . '). A divorced wife is not an heir, so it cannot be linked as the '
                    . 'surviving marriage. If the couple remarried, link the new Nikah record. If the divorce was revocable and the iddah had not ended, record the wife as an heir without linking.',
            ]);
        }

        $names = [
            'groom' => trim($nikah->groom_given_name . ' ' . $nikah->groom_surname),
            'bride' => trim($nikah->bride_given_name . ' ' . $nikah->bride_surname),
        ];

        $inScope = AccessControl::scopeApplications(NikkahApplication::query())->whereKey($nikah->id)->exists();
        if (! $inScope) {
            return response()->json([
                'state' => 'elsewhere',
                'couple' => CertificateVerifier::maskName($names['groom']) . ' & ' . CertificateVerifier::maskName($names['bride']),
                'message' => 'This marriage was registered outside your area, so its details are not shown. The reference is valid and will be linked; '
                    . 'enter the deceased and the spouse yourself.',
            ]);
        }

        // Other living marriages of the same husband: each additional wife shares the wives' one eighth (or quarter).
        $others = [];
        if (filled($nikah->groomNIN)) {
            $others = NikkahApplication::where('groomNIN', $nikah->groomNIN)
                ->where('id', '!=', $nikah->id)->where('status', 'approved')
                ->whereNotIn('application_id', DivorceApplication::where('status', 'accomplished')->whereNotNull('nikah_reference')->pluck('nikah_reference'))
                ->limit(4)->get(['application_id', 'bride_given_name', 'bride_surname'])
                ->map(fn ($n) => ['reference' => $n->application_id, 'wife' => CertificateVerifier::maskName(trim($n->bride_given_name . ' ' . $n->bride_surname))])
                ->all();
        }

        $person = function (string $who) use ($nikah) {
            return [
                'deceased_name' => trim($nikah->{"{$who}_given_name"} . ' ' . $nikah->{"{$who}_surname"}),
                'gender' => $who === 'groom' ? 'male' : 'female',
                'deceased_nin' => $who === 'groom' ? $nikah->groomNIN : $nikah->brideNIN,
                'deceased_country' => $nikah->{"{$who}_country"},
                'deceased_id_type' => $nikah->{"{$who}_id_type"},
                'deceased_id_type_other' => $nikah->{"{$who}_id_type_other"},
                'tribe' => $nikah->{"{$who}_tribe"},
                'residence_district' => $nikah->{"{$who}_district"},
                'residence_municipality' => $nikah->{"{$who}_county"},
                'residence_sub_county' => $nikah->{"{$who}_sub_county"},
                'residence_parish' => $nikah->{"{$who}_parish"},
                'residence_village' => $nikah->{"{$who}_village"},
                'marital_status' => 'married',
            ];
        };

        $survivor = fn (string $who) => [
            'spouse_name' => trim($nikah->{"{$who}_given_name"} . ' ' . $nikah->{"{$who}_surname"}),
            'spouse_nin' => $nikah->{$who === 'groom' ? 'groomNIN' : 'brideNIN'},
        ];

        $husbandDied = array_merge($person('groom'), $survivor('bride'), ['spouse_count' => (string) min(1 + count($others), 4)]);
        $wifeDied = array_merge($person('bride'), $survivor('groom'), ['spouse_count' => '1']);

        return response()->json([
            'state' => 'found',
            'reference' => $nikah->application_id,
            'couple' => $names['groom'] . ' & ' . $names['bride'],
            'registered_on' => ($nikah->approved_at ?: $nikah->created_at)?->format('j F Y'),
            'options' => [
                ['key' => 'groom', 'label' => 'The husband died: ' . $names['groom'], 'fill' => array_filter($husbandDied, fn ($v) => $v !== null && $v !== '')],
                ['key' => 'bride', 'label' => 'The wife died: ' . $names['bride'], 'fill' => array_filter($wifeDied, fn ($v) => $v !== null && $v !== '')],
            ],
            'other_marriages' => $others,
            'message' => 'Choose which spouse died to fill in their details and the surviving spouse.',
        ]);
    }

    /** National duplicate check: is an estate already registered for this person? Reveals no details. */
    public function checkDuplicate(Request $request): JsonResponse
    {
        $existing = $this->activeEstateFor(
            strtoupper(trim((string) $request->query('nin'))),
            trim((string) $request->query('name')),
            (string) $request->query('date_of_death'),
            (int) $request->query('except')
        );

        if (! $existing) {
            return response()->json(['state' => 'clear']);
        }

        return response()->json([
            'state' => 'duplicate',
            'application_id' => $existing->application_id,
            'message' => 'An estate for this person is already registered as ' . $existing->application_id . ' ('
                . $this->statusLabel($existing->status) . '). Open that record instead of registering a second one.',
        ]);
    }

    /** An estate application for this deceased that is still alive (not rejected, not in the recycle bin). */
    private function activeEstateFor(string $nin, string $name, string $dateOfDeath, int $exceptId = 0): ?InheritanceApplication
    {
        if ($nin === '' && ($name === '' || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateOfDeath))) {
            return null;
        }

        return InheritanceApplication::where('status', '!=', 'rejected')
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->where(function ($q) use ($nin, $name, $dateOfDeath) {
                if ($nin !== '') {
                    $q->whereRaw('UPPER(deceased_nin) = ?', [$nin]);
                } else {
                    $q->whereRaw('LOWER(deceased_name) = ?', [mb_strtolower($name)])->whereDate('date_of_death', $dateOfDeath);
                }
            })
            ->first();
    }

    private function statusLabel(?string $status): string
    {
        return strtolower(FormOptions::inheritanceStatusLabels()[$status] ?? (string) $status);
    }

    /**
     * The estate and Fara'id figures for whatever has been entered so far. Used by the live panel on the
     * form and the review step. Stateless: nothing is stored.
     */
    public function calculate(Request $request): JsonResponse
    {
        $in = $request->only(array_merge(
            ['gender', 'has_will', 'will_value', 'dispute_status', 'properties',
                'funeral_expenses', 'outstanding_debts', 'unpaid_zakat', 'other_liabilities', 'debts_owed_to_estate'],
            self::HEIR_COUNTS,
            self::HEIR_FLAGS
        ));

        if (isset($in['properties']) && ! is_array($in['properties'])) {
            $in['properties'] = [];
        }
        $in['properties'] = array_slice((array) ($in['properties'] ?? []), 0, 100);

        return response()->json(InheritanceSettlement::fromInput($in));
    }

    /* ------------------------------------------------------------------ *
     *  Validation
     * ------------------------------------------------------------------ */

    private function validateSubmission(Request $request, ?InheritanceApplication $existing = null)
    {
        $phone = function (string $attribute, $value, $fail) {
            if ($value === null || $value === '') {
                return;
            }
            $label = str_replace('_', ' ', preg_replace('/^.*\./', '', $attribute));
            if (! preg_match('/^\+\d{6,15}$/', $value)) {
                return $fail("The {$label} is not a valid phone number.");
            }
            if (str_starts_with($value, '+256') && ! preg_match('/^\+256[2-9]\d{8}$/', $value)) {
                return $fail('A Ugandan telephone number must have 9 digits after +256.');
            }
        };

        $amount = function (string $attribute, $value, $fail) {
            if ($value === null || $value === '') {
                return;
            }
            if (! preg_match('/^(\d{1,3}(,\d{3})+|\d+)(\.\d{1,2})?$/', (string) $value)) {
                return $fail('Enter the amount in numbers only, for example 2500000.');
            }
            if ((float) str_replace(',', '', (string) $value) > 9999999999999) {
                return $fail('That amount is too large.');
            }
        };

        $name = ['required', 'string', 'min:2', 'max:150', "regex:/^[\\p{L}][\\p{L} .'’-]*$/u"];
        $place = ['required', 'string', 'max:100'];
        $count = ['required', 'integer', 'min:0', 'max:60'];
        $yesNo = ['required', 'in:yes,no'];

        $foreign = $request->filled('deceased_country') && $request->input('deceased_country') !== 'UG';
        $dod = $request->input('date_of_death');

        $rules = [
            'nikah_reference' => ['nullable', 'string', 'max:50', 'regex:/^NK-UMSC[0-9]{6,20}$/', function ($attr, $value, $fail) {
                if ($value === null || $value === '') {
                    return;
                }
                $nikah = NikkahApplication::where('application_id', $value)->first();
                if (! $nikah) {
                    return $fail('No Nikah record has this reference.');
                }
                if ($nikah->status !== 'approved') {
                    return $fail('This marriage has no issued certificate yet.');
                }
                if (DivorceApplication::where('nikah_reference', $value)->where('status', 'accomplished')->exists()) {
                    return $fail('This marriage was dissolved by divorce and cannot be linked.');
                }
            }],

            // The deceased
            'deceased_name' => $name,
            'gender' => ['required', 'in:male,female'],
            'date_of_birth' => ['nullable', 'date_format:Y-m-d', 'after:1850-12-31', 'before_or_equal:today'],
            'date_of_death' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after:1949-12-31'],
            'place_of_death' => ['required', 'string', 'max:150'],
            'cause_of_death' => ['nullable', 'string', 'max:255'],
            'death_certificate_number' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9][A-Za-z0-9\/ .-]*$/'],
            'burial_place' => ['nullable', 'string', 'max:150'],
            'burial_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:date_of_death'],
            'deceased_country' => ['required', 'string', 'size:2'],
            'tribe' => ['nullable', 'string', 'max:100'],
            'marital_status' => ['required', 'in:' . implode(',', array_keys(FormOptions::maritalStatuses()))],
            'occupation' => ['nullable', 'string', 'max:150'],
            'residence_district' => $place,
            'residence_municipality' => $place,
            'residence_sub_county' => $place,
            'residence_parish' => $place,
            'residence_village' => $place,

            // The applicant
            'applicant_name' => $name,
            'relationship' => ['required', 'in:' . implode(',', array_keys(FormOptions::applicantRelationships()))],
            'applicant_nin' => ['nullable', 'string', 'min:4', 'max:30', 'regex:/^[A-Za-z0-9][A-Za-z0-9\/-]*$/'],
            'applicant_phone' => ['required', $phone],
            'applicant_email' => ['nullable', 'email', 'max:150'],
            'applicant_address' => ['nullable', 'string', 'max:200'],

            // Properties (repeating rows)
            'properties' => ['required', 'array', 'min:1', 'max:100'],
            'properties.*.type' => ['required', 'in:' . implode(',', array_keys(FormOptions::propertyTypes()))],
            'properties.*.description' => ['required', 'string', 'min:3', 'max:255'],
            'properties.*.value' => ['required', $amount],
            'properties.*.location' => ['nullable', 'string', 'max:150'],
            'properties.*.reference' => ['nullable', 'string', 'max:100'],
            'properties.*.ownership_percent' => ['nullable', 'integer', 'min:1', 'max:100'],
            'properties.*.is_disputed' => ['nullable', 'in:0,1'],

            // Liabilities
            'funeral_expenses' => ['nullable', $amount],
            'outstanding_debts' => ['nullable', $amount],
            'unpaid_zakat' => ['nullable', $amount],
            'other_liabilities' => ['nullable', $amount],
            'debts_owed_to_estate' => ['nullable', $amount],

            // Will, court, disputes
            'has_will' => $yesNo,
            'will_value' => ['required_if:has_will,yes', 'nullable', $amount],
            'will_beneficiary' => ['nullable', 'string', 'max:200'],
            'will_notes' => ['nullable', 'string', 'max:1000'],
            'court_order' => ['required', 'in:' . implode(',', array_keys(FormOptions::courtOrders()))],
            'court_reference' => ['required_unless:court_order,none', 'nullable', 'string', 'max:100'],
            'dispute_status' => $yesNo,
            'dispute_notes' => ['required_if:dispute_status,yes', 'nullable', 'string', 'min:10', 'max:1000'],

            // Heirs
            'spouse_name' => ['nullable', 'string', 'max:150'],
            'spouse_nin' => ['nullable', 'string', 'max:30'],
            'father_name' => ['nullable', 'string', 'max:150'],
            'mother_name' => ['nullable', 'string', 'max:150'],
            'heirs_notes' => ['nullable', 'string', 'max:1000'],
            'paternal_grandfather_alive' => ['nullable', 'in:yes,no'],
            'paternal_grandmother_alive' => ['nullable', 'in:yes,no'],
            'maternal_grandmother_alive' => ['nullable', 'in:yes,no'],
            'father_alive' => $yesNo,
            'mother_alive' => $yesNo,
            'pregnant_heir' => $yesNo,
            'minor_heirs' => $yesNo,

            'members' => ['nullable', 'array', 'max:60'],
            'members.*.full_name' => $name,
            'members.*.relationship' => ['required', 'in:' . implode(',', array_keys(FormOptions::heirRelationships()))],
            'members.*.gender' => ['nullable', 'in:male,female'],
            'members.*.date_of_birth' => ['nullable', 'date_format:Y-m-d', 'after:1850-12-31', 'before_or_equal:today'],
            'members.*.nin' => ['nullable', 'string', 'max:30'],
            'members.*.phone' => ['nullable', $phone],
            'members.*.guardian_name' => ['nullable', 'string', 'max:150'],
            'members.*.notes' => ['nullable', 'string', 'max:300'],

            // Verification
            'imam_name' => ['required', 'string', 'max:150'],
            'imam_reg_number' => ['nullable', 'string', 'max:100'],
            'mosque_name' => ['required', 'string', 'max:150'],

            // Documents
            'death_certificate' => [
                ($existing && $existing->death_certificate_path) ? 'nullable' : 'required',
                'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120',
            ],
            'will_document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'family_tree' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'lc1_letter' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ];

        foreach (self::HEIR_COUNTS as $field) {
            $rules[$field] = $count;
        }
        $rules['spouse_count'] = ['required', 'integer', 'min:0', $request->input('gender') === 'female' ? 'max:1' : 'max:4'];

        // Many older Ugandans never received a NIN. A death certificate number identifies them instead,
        // and the duplicate check then falls back to name and date of death.
        $ninRule = ['string', 'min:4', 'max:30', 'regex:/^[A-Za-z0-9][A-Za-z0-9\/-]*$/'];
        if ($foreign) {
            $rules['deceased_id_type'] = ['required', 'in:passport,refugee_id,residence_permit,other'];
            $rules['deceased_id_type_other'] = [$request->input('deceased_id_type') === 'other' ? 'required' : 'nullable', 'string', 'max:100'];
            $rules['deceased_nin'] = array_merge(['required'], $ninRule);
        } else {
            $rules['deceased_nin'] = array_merge(['required_without:death_certificate_number', 'nullable'], $ninRule);
        }

        $validator = Validator::make($request->all(), $rules, [
            'date_of_death.before_or_equal' => 'The date of death cannot be in the future.',
            'burial_date.after_or_equal' => 'The burial date cannot be before the date of death.',
            'properties.required' => 'Record at least one asset of the estate.',
            'properties.min' => 'Record at least one asset of the estate.',
            'will_value.required_if' => 'Enter what the will leaves to others (UGX).',
            'court_reference.required_unless' => 'Enter the court or letters-of-administration reference.',
            'dispute_notes.required_if' => 'Describe the dispute and who is involved.',
            'deceased_nin.required' => "Enter the deceased's ID document number.",
            'deceased_nin.required_without' => "Enter the deceased's National ID number (NIN), or the death certificate number if they had none.",
            'death_certificate.required' => 'Upload the death certificate (PDF or photo, up to 5 MB).',
            'spouse_count.max' => $request->input('gender') === 'female'
                ? 'A woman has only one husband.' : 'A man may have at most four wives.',
        ]);

        $validator->after(function ($v) use ($request, $existing) {
            $g = $request->input('gender');
            $status = $request->input('marital_status');
            $spouses = (int) $request->input('spouse_count');

            if ($spouses > 0 && in_array($status, ['single', 'widowed'], true)) {
                $v->errors()->add('spouse_count', 'A person recorded as ' . $status . ' cannot have a surviving spouse. Correct the marital status or set the spouses to 0.');
            }

            $d = strtoupper(trim((string) $request->input('deceased_nin')));
            $a = strtoupper(trim((string) $request->input('applicant_nin')));
            if ($d !== '' && $d === $a) {
                $v->errors()->add('applicant_nin', 'The applicant cannot be the deceased: the ID numbers are the same.');
            }

            if ($request->input('date_of_birth') && $request->input('date_of_death')
                && $request->input('date_of_birth') > $request->input('date_of_death')) {
                $v->errors()->add('date_of_birth', 'The date of birth cannot be after the date of death.');
            }

            // Named heirs cannot outnumber the head-count they belong to.
            $named = [];
            foreach ((array) $request->input('members', []) as $i => $m) {
                $rel = $m['relationship'] ?? null;
                if (isset(self::MEMBER_COUNT_FIELD[$rel])) {
                    $named[self::MEMBER_COUNT_FIELD[$rel]][] = $i;
                } elseif (in_array($rel, ['father', 'mother', 'paternal_grandfather'], true)) {
                    $flag = $rel . '_alive';
                    if ($request->input($flag) !== 'yes') {
                        $v->errors()->add("members.{$i}.relationship", 'The ' . str_replace('_', ' ', $rel) . ' is recorded as not alive.');
                    }
                }

                // A minor heir needs a named guardian.
                $dob = $m['date_of_birth'] ?? null;
                if ($dob && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dob) && empty($m['guardian_name'])
                    && Carbon::parse($dob)->diffInYears(Carbon::parse($request->input('date_of_death') ?: now())) < 18) {
                    $v->errors()->add("members.{$i}.guardian_name", 'This heir is under 18. Name the guardian who will hold their share.');
                }
            }
            foreach ($named as $field => $rows) {
                if (count($rows) > (int) $request->input($field)) {
                    $v->errors()->add("members.{$rows[0]}.relationship", 'More heirs are named here than the count recorded (' . (int) $request->input($field) . '). Correct the count or remove a row.');
                }
            }

            // If linked to a marriage, the deceased must be one of its spouses (compared by ID number only).
            $ref = strtoupper(trim((string) $request->input('nikah_reference')));
            if ($ref !== '' && $d !== '') {
                $nikah = NikkahApplication::where('application_id', $ref)->first(['groomNIN', 'brideNIN']);
                $ids = array_filter([strtoupper(trim((string) $nikah?->groomNIN)), strtoupper(trim((string) $nikah?->brideNIN))]);
                if ($nikah && $ids && ! in_array($d, $ids, true)) {
                    $v->errors()->add('nikah_reference', 'The deceased\'s ID number does not match either spouse on this Nikah record. Check the reference or the ID number.');
                }
            }

            // One estate, registered once, nationally.
            $dup = $this->activeEstateFor(
                strtoupper(trim((string) $request->input('deceased_nin'))),
                trim((string) $request->input('deceased_name')),
                (string) $request->input('date_of_death'),
                $existing?->id ?? 0
            );
            if ($dup) {
                $v->errors()->add(filled($request->input('deceased_nin')) ? 'deceased_nin' : 'deceased_name', 'An estate for this person is already registered as ' . $dup->application_id . ' (' . $this->statusLabel($dup->status) . ').');
            }
        });

        return $validator;
    }

    /* ------------------------------------------------------------------ *
     *  Preparing what is stored
     * ------------------------------------------------------------------ */

    private function amount($v): float
    {
        return max(0.0, round((float) preg_replace('/[^0-9.]/', '', (string) ($v ?? 0)), 2));
    }

    /** Values for the application row, with everything that does not apply to the chosen answers cleared. */
    private function prepare(Request $request): array
    {
        $fillable = (new InheritanceApplication())->getFillable();
        $data = Arr::only($request->except(InheritanceApplication::PROTECTED_FIELDS), $fillable);

        // Both ID numbers are optional (not everyone has one): store NULL, never an empty string.
        foreach (['deceased_nin', 'applicant_nin'] as $k) {
            $id = strtoupper(trim((string) $request->input($k)));
            $data[$k] = $id !== '' ? $id : null;
        }

        foreach (['funeral_expenses', 'outstanding_debts', 'unpaid_zakat', 'other_liabilities', 'debts_owed_to_estate'] as $k) {
            $data[$k] = $this->amount($request->input($k));
        }

        if ($request->input('has_will') === 'yes') {
            $data['will_value'] = $this->amount($request->input('will_value'));
        } else {
            $data['will_value'] = null;
            $data['will_beneficiary'] = null;
            $data['will_notes'] = null;
        }

        if ($request->input('court_order') === 'none') {
            $data['court_reference'] = null;
        }
        if ($request->input('dispute_status') !== 'yes') {
            $data['dispute_notes'] = null;
        }

        if (($data['deceased_country'] ?? 'UG') === 'UG') {
            $data['deceased_id_type'] = null;
            $data['deceased_id_type_other'] = null;
        } elseif (($data['deceased_id_type'] ?? null) !== 'other') {
            $data['deceased_id_type_other'] = null;
        }

        // The single-line residence the older screens and certificates read.
        $data['last_residence'] = collect(['village', 'parish', 'sub_county', 'municipality', 'district'])
            ->map(fn ($l) => trim((string) $request->input("residence_{$l}")))->filter()->implode(', ');

        // The estate's headline value is always worked out, never typed.
        $properties = $this->propertyRows($request);
        $estate = EstateCalculator::compute($properties, ['debts_owed_to_estate' => $data['debts_owed_to_estate']]);
        $data['total_estate_value'] = $estate['gross'];

        // The link to the marriage is always re-derived from the reference, never trusted from input.
        $reference = strtoupper(trim((string) $request->input('nikah_reference')));
        $nikah = $reference !== '' ? NikkahApplication::where('application_id', $reference)->first() : null;
        $data['nikah_reference'] = $nikah?->application_id;
        $data['nikah_application_id'] = $nikah?->id;

        return $data;
    }

    private function propertyRows(Request $request): array
    {
        return collect((array) $request->input('properties', []))->filter(fn ($row) => is_array($row))->values()->map(fn ($p) => [
            'type' => $p['type'] ?? 'other',
            'description' => trim((string) ($p['description'] ?? '')),
            'value' => $this->amount($p['value'] ?? 0),
            'location' => filled($p['location'] ?? null) ? trim($p['location']) : null,
            'reference' => filled($p['reference'] ?? null) ? trim($p['reference']) : null,
            'ownership_percent' => (int) (($p['ownership_percent'] ?? '') !== '' ? $p['ownership_percent'] : 100),
            'is_disputed' => ($p['is_disputed'] ?? '0') === '1',
        ])->all();
    }

    private function heirRow(Request $request): array
    {
        $row = [];
        foreach (self::HEIR_COUNTS as $f) {
            $row[$f] = (int) $request->input($f, 0);
        }
        foreach (self::HEIR_FLAGS as $f) {
            $row[$f] = in_array($request->input($f), ['yes', 'no'], true) ? $request->input($f) : null;
        }
        $hasSpouse = $row['spouse_count'] > 0;
        $row['spouse_name'] = $hasSpouse ? trim((string) $request->input('spouse_name')) ?: null : null;
        $row['spouse_nin'] = $hasSpouse ? strtoupper(trim((string) $request->input('spouse_nin'))) ?: null : null;
        $row['father_name'] = $row['father_alive'] === 'yes' ? trim((string) $request->input('father_name')) ?: null : null;
        $row['mother_name'] = $row['mother_alive'] === 'yes' ? trim((string) $request->input('mother_name')) ?: null : null;
        $row['heirs_notes'] = trim((string) $request->input('heirs_notes')) ?: null;

        return $row;
    }

    private function memberRows(Request $request): array
    {
        return collect((array) $request->input('members', []))->filter(fn ($row) => is_array($row))->values()->map(fn ($m) => [
            'full_name' => trim((string) $m['full_name']),
            'relationship' => $m['relationship'],
            'gender' => ($m['gender'] ?? '') ?: null,
            'date_of_birth' => ($m['date_of_birth'] ?? '') ?: null,
            'nin' => filled($m['nin'] ?? null) ? strtoupper(trim($m['nin'])) : null,
            'phone' => ($m['phone'] ?? '') ?: null,
            'guardian_name' => filled($m['guardian_name'] ?? null) ? trim($m['guardian_name']) : null,
            'notes' => filled($m['notes'] ?? null) ? trim($m['notes']) : null,
        ])->all();
    }

    private function verificationRow(Request $request): array
    {
        // An Imaam's name and masjid come from their account, whatever the browser sent.
        $name = trim((string) $request->input('imam_name'));
        $mosque = trim((string) $request->input('mosque_name'));
        $officer = AccessControl::user();
        if (AccessControl::role()?->slug === 'imaam' && $officer) {
            $name = trim($officer->firstname . ' ' . $officer->lastname);
            if (filled($officer->mosque_name)) {
                $mosque = $officer->mosque_name;
            }
        }

        return [
            'imam_name' => $name,
            'imam_reg_number' => trim((string) $request->input('imam_reg_number')) ?: null,
            'mosque_name' => $mosque,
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

    private function auditSummary(InheritanceApplication $a): array
    {
        return $a->only(['status', 'date_of_death', 'nikah_reference', 'total_estate_value', 'dispute_status', 'has_will']);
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

        $stored = [];
        try {
            $application = DB::transaction(function () use ($request, &$stored) {
                $data = $this->prepare($request);

                do {
                    $applicationId = 'INH-UMSC' . Carbon::now()->format('dmy') . random_int(1000000, 9999999);
                } while (InheritanceApplication::withTrashed()->where('application_id', $applicationId)->exists());

                $data['application_id'] = $applicationId;
                $data['status'] = 'submitted';
                $data = array_merge($data, AccessControl::officerStamp());

                foreach (InheritanceApplication::DOCUMENTS as $input => [$column, $dir]) {
                    if ($request->hasFile($input)) {
                        $data[$column] = $stored[] = $request->file($input)->store($dir, 'public');
                    }
                }

                $application = InheritanceApplication::create($data);
                $this->saveRelations($application, $request);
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
                // Only while APP_DEBUG is on (local development): the real reason, so it can be fixed fast.
                'detail' => config('app.debug') ? class_basename($e) . ': ' . $e->getMessage() : null,
            ], 500);
        }

        Helper::auditTrail('create', 'InheritanceApplication', $application->id, 'success', null, null,
            'Registered estate application ' . $application->application_id
            . ($application->nikah_reference ? ' for marriage ' . $application->nikah_reference : ''));

        return response()->json([
            'success' => true,
            'message' => 'Estate application submitted successfully',
            'id' => $application->id,
            'application_id' => $application->application_id,
        ]);
    }

    public function update(Request $request, $id): JsonResponse
    {
        $application = AccessControl::scopeApplications(InheritanceApplication::query())->findOrFail($id);

        if ($application->status === 'accomplished' && ! AccessControl::can('inheritance.approve')) {
            return response()->json([
                'success' => false,
                'message' => 'A finalised estate can only be changed by the Director.',
            ], 403);
        }

        $validator = $this->validateSubmission($request, $application);
        if ($validator->fails()) {
            return $this->validationFailed($validator);
        }

        $before = $this->auditSummary($application);
        $new = [];
        $replaced = [];

        try {
            DB::transaction(function () use ($request, $application, &$new, &$replaced) {
                $data = $this->prepare($request);

                foreach (InheritanceApplication::DOCUMENTS as $input => [$column, $dir]) {
                    if ($request->hasFile($input)) {
                        $data[$column] = $new[] = $request->file($input)->store($dir, 'public');
                        $replaced[] = $application->{$column};
                    }
                }

                $application->update($data);
                $this->saveRelations($application, $request);
                Helper::syncSearchIndex($this->searchPayload($application->fresh()));
            });
        } catch (\Throwable $e) {
            report($e);
            foreach ($new as $path) {
                Storage::disk('public')->delete($path);
            }

            return response()->json([
                'success' => false,
                'message' => 'The changes could not be saved. The record is unchanged. Please try again.',
                'detail' => config('app.debug') ? class_basename($e) . ': ' . $e->getMessage() : null,
            ], 500);
        }

        // Only now that the new documents are safely recorded do the old files go.
        foreach (array_filter($replaced) as $old) {
            Storage::disk('public')->delete($old);
        }

        Helper::auditTrail('update', 'InheritanceApplication', $application->id, 'success', $before,
            $this->auditSummary($application->fresh()),
            'Updated estate application ' . $application->application_id);

        return response()->json([
            'success' => true,
            'message' => 'Application updated successfully',
            'id' => $application->id,
            'application_id' => $application->application_id,
        ]);
    }

    /** Properties, heirs, named heirs and the verifying imam. Replaces whatever was there. */
    private function saveRelations(InheritanceApplication $application, Request $request): void
    {
        $application->properties()->delete();
        foreach ($this->propertyRows($request) as $row) {
            $application->properties()->create($row);
        }

        $application->heirs()->updateOrCreate([], $this->heirRow($request));

        $application->members()->delete();
        foreach ($this->memberRows($request) as $row) {
            $application->members()->create($row);
        }

        $application->verification()->updateOrCreate([], $this->verificationRow($request) + ['verification_date' => now()->toDateString()]);
    }

    private function searchPayload(InheritanceApplication $a): array
    {
        return [
            'module' => 'inheritance',
            'application_id' => $a->application_id,
            'reference_id' => $a->id,
            'title' => $a->searchTitle(),
            'keywords' => $a->searchKeywords(),
            'status' => $a->status,
            'application_date' => optional($a->created_at)->toDateString(),
            'required_role' => 1, // Imaam
        ];
    }

    /* ------------------------------------------------------------------ *
     *  Read
     * ------------------------------------------------------------------ */

    /** Everything the quick-view modal and the record page need, including the settlement. */
    public function details($id): JsonResponse
    {
        $application = AccessControl::scopeApplications(
            InheritanceApplication::with(['properties', 'heirs', 'members', 'verification'])
        )->findOrFail($id);

        return response()->json(array_merge($application->toArray(), [
            'status_label' => FormOptions::inheritanceStatusLabels()[$application->status] ?? $application->status,
            'settlement' => InheritanceSettlement::fromApplication($application),
        ]));
    }

    /* ------------------------------------------------------------------ *
     *  Delete (recycle bin) and review decisions
     * ------------------------------------------------------------------ */

    /** "Delete" moves the record to the recycle bin (reason required); erasing happens there. */
    public function destroy(Request $request, $id, InheritanceRecordEraser $eraser): JsonResponse
    {
        $data = $request->validate([
            'reason' => 'required|string|min:5|max:500',
        ], [
            'reason.required' => 'Please say why this application is being deleted.',
            'reason.min' => 'Please give a little more detail (at least 5 characters).',
        ]);

        $application = AccessControl::scopeApplications(InheritanceApplication::query())->findOrFail($id);

        $eraser->trash($application, $data['reason']);

        return response()->json([
            'success' => true,
            'message' => 'Application ' . $application->application_id . ' moved to the recycle bin. '
                . 'It can be restored for ' . InheritanceRecordEraser::RETENTION_DAYS . ' days.',
        ]);
    }

    /**
     * Director decision: submitted -> accomplished (finalised) or rejected (reason required).
     * Finalising is refused while the record is not ready to be relied on (see readinessProblems).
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

        $application = AccessControl::scopeApplications(InheritanceApplication::with(['heirs', 'properties', 'members']))->findOrFail($id);
        $old = $application->status;

        // Under an approval workflow? Then this click is a chain action (or a pointer to the case page).
        if ($bridged = \App\Services\Approvals\ApprovalBridge::handle('inheritance', $application, $new, $request->reason)) {
            return $bridged;
        }

        if ($old !== $new) {
            if ($new === 'accomplished' && ($problems = $this->readinessProblems($application))) {
                return response()->json([
                    'success' => false,
                    'message' => 'This estate cannot be finalised yet: ' . implode(' ', $problems),
                ], 422);
            }

            $application->forceFill([
                'status' => $new,
                'reviewed_by' => AccessControl::user()?->id,
                'approved_at' => $new === 'accomplished' ? now() : null,
                'rejected_at' => $new === 'rejected' ? now() : null,
                'rejection_reason' => $new === 'rejected' ? trim((string) $request->reason) : null,
            ])->save();

            SearchIndex::where('module', 'inheritance')->where('reference_id', $application->id)->update(['status' => $new]);

            Helper::auditTrail(
                'inheritance.status_changed',
                'inheritance',
                (int) $application->id,
                'success',
                ['application_id' => $application->application_id, 'status' => $old],
                ['status' => $new],
                $new === 'rejected' ? 'Rejected. Reason: ' . trim((string) $request->reason) : null
            );
        }

        return response()->json(['success' => true, 'status' => $application->status]);
    }

    /**
     * What stands between this record and being finalised. A finalised estate is relied on by banks,
     * land offices and courts, so an incomplete or contested record must not slip through.
     *
     * @return string[]
     */
    public function readinessProblems(InheritanceApplication $a): array
    {
        $p = [];

        if (! filled($a->death_certificate_path) && ! filled($a->death_certificate_number)) {
            $p[] = 'There is no death certificate on file.';
        }
        $heirs = $a->heirs ? $a->heirs->toFaraidInput($a->gender) : [];
        if (FaraidCalculator::calculate($heirs)['status'] === FaraidCalculator::NO_HEIRS) {
            $p[] = 'No heirs are recorded.';
        }
        if ($a->properties->isEmpty()) {
            $p[] = 'No assets are recorded.';
        }
        if ($a->dispute_status === 'yes' && ! filled($a->court_reference)) {
            $p[] = 'The estate is disputed and no court reference is recorded.';
        }
        if ($a->heirs && $a->heirs->minor_heirs === 'yes' && ! $a->members->contains(fn ($m) => filled($m->guardian_name))) {
            $p[] = 'There are minor heirs but no guardian is named.';
        }
        if ($a->nikah_reference) {
            $marriage = NikkahApplication::where('application_id', $a->nikah_reference)->first();
            if (! $marriage || $marriage->status !== 'approved') {
                $p[] = 'The linked Nikah record ' . $a->nikah_reference . ' no longer has an issued certificate.';
            }
        }

        return $p;
    }
}
