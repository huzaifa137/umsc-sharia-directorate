@extends('layouts.app')

{{-- Divorce application, built from the same reusable <x-form.*> components as the Nikah form.
     Components:  resources/views/components/form/*.blade.php
     Behaviour:   public/js/umsc-form-kit.js (wizard) + public/js/umsc-divorce-form.js (marriage lookup, iddah note)
     Styling:     public/css/umsc-form-kit.css
     Validation:  App\Http\Controllers\DivorceController (server side, mirrors the browser rules). --}}

@push('styles')
    <link rel="preload" href="{{ asset('data/uganda-locations.json') }}" as="fetch" crossorigin="anonymous">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link rel="stylesheet" href="{{ asset('css/umsc-form-kit.css') }}?v={{ @filemtime(public_path('css/umsc-form-kit.css')) }}">
@endpush

@section('content')
    @php
        $isEdit = isset($application) && $application;
        $countryOptions = $countries->pluck('name', 'iso_3166_2')->all();
        $tribes = \App\Support\FormOptions::tribes();
        $idTypes = \App\Support\FormOptions::foreignIdTypes();

        $officer = \App\Services\AccessControl::user();
        $isImaam = \App\Services\AccessControl::role()?->slug === 'imaam';
        $imamName = $isEdit ? ($application->imam_name ?? '') : \Helper::fullname();
        $masjidName = $isEdit
            ? ($application->mosque_name ?? '')
            : ($isImaam ? trim((string) ($officer?->mosque_name)) : '');
        $photoUrl = fn ($path) => $path ? asset('storage/' . ltrim($path, '/')) : null;

        $steps = [
            ['title' => 'Marriage', 'icon' => 'bx-link'],
            ['title' => 'Husband', 'icon' => 'bx-male'],
            ['title' => 'Wife', 'icon' => 'bx-female'],
            ['title' => 'Divorce details', 'icon' => 'bx-unlink'],
            ['title' => 'Children & settlement', 'icon' => 'bx-child'],
            ['title' => 'Witnesses & authority', 'icon' => 'bx-id-card'],
            ['title' => 'Photographs', 'icon' => 'bx-camera'],
            ['title' => 'Review & submit', 'icon' => 'bx-check-shield'],
        ];
        $spouses = [
            'groom' => ['label' => 'Husband', 'n' => 2, 'icon' => 'bx-male'],
            'bride' => ['label' => 'Wife', 'n' => 3, 'icon' => 'bx-female'],
        ];
    @endphp

    <div class="container-xxl flex-grow-1 container-p-y">
        @if ($isEdit)
            <x-ui.hero title="Edit divorce application"
                :lede="'Update the record ' . $application->application_id . '. Your changes apply only when you save.'"
                :crumbs="['Dashboard' => route('user.dashboard'), 'Divorce' => route('divorce.dashboard'), 'Applications' => route('divorce.status.applications', 100), 'Edit' => null]" icon="bx-unlink" color="#b45309">
                <a href="{{ route('divorce.status.applications', 100) }}" class="ml-btn"><i class="bx bx-list-ul"></i> All divorce applications</a>
            </x-ui.hero>
        @else
            <x-ui.hero title="Divorce application"
                lede="Register a divorce against an existing marriage: spouses, grounds, iddah, children, witnesses and authority."
                :crumbs="['Dashboard' => route('user.dashboard'), 'Divorce' => route('divorce.dashboard'), 'New application' => null]" icon="bx-unlink" color="#b45309">
                <a href="{{ route('divorce.status.applications', 100) }}" class="ml-btn"><i class="bx bx-list-ul"></i> All divorce applications</a>
            </x-ui.hero>
        @endif

        <x-form.wizard id="divorceForm"
            :action="$isEdit ? route('divorce.update', $application->id) : route('save.divorce.application')"
            :steps="$steps" :draft-key="$isEdit ? 'divorce-edit-' . $application->id : 'divorce'"
            payment-module="divorce"
            :redirect="$isEdit ? route('divorce.status.applications', 100) : route('divorce.dashboard')"
            :submit-label="$isEdit ? 'Save changes' : 'Submit application'"
            :mode="$isEdit ? 'edit' : 'create'"
            :prefill="$isEdit ? $application->toArray() : null"
            :app-id="$isEdit ? $application->application_id : null"
            :summary="[
                'Husband' => ['groom_given_name', 'groom_surname'],
                'Wife' => ['bride_given_name', 'bride_surname'],
                'Type of divorce' => ['divorce_type'],
                'Divorce date' => ['divorce_date'],
            ]">

            {{-- Step 1: the marriage being dissolved --}}
            <x-form.step :n="1" title="Marriage">
                <x-form.section title="The marriage being dissolved"
                    subtitle="Link this divorce to the Nikah record so the spouses' details are filled in for you" icon="bx-link">
                    <div class="col-12 col-md-6 uf-field" data-field data-dv-lookup data-url="{{ route('divorce.lookup-marriage') }}"
                        @if ($isEdit) data-current-id="{{ $application->id }}" @endif>
                        <label class="form-label" for="nikah_reference"><span class="uf-label-text">Nikah reference</span></label>
                        <div class="input-group">
                            <input type="text" id="nikah_reference" name="nikah_reference" class="form-control"
                                placeholder="NK-UMSC..." autocomplete="off" data-transform="upper" maxlength="50">
                            <button type="button" class="btn btn-primary" data-dv-find>
                                <i class="bx bx-search-alt"></i> Find marriage
                            </button>
                        </div>
                        <div class="uf-hint">Optional but recommended. Printed on the Nikah certificate, for example NK-UMSC28112637280510.</div>
                        <div class="uf-error" role="alert" aria-live="polite"></div>
                    </div>
                    <div class="col-12" data-dv-result hidden></div>

                    <x-form.day name="marriage_date" label="Date of the marriage (Nikah)" required :col="6"
                        hint="From the Nikah certificate. Checked against the divorce date." />
                </x-form.section>

                <div class="uf-alert" role="note">
                    <i class="bx bx-info-circle"></i>
                    <div><b>Before you start</b>
                        <span>A divorce should only be registered after reconciliation has been attempted and the iddah
                            (waiting period) has been explained to the wife. The next steps capture exactly that.</span></div>
                </div>
            </x-form.step>

            {{-- Steps 2 and 3: husband and wife share one layout --}}
            @foreach ($spouses as $p => $s)
                <x-form.step :n="$s['n']" :title="$s['label']">
                    <x-form.section :title="$s['label'] . '\'s details'" subtitle="As shown on the national ID or passport"
                        :icon="$s['icon']">
                        <x-form.text :name="$p . '_surname'" label="Surname" required rule="name" autocomplete="off" />
                        <x-form.text :name="$p . '_given_name'" label="Given name" required rule="name" autocomplete="off" />
                        <x-form.select :name="$p . '_country'" label="Country of nationality" :options="$countryOptions"
                            value="UG" searchable flags required placeholder="Select country" />
                        <x-form.select :name="$p . '_id_type'" label="ID document type" :options="$idTypes" required
                            placeholder="Select ID document" :show-if="'#' . $p . '_country!=UG'" />
                        <x-form.text :name="$p . '_id_type_other'" label="Specify the ID document" required
                            placeholder="e.g. Driving permit" autocomplete="off"
                            :show-if="'#' . $p . '_id_type=other'" />
                        <x-form.text :name="$p . '_nin'" :id="$p . '_nin'" label="National ID number (NIN)"
                            rule="id" transform="upper" :country="'#' . $p . '_country'"
                            :id-type="'#' . $p . '_id_type'" />
                        <x-form.phone :name="$p . '_phone'" label="Telephone number" :countries="$countries" required />
                        <x-form.text :name="$p . '_email'" label="Email address" type="email" rule="email" icon="bx-envelope" />
                        <x-form.select :name="$p . '_tribe'" label="Tribe" :options="$tribes" searchable addable required
                            placeholder="Select tribe" />
                    </x-form.section>

                    <x-form.section title="Residential address"
                        :subtitle="'Where the ' . strtolower($s['label']) . ' currently lives'" icon="bx-map">
                        <x-form.location :prefix="$p" :fields="[
                            'district' => $p . '_district',
                            'county' => $p . '_municipality',
                            'sub_county' => $p . '_sub_county',
                            'parish' => $p . '_parish',
                            'village' => $p . '_village',
                        ]" />
                        <x-form.text :name="$p . '_plot_number'" label="Plot number" :col="4" />
                    </x-form.section>
                </x-form.step>
            @endforeach

            {{-- Step 4: the divorce itself --}}
            <x-form.step :n="4" title="Divorce details">
                <x-form.section title="Type and grounds" subtitle="How and why the marriage is being dissolved" icon="bx-unlink">
                    <x-form.select name="divorce_type" id="divorce_type" label="Type of divorce"
                        :options="\App\Support\FormOptions::divorceTypes()" required placeholder="Select type" />
                    <x-form.select name="talaq_count" label="Which talaq is this?"
                        :options="\App\Support\FormOptions::talaqCounts()" required placeholder="Select"
                        show-if="#divorce_type=talaq" />
                    <x-form.text name="khul_compensation" label="Khul' compensation paid by the wife (UGX)" required
                        rule="amount" inputmode="numeric" placeholder="e.g. 500000" autocomplete="off"
                        show-if="#divorce_type=khul" hint="Numbers only. Enter 0 if the husband accepted the return of nothing." />
                    <x-form.select name="faskh_ground" label="Ground for judicial dissolution"
                        :options="\App\Support\FormOptions::faskhGrounds()" required placeholder="Select ground"
                        show-if="#divorce_type=faskh" />
                    <x-form.select name="divorce_initiated_by" id="divorce_initiated_by" label="Initiated by"
                        :options="\App\Support\FormOptions::divorceInitiators()" required placeholder="Select initiator" />
                    <x-form.day name="divorce_date" label="Date of the divorce" required :col="6"
                        after="#marriage_date" after-label="marriage date"
                        hint="The day the talaq was pronounced or the ruling was made." />
                    <x-form.text name="divorce_place" label="Place where it was pronounced / decided" required
                        placeholder="Masjid, Qadhi's court or home village" autocomplete="off" />
                    <x-form.textarea name="divorce_reason" label="Reason for the divorce" required :min-length="10"
                        :max-length="1000" placeholder="State the circumstances briefly and factually." />
                </x-form.section>

                <x-form.section title="Reconciliation and iddah" subtitle="Required steps before a divorce is finalised"
                    icon="bx-heart">
                    <x-form.select name="reconciliation_attempted" id="reconciliation_attempted"
                        label="Was reconciliation attempted?" :options="\App\Support\FormOptions::yesNo()" required
                        placeholder="Select" />
                    <x-form.select name="wife_pregnant" id="wife_pregnant" label="Is the wife pregnant?"
                        :options="\App\Support\FormOptions::pregnancyStatus()" required placeholder="Select" />
                    <x-form.textarea name="reconciliation_details" label="Who tried, and what was the outcome?"
                        required :min-length="10" :rows="2" show-if="#reconciliation_attempted=Yes"
                        placeholder="e.g. Family elders and the Imam met both spouses twice." />
                    <div class="col-12">
                        <div class="uf-alert" data-iddah-note role="status">
                            <i class="bx bx-calendar-check"></i>
                            <div><b>Iddah (waiting period)</b>
                                <span data-iddah-text>Enter the divorce date to see when the wife's iddah ends.</span></div>
                        </div>
                    </div>
                </x-form.section>
            </x-form.step>

            {{-- Step 5: children, maintenance and mahr --}}
            <x-form.step :n="5" title="Children & settlement">
                <x-form.section title="Children" subtitle="Custody and maintenance (nafaqa)" icon="bx-child">
                    <x-form.select name="children_involved" id="children_involved" label="Are children involved?"
                        :options="\App\Support\FormOptions::yesNo()" required placeholder="Select" />
                    <x-form.text name="num_children" label="Number of children" type="number" required
                        min="1" max="30" inputmode="numeric" show-if="#children_involved=Yes" />
                    <x-form.select name="custody_arrangement" label="Custody arrangement"
                        :options="\App\Support\FormOptions::custodyOptions()" addable add-label="Other arrangement"
                        required placeholder="Select arrangement" show-if="#children_involved=Yes" />
                    <x-form.textarea name="child_maintenance" label="Maintenance for the children" :rows="2"
                        :max-length="500" show-if="#children_involved=Yes"
                        hint="Who pays, how much and how often. Optional." />
                </x-form.section>

                <x-form.section title="Mahr (dowry) settlement" subtitle="Whether the mahr has been settled" icon="bx-wallet">
                    <x-form.select name="mahr_status" id="mahr_status" label="Mahr status"
                        :options="\App\Support\FormOptions::mahrStatus()" required placeholder="Select status" />
                    <x-form.text name="mahr_notes" label="Notes on the balance" maxlength="500"
                        show-if="#mahr_status=partly_paid|unpaid" hint="Amount outstanding and agreed date, if any. Optional." />
                </x-form.section>
            </x-form.step>

            {{-- Step 6: witnesses and authority --}}
            <x-form.step :n="6" title="Witnesses & authority">
                @foreach ([1, 2] as $i)
                    <x-form.section :title="'Witness ' . $i" icon="bx-id-card">
                        <x-form.text :name="'w' . $i . '_surname'" label="Surname" required rule="name" />
                        <x-form.text :name="'w' . $i . '_given_name'" label="Given name" required rule="name" />
                        <x-form.text :name="'w' . $i . '_nin'" label="National ID number (NIN)" rule="id"
                            transform="upper" hint="Optional." />
                        <x-form.phone :name="'w' . $i . '_phone'" label="Telephone number" :countries="$countries" required />
                        <x-form.text :name="'w' . $i . '_address'" label="Address" required />
                    </x-form.section>
                @endforeach

                <x-form.section title="Imam and masjid" subtitle="The officiating authority" icon="bx-building-house">
                    <x-form.text name="imam_name" label="Imam / Qadhi in charge" :value="$imamName" :readonly="$isImaam" />
                    <x-form.text name="imam_reg" label="Registration number" hint="Optional." />
                    <x-form.text name="mosque_name" label="Masjid name" :value="$masjidName"
                        :readonly="$isImaam && $masjidName !== ''" />
                    <x-form.text name="qadhi_area" label="Qadhi area / jurisdiction" hint="Optional." />
                </x-form.section>
            </x-form.step>

            {{-- Step 7: photographs (optional) --}}
            <x-form.step :n="7" title="Photographs">
                <x-form.section title="Passport photographs" subtitle="Optional. Photos on the linked Nikah record are reused automatically"
                    icon="bx-camera">
                    @php
                        $groomExisting = $isEdit ? $photoUrl($application->groom_photo_path) : null;
                        $brideExisting = $isEdit ? $photoUrl($application->bride_photo_path) : null;
                    @endphp
                    <x-form.photo name="groomPhoto" label="Husband's photograph" :existing="$groomExisting" />
                    <x-form.photo name="bridePhoto" label="Wife's photograph" :existing="$brideExisting" />
                </x-form.section>
            </x-form.step>
        </x-form.wizard>
    </div>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script src="{{ asset('js/umsc-form-kit.js') }}?v={{ @filemtime(public_path('js/umsc-form-kit.js')) }}"></script>
    <script src="{{ asset('js/umsc-divorce-form.js') }}?v={{ @filemtime(public_path('js/umsc-divorce-form.js')) }}"></script>
@endpush
