@extends('layouts.app')

{{-- Inheritance (estate) application, built from the same reusable <x-form.*> components as Nikah and Divorce.
     Components:  resources/views/components/form/*.blade.php  (plus the new <x-form.document>)
     Behaviour:   public/js/umsc-form-kit.js (wizard) + public/js/umsc-inheritance-form.js
                  (marriage lookup, repeating asset and heir rows, live estate and Fara'id panels, duplicate check)
     Styling:     public/css/umsc-form-kit.css + public/css/umsc-inheritance-form.css
     Validation:  App\Http\Controllers\InheritanceController (server side, mirrors the browser rules). --}}

@push('styles')
    <link rel="preload" href="{{ asset('data/uganda-locations.json') }}" as="fetch" crossorigin="anonymous">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link rel="stylesheet" href="{{ asset('css/umsc-form-kit.css') }}?v={{ @filemtime(public_path('css/umsc-form-kit.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/umsc-inheritance-form.css') }}?v={{ @filemtime(public_path('css/umsc-inheritance-form.css')) }}">
@endpush

@section('content')
    @php
        $isEdit = isset($application) && $application;
        $countryOptions = $countries->pluck('name', 'iso_3166_2')->all();
        $tribes = \App\Support\FormOptions::tribes();
        $idTypes = \App\Support\FormOptions::foreignIdTypes();
        $yn = \App\Support\FormOptions::yesNoLower();
        $money = ['rule' => 'money', 'inputmode' => 'decimal', 'autocomplete' => 'off', 'data-money' => '1'];

        $officer = \App\Services\AccessControl::user();
        $isImaam = \App\Services\AccessControl::role()?->slug === 'imaam';
        $verification = $isEdit ? $application->verification : null;
        $imamName = $isEdit ? ($verification?->imam_name ?? '') : \Helper::fullname();
        $masjidName = $isEdit
            ? ($verification?->mosque_name ?? '')
            : ($isImaam ? trim((string) ($officer?->mosque_name)) : '');
        $docUrl = fn ($path) => $path ? asset('storage/' . ltrim($path, '/')) : null;

        $steps = [
            ['title' => 'Deceased', 'icon' => 'bx-user-x'],
            ['title' => 'Death & burial', 'icon' => 'bx-calendar-x'],
            ['title' => 'Estate', 'icon' => 'bx-building-house'],
            ['title' => 'Heirs', 'icon' => 'bx-group'],
            ['title' => 'Named heirs', 'icon' => 'bx-list-ul'],
            ['title' => 'Will & disputes', 'icon' => 'bx-file'],
            ['title' => 'Applicant', 'icon' => 'bx-user-voice'],
            ['title' => 'Documents & authority', 'icon' => 'bx-id-card'],
            ['title' => 'Review & submit', 'icon' => 'bx-check-shield'],
        ];

        $counts = [
            ['sons_count', 'Sons'], ['daughters_count', 'Daughters'],
            ['grandsons_count', 'Grandsons (through a son)'], ['granddaughters_count', 'Granddaughters (through a son)'],
            ['full_brothers', 'Full brothers'], ['full_sisters', 'Full sisters'],
            ['paternal_brothers', 'Paternal brothers (same father)'], ['paternal_sisters', 'Paternal sisters (same father)'],
            ['uterine_brothers', 'Maternal brothers (same mother)'], ['uterine_sisters', 'Maternal sisters (same mother)'],
        ];
    @endphp

    <div class="container-xxl flex-grow-1 container-p-y">
        @if ($isEdit)
            <x-ui.hero title="Edit estate application"
                :lede="'Update the record ' . $application->application_id . '. Your changes apply only when you save.'"
                :crumbs="['Dashboard' => route('user.dashboard'), 'Inheritance' => route('inheritance.dashboard'), 'Applications' => route('inheritance.status.applications', 100), 'Edit' => null]" icon="bx-balance" color="#0e7490">
                <a href="{{ route('inheritance.status.applications', 100) }}" class="ml-btn"><i class="bx bx-list-ul"></i> All inheritance applications</a>
            </x-ui.hero>
        @else
            <x-ui.hero title="Inheritance application"
                lede="Register a deceased person's estate: assets, debts, heirs, will and the Fara'id shares worked out for the Qadhi."
                :crumbs="['Dashboard' => route('user.dashboard'), 'Inheritance' => route('inheritance.dashboard'), 'New application' => null]" icon="bx-balance" color="#0e7490">
                <a href="{{ route('inheritance.status.applications', 100) }}" class="ml-btn"><i class="bx bx-list-ul"></i> All inheritance applications</a>
            </x-ui.hero>
        @endif

        <x-form.wizard id="inheritanceForm"
            :action="$isEdit ? route('inheritance.update', $application->id) : route('save.inheritance.application')"
            :steps="$steps" :draft-key="$isEdit ? 'inheritance-edit-' . $application->id : 'inheritance'"
            payment-module="inheritance"
            :redirect="$isEdit ? route('inheritance.status.applications', 100) : route('inheritance.dashboard')"
            :submit-label="$isEdit ? 'Save changes' : 'Submit application'"
            :mode="$isEdit ? 'edit' : 'create'"
            :prefill="$isEdit ? ($prefill ?? $application->toArray()) : null"
            :app-id="$isEdit ? $application->application_id : null"
            :summary="[
                'Deceased' => ['deceased_name'],
                'Date of death' => ['date_of_death'],
                'Estate (gross)' => ['summary_estate'],
                'Applicant' => ['applicant_name'],
            ]"
            data-calc-url="{{ route('inheritance.calculate') }}"
            data-dup-url="{{ route('inheritance.check-duplicate') }}"
            :data-current-id="$isEdit ? $application->id : null">

            <input type="hidden" name="summary_estate" id="summary_estate" disabled data-derived>

            {{-- Step 1: the deceased --}}
            <x-form.step :n="1" title="Deceased">
                <x-form.section title="The marriage (optional)"
                    subtitle="If the deceased was married under a UMSC Nikah, link it to fill in the deceased and the surviving spouse"
                    icon="bx-link">
                    <div class="col-12 col-md-6 uf-field" data-field data-ih-lookup data-url="{{ route('inheritance.lookup-marriage') }}">
                        <label class="form-label" for="nikah_reference"><span class="uf-label-text">Nikah reference</span></label>
                        <div class="input-group">
                            <input type="text" id="nikah_reference" name="nikah_reference" class="form-control"
                                placeholder="NK-UMSC..." autocomplete="off" data-transform="upper" maxlength="50">
                            <button type="button" class="btn btn-primary" data-ih-find>
                                <i class="bx bx-search-alt"></i> Find marriage
                            </button>
                        </div>
                        <div class="uf-hint">Printed on the Nikah certificate, for example NK-UMSC28112637280510.</div>
                        <div class="uf-error" role="alert" aria-live="polite"></div>
                    </div>
                    <div class="col-12" data-ih-result hidden></div>
                </x-form.section>

                <x-form.section title="The deceased" subtitle="As shown on the national ID, passport or death certificate"
                    icon="bx-user-x">
                    <x-form.text name="deceased_name" label="Full name" required rule="name" autocomplete="off" />
                    <x-form.select name="gender" id="gender" label="Gender" :options="\App\Support\FormOptions::genders()"
                        required placeholder="Select gender" hint="Decides the surviving spouse's share (a wife and a husband inherit differently)." />
                    <x-form.day name="date_of_birth" label="Date of birth" :col="4" :min-year="1850"
                        hint="Optional. Leave empty if unknown." />
                    <x-form.select name="marital_status" id="marital_status" label="Marital status at death" :col="4"
                        :options="\App\Support\FormOptions::maritalStatuses()" required placeholder="Select status" />
                    <x-form.text name="occupation" label="Occupation" :col="4" autocomplete="off" hint="Optional." />
                    <x-form.select name="deceased_country" id="deceased_country" label="Country of nationality"
                        :options="$countryOptions" value="UG" searchable flags required placeholder="Select country" />
                    <x-form.select name="deceased_id_type" label="ID document type" :options="$idTypes" required
                        placeholder="Select ID document" show-if="#deceased_country!=UG" />
                    <x-form.text name="deceased_id_type_other" label="Specify the ID document" required
                        placeholder="e.g. Driving permit" autocomplete="off" show-if="#deceased_id_type=other" />
                    <x-form.text name="deceased_nin" id="deceased_nin" label="National ID number (NIN)" rule="id"
                        transform="upper" country="#deceased_country" id-type="#deceased_id_type"
                        hint="If the deceased never had a NIN, enter the death certificate number on the next step instead." />
                    <x-form.select name="tribe" label="Tribe" :options="$tribes" searchable addable placeholder="Select tribe"
                        hint="Optional." />
                    <div class="col-12" data-dup-result hidden></div>
                </x-form.section>

                <x-form.section title="Last residence" subtitle="Where the deceased lived at the time of death" icon="bx-map">
                    <x-form.location prefix="residence" :fields="[
                        'district' => 'residence_district',
                        'county' => 'residence_municipality',
                        'sub_county' => 'residence_sub_county',
                        'parish' => 'residence_parish',
                        'village' => 'residence_village',
                    ]" />
                </x-form.section>
            </x-form.step>

            {{-- Step 2: death and burial --}}
            <x-form.step :n="2" title="Death & burial">
                <x-form.section title="Death" subtitle="From the death certificate or the burial permit" icon="bx-calendar-x">
                    <x-form.day name="date_of_death" id="date_of_death" label="Date of death" required :col="4"
                        :min-year="1950" after="#date_of_birth" after-label="date of birth" />
                    <x-form.text name="place_of_death" label="Place of death" required :col="8" autocomplete="off"
                        placeholder="Hospital, home or village" />
                    <x-form.text name="cause_of_death" label="Cause of death" autocomplete="off" hint="Optional." />
                    <x-form.text name="death_certificate_number" label="Death certificate number" transform="upper"
                        autocomplete="off" hint="Identifies the deceased when there is no NIN. Optional otherwise." />
                </x-form.section>
                <x-form.section title="Burial" subtitle="Optional" icon="bx-landscape">
                    <x-form.day name="burial_date" label="Date of burial" :col="4" :min-year="1950"
                        after="#date_of_death" after-label="date of death" />
                    <x-form.text name="burial_place" label="Place of burial" :col="8" autocomplete="off" />
                </x-form.section>
            </x-form.step>

            {{-- Step 3: the estate --}}
            <x-form.step :n="3" title="Estate">
                <x-form.section title="Assets of the estate" subtitle="Everything the deceased owned. At least one asset is required"
                    icon="bx-building-house">
                    <div class="col-12" data-repeater="properties" data-review-skip>
                        <div class="uf-rows" data-rows></div>
                        <div class="uf-error" role="alert" data-repeater-error="properties" hidden></div>
                        <div class="uf-repeater-foot">
                            <button type="button" class="btn btn-outline-primary" data-add-row="properties">
                                <i class="bx bx-plus"></i> Add another asset
                            </button>
                            <span class="uf-repeater-total" data-repeater-total="properties"></span>
                        </div>
                    </div>
                </x-form.section>

                <x-form.section title="Liabilities and receivables"
                    subtitle="Paid before anything reaches the heirs: funeral costs first, then debts. All optional, in UGX"
                    icon="bx-receipt">
                    <x-form.text name="funeral_expenses" label="Funeral and burial expenses (UGX)" :col="4"
                        rule="money" inputmode="decimal" autocomplete="off" data-money="1" />
                    <x-form.text name="outstanding_debts" label="Outstanding debts (UGX)" :col="4"
                        rule="money" inputmode="decimal" autocomplete="off" data-money="1" />
                    <x-form.text name="unpaid_zakat" label="Unpaid zakat (UGX)" :col="4"
                        rule="money" inputmode="decimal" autocomplete="off" data-money="1" />
                    <x-form.text name="other_liabilities" label="Other liabilities (UGX)" :col="4"
                        rule="money" inputmode="decimal" autocomplete="off" data-money="1" />
                    <x-form.text name="debts_owed_to_estate" label="Debts owed to the estate (UGX)" :col="8"
                        rule="money" inputmode="decimal" autocomplete="off" data-money="1"
                        hint="Money other people owe the deceased. It is added to the estate." />
                </x-form.section>

                <x-form.section title="How the estate settles" subtitle="Worked out live from what you entered. Nothing here is typed"
                    icon="bx-calculator">
                    <div class="col-12" data-calc="estate"></div>
                </x-form.section>
            </x-form.step>

            {{-- Step 4: the heirs --}}
            <x-form.step :n="4" title="Heirs">
                <x-form.section title="Surviving spouse" subtitle="Wives share one eighth (or a quarter); a husband takes a half or a quarter"
                    icon="bx-heart">
                    <x-form.text name="spouse_count" id="spouse_count" label="Surviving wives" type="number" required
                        rule="count" value="0" min="0" max="4" inputmode="numeric" data-max="4" />
                    <x-form.text name="spouse_name" label="Name of the surviving spouse" autocomplete="off"
                        show-if="#spouse_count=1|2|3|4" hint="Optional. For several wives, name them in the next step." />
                    <x-form.text name="spouse_nin" label="Spouse's NIN" transform="upper" autocomplete="off"
                        show-if="#spouse_count=1|2|3|4" hint="Optional." />
                </x-form.section>

                <x-form.section title="Parents and grandparents" subtitle="Whether each is alive at the time of death"
                    icon="bx-home-heart">
                    <x-form.select name="father_alive" id="father_alive" label="Is the father alive?" :options="$yn"
                        required placeholder="Select" />
                    <x-form.text name="father_name" label="Father's name" autocomplete="off" show-if="#father_alive=yes"
                        hint="Optional." />
                    <x-form.select name="mother_alive" id="mother_alive" label="Is the mother alive?" :options="$yn"
                        required placeholder="Select" />
                    <x-form.text name="mother_name" label="Mother's name" autocomplete="off" show-if="#mother_alive=yes"
                        hint="Optional." />
                    <x-form.select name="paternal_grandfather_alive" label="Is the paternal grandfather alive?" :options="$yn"
                        placeholder="Select" show-if="#father_alive=no" hint="Matters only when the father has died." />
                    <x-form.select name="paternal_grandmother_alive" label="Is the paternal grandmother alive?" :options="$yn"
                        placeholder="Select" show-if="#father_alive=no" />
                    <x-form.select name="maternal_grandmother_alive" label="Is the maternal grandmother alive?" :options="$yn"
                        placeholder="Select" show-if="#mother_alive=no" />
                </x-form.section>

                <x-form.section title="Children and siblings" subtitle="How many are alive. Enter 0 where there are none"
                    icon="bx-child">
                    @foreach ($counts as [$field, $label])
                        <x-form.text :name="$field" :id="$field" :label="$label" type="number" required rule="count" value="0"
                            min="0" max="60" inputmode="numeric" :col="4" data-max="60" />
                    @endforeach
                </x-form.section>

                <x-form.section title="Special circumstances" icon="bx-info-circle">
                    <x-form.select name="pregnant_heir" id="pregnant_heir" label="Is a wife or a mother carrying a child of the deceased?"
                        :options="$yn" required placeholder="Select"
                        hint="An unborn child inherits if born alive, so the final share waits for the delivery." />
                    <x-form.select name="minor_heirs" id="minor_heirs" label="Are any of the heirs under 18?"
                        :options="$yn" required placeholder="Select" hint="Their shares must be held by a named guardian." />
                    <x-form.textarea name="heirs_notes" label="Notes on the family" :rows="2" :max-length="1000"
                        hint="Optional. Anything the Qadhi should know about the heirs." />
                </x-form.section>

                <x-form.section title="Fara'id shares" subtitle="Indicative shares for the heirs entered above" icon="bx-pie-chart-alt-2">
                    <div class="col-12" data-calc="shares"></div>
                </x-form.section>
            </x-form.step>

            {{-- Step 5: named heirs --}}
            <x-form.step :n="5" title="Named heirs">
                <x-form.section title="Heirs register"
                    subtitle="Name each heir so the shares can be paid out. Optional, but the Qadhi will ask for it" icon="bx-list-ul">
                    <div class="col-12" data-reconcile></div>
                    <div class="col-12" data-repeater="members" data-review-skip>
                        <div class="uf-rows" data-rows></div>
                        <div class="uf-repeater-foot">
                            <button type="button" class="btn btn-outline-primary" data-add-row="members">
                                <i class="bx bx-user-plus"></i> Add an heir
                            </button>
                            <span class="uf-repeater-total" data-repeater-total="members"></span>
                        </div>
                    </div>
                </x-form.section>
            </x-form.step>

            {{-- Step 6: will, court and disputes --}}
            <x-form.step :n="6" title="Will & disputes">
                <x-form.section title="Will (wasiyyah)" subtitle="A will can dispose of at most one third, and not in favour of an heir"
                    icon="bx-file">
                    <x-form.select name="has_will" id="has_will" label="Did the deceased leave a will?" :options="$yn"
                        required placeholder="Select" />
                    <x-form.text name="will_value" label="What the will leaves to others (UGX)" required rule="money"
                        inputmode="decimal" autocomplete="off" data-money="1" show-if="#has_will=yes" />
                    <x-form.text name="will_beneficiary" label="Beneficiary of the will" autocomplete="off"
                        show-if="#has_will=yes" hint="Optional." />
                    <x-form.textarea name="will_notes" label="Notes on the will" :rows="2" :max-length="1000"
                        show-if="#has_will=yes" hint="Optional." />
                </x-form.section>

                <x-form.section title="Court" subtitle="What the Qadhi or the court has already said" icon="bx-building">
                    <x-form.select name="court_order" id="court_order" label="Court involvement"
                        :options="\App\Support\FormOptions::courtOrders()" required placeholder="Select" />
                    <x-form.text name="court_reference" label="Court or letters-of-administration reference" required
                        autocomplete="off" show-if="#court_order=letters|probate|pending" />
                </x-form.section>

                <x-form.section title="Disputes" subtitle="An estate in dispute cannot be finalised" icon="bx-error">
                    <x-form.select name="dispute_status" id="dispute_status" label="Is the estate disputed?" :options="$yn"
                        required placeholder="Select" />
                    <x-form.textarea name="dispute_notes" label="Describe the dispute and who is involved" required
                        :min-length="10" :max-length="1000" show-if="#dispute_status=yes" />
                </x-form.section>
            </x-form.step>

            {{-- Step 7: the applicant --}}
            <x-form.step :n="7" title="Applicant">
                <x-form.section title="Who is applying" subtitle="The person registering the estate" icon="bx-user-voice">
                    <x-form.text name="applicant_name" label="Full name" required rule="name" autocomplete="off" />
                    <x-form.select name="relationship" label="Relationship to the deceased"
                        :options="\App\Support\FormOptions::applicantRelationships()" required placeholder="Select relationship" />
                    <x-form.text name="applicant_nin" label="National ID or passport number" rule="anyid"
                        transform="upper" autocomplete="off" hint="Optional. Leave blank if the applicant has none. It cannot be the deceased's number." />
                    <x-form.phone name="applicant_phone" label="Telephone number" :countries="$countries" required />
                    <x-form.text name="applicant_email" label="Email address" type="email" rule="email" icon="bx-envelope" />
                    <x-form.text name="applicant_address" label="Address" autocomplete="off" hint="Optional." />
                </x-form.section>
            </x-form.step>

            {{-- Step 8: documents and the verifying authority --}}
            <x-form.step :n="8" title="Documents & authority">
                <x-form.section title="Supporting documents" subtitle="PDF, JPG or PNG, up to 5 MB each" icon="bx-folder-open">
                    <x-form.document name="death_certificate" label="Death certificate"
                        :required="! ($isEdit && $application->death_certificate_path)"
                        :existing="$isEdit ? $docUrl($application->death_certificate_path) : null" />
                    <x-form.document name="will_document" label="Will" show-if="#has_will=yes" hint="Optional. PDF, JPG or PNG, up to 5 MB"
                        :existing="$isEdit ? $docUrl($application->will_document_path) : null" />
                    <x-form.document name="family_tree" label="Family tree" hint="Optional. PDF, JPG or PNG, up to 5 MB"
                        :existing="$isEdit ? $docUrl($application->family_tree_path) : null" />
                    <x-form.document name="lc1_letter" label="LC1 letter" hint="Optional. PDF, JPG or PNG, up to 5 MB"
                        :existing="$isEdit ? $docUrl($application->lc1_letter_path) : null" />
                </x-form.section>

                <x-form.section title="Imam and masjid" subtitle="The officiating authority verifying this application"
                    icon="bx-building-house">
                    <x-form.text name="imam_name" label="Imam / Qadhi in charge" required :value="$imamName" :readonly="$isImaam" />
                    <x-form.text name="imam_reg_number" label="Registration number" hint="Optional." />
                    <x-form.text name="mosque_name" label="Masjid name" required :value="$masjidName"
                        :readonly="$isImaam && $masjidName !== ''" />
                </x-form.section>
            </x-form.step>

            {{-- Row templates for the repeating lists. __i__ is replaced by the row's index. --}}
            <template data-row-template="properties">
                <article class="uf-row" data-row>
                    <header class="uf-row-head">
                        <span class="uf-row-badge" data-row-num></span><b>Asset</b>
                        <div class="uf-row-actions">
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-row-dup title="Duplicate this asset"><i class="bx bx-copy"></i></button>
                            <button type="button" class="btn btn-sm btn-outline-danger" data-row-remove title="Remove this asset"><i class="bx bx-trash"></i></button>
                        </div>
                    </header>
                    <div class="row g-3">
                        <x-form.select name="properties[__i__][type]" id="prop___i___type" label="Type" :col="4" required
                            :options="\App\Support\FormOptions::propertyTypes()" placeholder="Select type" />
                        <x-form.text name="properties[__i__][description]" id="prop___i___description" label="Description" :col="8" required
                            autocomplete="off" placeholder="e.g. Plot 14 Block 92, 2 acres at Kireka" />
                        <x-form.text name="properties[__i__][value]" id="prop___i___value" label="Value (UGX)" :col="4" required rule="money"
                            inputmode="decimal" autocomplete="off" data-money="1" />
                        <x-form.text name="properties[__i__][ownership_percent]" id="prop___i___pct" label="Deceased's share (%)" :col="4"
                            type="number" min="1" max="100" value="100" rule="percent" inputmode="numeric"
                            hint="100 unless the asset is co-owned." />
                        <div class="col-12 col-md-4 uf-field" data-field>
                            <label class="form-label" for="prop___i___disputed"><span class="uf-label-text">Disputed?</span></label>
                            <select id="prop___i___disputed" name="properties[__i__][is_disputed]" class="form-select">
                                <option value="0" selected>No</option>
                                <option value="1">Yes</option>
                            </select>
                            <div class="uf-error" role="alert" aria-live="polite"></div>
                        </div>
                        <x-form.text name="properties[__i__][location]" id="prop___i___location" label="Location" :col="6" autocomplete="off"
                            hint="Optional." />
                        <x-form.text name="properties[__i__][reference]" id="prop___i___reference" label="Title, plate or account reference" :col="6"
                            autocomplete="off" transform="upper" hint="Optional." />
                    </div>
                </article>
            </template>

            <template data-row-template="members">
                <article class="uf-row" data-row>
                    <header class="uf-row-head">
                        <span class="uf-row-badge" data-row-num></span><b data-row-title>Heir</b>
                        <span class="uf-row-flag" data-row-minor hidden><i class="bx bx-child"></i> Under 18</span>
                        <div class="uf-row-actions">
                            <button type="button" class="btn btn-sm btn-outline-danger" data-row-remove title="Remove this heir"><i class="bx bx-trash"></i></button>
                        </div>
                    </header>
                    <div class="row g-3">
                        <x-form.text name="members[__i__][full_name]" id="mem___i___name" label="Full name" :col="6" required rule="name"
                            autocomplete="off" />
                        <x-form.select name="members[__i__][relationship]" id="mem___i___rel" label="Relationship to the deceased" :col="6"
                            required data-rule="memberrel" :options="\App\Support\FormOptions::heirRelationships()" placeholder="Select relationship" />
                        <x-form.select name="members[__i__][gender]" id="mem___i___gender" label="Gender" :col="3"
                            :options="\App\Support\FormOptions::genders()" placeholder="Select" />
                        <x-form.day name="members[__i__][date_of_birth]" id="mem___i___dob" label="Date of birth" :col="3" :min-year="1850" />
                        <x-form.text name="members[__i__][nin]" id="mem___i___nin" label="NIN" :col="3" transform="upper" rule="anyid"
                            autocomplete="off" />
                        <x-form.text name="members[__i__][phone]" id="mem___i___phone" label="Telephone" :col="3" rule="intphone"
                            inputmode="tel" autocomplete="off" placeholder="0772 123456" />
                        <x-form.text name="members[__i__][guardian_name]" id="mem___i___guardian" label="Guardian (for an heir under 18)" :col="6"
                            autocomplete="off" />
                        <x-form.text name="members[__i__][notes]" id="mem___i___notes" label="Notes" :col="6" maxlength="300" autocomplete="off" />
                    </div>
                </article>
            </template>
        </x-form.wizard>
    </div>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script src="{{ asset('js/umsc-form-kit.js') }}?v={{ @filemtime(public_path('js/umsc-form-kit.js')) }}"></script>
    <script src="{{ asset('js/umsc-inheritance-form.js') }}?v={{ @filemtime(public_path('js/umsc-inheritance-form.js')) }}"></script>
@endpush
