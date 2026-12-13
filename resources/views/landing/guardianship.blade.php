@extends('layouts.app')

{{-- Guardianship application, built from the same reusable <x-form.*> components as the Nikah, Divorce and Inheritance forms.
     Components:  resources/views/components/form/*.blade.php
     Behaviour:   public/js/umsc-form-kit.js (wizard) + public/js/umsc-guardianship-form.js (duplicate check, ages, powers checklist)
     Styling:     public/css/umsc-form-kit.css + public/css/umsc-guardianship-form.css
     Validation:  App\Http\Controllers\GuardianshipController (server side, mirrors the browser rules). --}}

@push('styles')
    <link rel="preload" href="{{ asset('data/uganda-locations.json') }}" as="fetch" crossorigin="anonymous">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link rel="stylesheet" href="{{ asset('css/umsc-form-kit.css') }}?v={{ @filemtime(public_path('css/umsc-form-kit.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/umsc-guardianship-form.css') }}?v={{ @filemtime(public_path('css/umsc-guardianship-form.css')) }}">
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
        $fileUrl = fn ($column) => ($isEdit && $application->{$column}) ? asset('storage/' . ltrim($application->{$column}, '/')) : null;
        $hasFile = fn ($column) => $isEdit && filled($application->{$column});

        $prefill = $isEdit
            ? $application->toArray() + ['powers_csv' => implode(',', (array) $application->powers_granted)]
            : null;

        $steps = [
            ['title' => 'The ward', 'icon' => 'bx-child'],
            ['title' => 'Parents', 'icon' => 'bx-group'],
            ['title' => 'The guardian', 'icon' => 'bx-user-voice'],
            ['title' => 'Suitability', 'icon' => 'bx-check-shield'],
            ['title' => 'Basis & terms', 'icon' => 'bx-shield-quarter'],
            ['title' => 'Witnesses & authority', 'icon' => 'bx-id-card'],
            ['title' => 'Documents & photos', 'icon' => 'bx-camera'],
            ['title' => 'Review & submit', 'icon' => 'bx-check-circle'],
        ];
        $powers = \App\Support\FormOptions::guardianshipPowers();
    @endphp

    <div class="container-xxl flex-grow-1 container-p-y">
        @if ($isEdit)
            <x-ui.hero title="Edit guardianship application"
                :lede="'Update the record ' . $application->application_id . '. Your changes apply only when you save.'"
                :crumbs="['Dashboard' => route('user.dashboard'), 'Guardianship' => route('guardianship.dashboard'), 'Applications' => route('guardianship.status.applications', 100), 'Edit' => null]" icon="bx-shield-alt-2" color="#6d28d9">
                <a href="{{ route('guardianship.status.applications', 100) }}" class="ml-btn"><i class="bx bx-list-ul"></i> All guardianship applications</a>
            </x-ui.hero>
        @else
            <x-ui.hero title="Guardianship application"
                lede="Register a guardian for a child or an incapacitated person: the ward, parents, guardian, terms, witnesses and documents."
                :crumbs="['Dashboard' => route('user.dashboard'), 'Guardianship' => route('guardianship.dashboard'), 'New application' => null]" icon="bx-shield-alt-2" color="#6d28d9">
                <a href="{{ route('guardianship.status.applications', 100) }}" class="ml-btn"><i class="bx bx-list-ul"></i> All guardianship applications</a>
            </x-ui.hero>
        @endif

        <x-form.wizard id="guardianshipForm"
            :action="$isEdit ? route('guardianship.update', $application->id) : route('save.guardianship.application')"
            :steps="$steps" :draft-key="$isEdit ? 'guardianship-edit-' . $application->id : 'guardianship'"
            payment-module="guardianship"
            :redirect="$isEdit ? route('guardianship.status.applications', 100) : route('guardianship.dashboard')"
            :submit-label="$isEdit ? 'Save changes' : 'Submit application'"
            :mode="$isEdit ? 'edit' : 'create'"
            :prefill="$prefill"
            :app-id="$isEdit ? $application->application_id : null"
            :summary="[
                'Ward' => ['ward_name'],
                'Guardian' => ['guardian_name'],
                'Type' => ['guardianship_type'],
                'Duration' => ['guardianship_duration'],
            ]">

            {{-- Step 1: the ward --}}
            <x-form.step :n="1" title="The ward">
                <x-form.section title="Who needs a guardian" subtitle="The child or incapacitated person, as on the birth certificate or ID" icon="bx-child">
                    <x-form.text name="ward_name" label="Full name of the ward" required rule="name" autocomplete="off" :col="12" />
                    <x-form.select name="ward_gender" label="Gender" :options="\App\Support\FormOptions::genders()" required placeholder="Select gender" />
                    <x-form.day name="ward_dob" label="Date of birth" required :col="6" min-year="1900"
                        hint="Checked against the type of guardianship: a ward must be under 18 unless incapacitated." />
                    <div class="col-12" data-gd-age hidden></div>
                    <x-form.select name="ward_country" label="Nationality" :options="$countryOptions" value="UG" searchable flags required placeholder="Select country" />
                    <x-form.text name="birth_certificate_number" label="Birth certificate number" hint="Optional." />
                    <div class="col-12" data-gd-dupe hidden></div>
                </x-form.section>

                <x-form.section title="Case type" subtitle="Why guardianship is being asked for" icon="bx-category">
                    <x-form.select name="guardianship_type" id="guardianship_type" label="Type of guardianship"
                        :options="\App\Support\FormOptions::guardianshipTypes()" required placeholder="Select type" />
                    <x-form.select name="ward_type" id="ward_type" label="Situation of the ward"
                        :options="\App\Support\FormOptions::wardTypes()" required placeholder="Select situation" />
                    <x-form.select name="ward_education_level" label="Education level" :options="\App\Support\FormOptions::educationLevels()" placeholder="Select level" />
                    <x-form.textarea name="health_conditions" id="health_conditions" label="Health and care needs" :rows="2" :min-length="5" :max-length="1000"
                        hint="Required for a child with special needs and for an incapacitated person." placeholder="Condition, treatment and the care the ward needs." />
                </x-form.section>
            </x-form.step>

            {{-- Step 2: parents --}}
            <x-form.step :n="2" title="Parents">
                <x-form.section title="Father" subtitle="Leave the name empty if the father is unknown" icon="bx-male">
                    <x-form.text name="father_name" label="Father's name" rule="name" autocomplete="off" />
                    <x-form.select name="father_status" id="father_status" label="Father's status" :options="\App\Support\FormOptions::parentStatuses()" required placeholder="Select status" />
                </x-form.section>
                <x-form.section title="Mother" subtitle="Leave the name empty if the mother is unknown" icon="bx-female">
                    <x-form.text name="mother_name" label="Mother's name" rule="name" autocomplete="off" />
                    <x-form.select name="mother_status" id="mother_status" label="Mother's status" :options="\App\Support\FormOptions::parentStatuses()" required placeholder="Select status" />
                </x-form.section>
                <div class="uf-alert" role="note">
                    <i class="bx bx-info-circle"></i>
                    <div><b>Orphan (yatim)</b>
                        <span>In Sharia an orphan is a child whose father has died. Choosing "Orphan" in step 1 means the father must be recorded as deceased, and his death certificate is asked for.</span></div>
                </div>
            </x-form.step>

            {{-- Step 3: the guardian --}}
            <x-form.step :n="3" title="The guardian">
                <x-form.section title="Guardian's details" subtitle="As shown on the national ID or passport" icon="bx-user-voice">
                    <x-form.text name="guardian_name" label="Full name of the guardian" required rule="name" autocomplete="off" />
                    <x-form.select name="guardian_gender" label="Gender" :options="\App\Support\FormOptions::genders()" required placeholder="Select gender" />
                    <x-form.day name="guardian_dob" label="Date of birth" required :col="6" min-age="18" min-year="1900"
                        hint="A guardian must be at least 18 and older than the ward." />
                    <x-form.select name="guardian_marital_status" label="Marital status" :options="\App\Support\FormOptions::guardianMaritalStatuses()" required placeholder="Select status" />
                    <x-form.select name="guardian_country" id="guardian_country" label="Country of nationality" :options="$countryOptions"
                        value="UG" searchable flags required placeholder="Select country" />
                    <x-form.select name="guardian_id_type" label="ID document type" :options="$idTypes" required
                        placeholder="Select ID document" show-if="#guardian_country!=UG" />
                    <x-form.text name="guardian_id_type_other" label="Specify the ID document" required
                        placeholder="e.g. Driving permit" autocomplete="off" show-if="#guardian_id_type=other" />
                    <x-form.text name="guardian_nin" id="guardian_nin" label="National ID number (NIN)"
                        rule="id" transform="upper" country="#guardian_country" id-type="#guardian_id_type" id-optional hint="Optional." />
                    <x-form.phone name="guardian_phone" label="Telephone number" :countries="$countries" required />
                    <x-form.text name="guardian_email" label="Email address" type="email" rule="email" icon="bx-envelope" />
                    <x-form.text name="guardian_occupation" label="Occupation" />
                    <x-form.select name="guardian_tribe" label="Tribe" :options="$tribes" searchable addable placeholder="Select tribe" />
                </x-form.section>

                <x-form.section title="Relationship to the ward" icon="bx-link">
                    <x-form.select name="relationship_to_ward" id="relationship_to_ward" label="Relationship"
                        :options="\App\Support\FormOptions::guardianRelationships()" required placeholder="Select relationship" />
                    <x-form.text name="relationship_detail" label="Say how they are related" required
                        placeholder="e.g. Paternal uncle, family friend" autocomplete="off" show-if="#relationship_to_ward=relative|other" />
                </x-form.section>

                <x-form.section title="Residential address" subtitle="Where the guardian lives" icon="bx-map">
                    <x-form.location prefix="guardian" :fields="[
                        'district' => 'guardian_district',
                        'county' => 'guardian_municipality',
                        'sub_county' => 'guardian_sub_county',
                        'parish' => 'guardian_parish',
                        'village' => 'guardian_village',
                    ]" />
                    <x-form.text name="guardian_plot_number" label="Plot number" :col="4" />
                </x-form.section>
            </x-form.step>

            {{-- Step 4: suitability --}}
            <x-form.step :n="4" title="Suitability">
                <x-form.section title="Home and background" subtitle="What the Directorate needs to judge the guardian's suitability" icon="bx-home-heart">
                    <x-form.select name="lives_with_guardian" label="Will the ward live with the guardian?" :options="\App\Support\FormOptions::yesNoLower()" required placeholder="Select" />
                    <x-form.text name="household_size" label="People in the guardian's household" type="number" min="1" max="60" inputmode="numeric" hint="Optional." />
                    <x-form.select name="criminal_record" id="criminal_record" label="Does the guardian have a criminal record?" :options="\App\Support\FormOptions::yesNoLower()" required placeholder="Select" />
                    <x-form.textarea name="criminal_record_details" label="Details of the criminal record" required :min-length="10" :rows="2"
                        show-if="#criminal_record=yes" />
                    <x-form.text name="health_status" label="Health of the guardian" hint="Optional. Any condition that affects their ability to care." />
                    <x-form.textarea name="previous_experience" label="Experience caring for children or dependants" :rows="2" :max-length="1000" hint="Optional." />
                    <x-form.textarea name="religious_background" label="Religious background and practice" :rows="2" :max-length="1000" hint="Optional." />
                    <x-form.textarea name="motivation" label="Why is the guardian applying?" required :min-length="10" :max-length="1500"
                        placeholder="Explain the reasons and how the guardian will care for the ward." />
                </x-form.section>
            </x-form.step>

            {{-- Step 5: basis and terms --}}
            <x-form.step :n="5" title="Basis & terms">
                <x-form.section title="How the guardian is appointed" icon="bx-file">
                    <x-form.text name="testator_name" label="Who made the will (testator)" required autocomplete="off"
                        show-if="#guardianship_type=testamentary" />
                    <x-form.day name="will_date" label="Date of the will" required :col="6" show-if="#guardianship_type=testamentary" />
                    <x-form.textarea name="emergency_reason" label="Reason for the emergency" required :min-length="10" :rows="2"
                        show-if="#guardianship_type=emergency" placeholder="Why the ward needs a guardian at once." />
                    <x-form.select name="family_consent" id="family_consent" label="Does the wider family agree?" :options="\App\Support\FormOptions::familyConsent()" required placeholder="Select" />
                    <x-form.text name="family_consent_notes" label="What is the disagreement about?" required maxlength="500" show-if="#family_consent=no" />
                    <div class="col-12">
                        <div class="uf-alert" role="note">
                            <i class="bx bx-info-circle"></i>
                            <div><b>Choose the basis in step 1</b>
                                <span>Extra questions appear here for a guardian named in a will, or for an emergency appointment.</span></div>
                        </div>
                    </div>
                </x-form.section>

                <x-form.section title="Term and reporting" icon="bx-time-five">
                    <x-form.select name="guardianship_duration" id="guardianship_duration" label="Duration" :options="\App\Support\FormOptions::guardianshipDurations()" required placeholder="Select duration" />
                    <x-form.text name="duration_months" label="Number of months" type="number" min="1" max="240" inputmode="numeric" required
                        show-if="#guardianship_duration=specific_period" hint="The period starts the day the guardianship is approved." />
                    <x-form.select name="reporting_frequency" label="How often must the guardian report?" :options="\App\Support\FormOptions::reportingFrequencies()" required placeholder="Select frequency" />
                    <div class="col-12"><div class="uf-alert" data-gd-expiry role="status" hidden><i class="bx bx-calendar-check"></i><div><b>End of the guardianship</b> <span data-gd-expiry-text></span></div></div></div>
                </x-form.section>

                <x-form.section title="Powers of the guardian" subtitle="Choose every power that is granted" icon="bx-shield-quarter">
                    <x-form.field label="Powers granted" required :col="12">
                        <input type="text" name="powers_csv" id="powers_csv" class="uf-csv" tabindex="-1" autocomplete="off" required aria-hidden="true">
                        <div class="gd-powers" data-gd-powers>
                            @foreach ($powers as $key => $text)
                                <label class="gd-power">
                                    <input type="checkbox" value="{{ $key }}" data-power>
                                    <span><i class="bx bx-check"></i>{{ $text }}</span>
                                </label>
                            @endforeach
                        </div>
                    </x-form.field>
                    <x-form.textarea name="restrictions" label="Restrictions" :rows="2" :max-length="1000" hint="Optional. What the guardian must not do without approval, for example selling the ward's land." />
                    <x-form.select name="ward_has_property" id="ward_has_property" label="Does the ward own property?" :options="\App\Support\FormOptions::yesNoLower()" required placeholder="Select" />
                    <x-form.textarea name="ward_property_summary" label="Briefly describe the ward's property" required :min-length="5" :rows="2" show-if="#ward_has_property=yes" />
                </x-form.section>
            </x-form.step>

            {{-- Step 6: witnesses and authority --}}
            <x-form.step :n="6" title="Witnesses & authority">
                @foreach ([1, 2] as $i)
                    <x-form.section :title="'Witness ' . $i" icon="bx-id-card">
                        <x-form.text :name="'witness' . $i . '_name'" label="Full name" required rule="name" />
                        <x-form.text :name="'witness' . $i . '_nin'" label="National ID number (NIN)" rule="id" transform="upper" hint="Optional." />
                        <x-form.phone :name="'witness' . $i . '_phone'" label="Telephone number" :countries="$countries" required />
                        <x-form.text :name="'witness' . $i . '_address'" label="Address" required />
                    </x-form.section>
                @endforeach

                <x-form.section title="Imam and masjid" subtitle="The officiating authority" icon="bx-building-house">
                    <x-form.text name="imam_name" label="Imam / Qadhi in charge" :value="$imamName" :readonly="$isImaam" />
                    <x-form.text name="imam_reg_number" label="Registration number" hint="Optional." />
                    <x-form.text name="mosque_name" label="Masjid name" :value="$masjidName" :readonly="$isImaam && $masjidName !== ''" />
                    <x-form.text name="qadhi_area" label="Qadhi area / jurisdiction" hint="Optional." />
                </x-form.section>
            </x-form.step>

            {{-- Step 7: documents and photographs --}}
            <x-form.step :n="7" title="Documents & photos">
                <x-form.section title="Photographs" subtitle="Passport-size photos of the ward and the guardian" icon="bx-camera">
                    <x-form.photo name="ward_photo" label="Ward's photograph" :required="! $hasFile('ward_photo_path')" :existing="$fileUrl('ward_photo_path')" />
                    <x-form.photo name="guardian_photo" label="Guardian's photograph" :required="! $hasFile('guardian_photo_path')" :existing="$fileUrl('guardian_photo_path')" />
                </x-form.section>

                <x-form.section title="Supporting documents" subtitle="PDF, JPG or PNG, up to 5 MB each" icon="bx-folder">
                    <x-form.document name="birth_certificate" label="Birth certificate (or ID of an adult ward)" :required="! $hasFile('birth_certificate_path')" :existing="$fileUrl('birth_certificate_path')" />
                    <x-form.document name="death_certificate" label="Father's death certificate" :required="! $hasFile('death_certificate_path')" :existing="$fileUrl('death_certificate_path')" show-if="#ward_type=orphan" />
                    <x-form.document name="will_document" label="The will naming the guardian" :required="! $hasFile('will_document_path')" :existing="$fileUrl('will_document_path')" show-if="#guardianship_type=testamentary" />
                    <x-form.document name="lc1_letter" label="LC1 recommendation letter" hint="Optional. PDF, JPG or PNG, up to 5 MB" :existing="$fileUrl('lc1_letter_path')" />
                    <x-form.document name="court_order" label="Court or Qadhi order" hint="Optional. PDF, JPG or PNG, up to 5 MB" :existing="$fileUrl('court_order_path')" />
                </x-form.section>
            </x-form.step>
        </x-form.wizard>
    </div>

    @php
        $gdConfig = [
            'duplicateUrl' => route('guardianship.check-duplicate'),
            'currentId' => $isEdit ? $application->id : null,
            'powers' => $powers,
        ];
    @endphp
    <script type="application/json" id="gd-config">@json($gdConfig)</script>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script src="{{ asset('js/umsc-form-kit.js') }}?v={{ @filemtime(public_path('js/umsc-form-kit.js')) }}"></script>
    <script src="{{ asset('js/umsc-guardianship-form.js') }}?v={{ @filemtime(public_path('js/umsc-guardianship-form.js')) }}"></script>
@endpush
