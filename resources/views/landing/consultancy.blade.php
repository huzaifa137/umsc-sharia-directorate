@extends('layouts.app')

{{-- Consultation request, built from the same reusable <x-form.*> components as the Nikah, Divorce, Inheritance and Guardianship forms.
     Components:  resources/views/components/form/*.blade.php
     Behaviour:   public/js/umsc-form-kit.js (wizard) + public/js/umsc-consultancy-form.js (type picker, duplicate check, notes)
     Styling:     public/css/umsc-form-kit.css + public/css/umsc-consultancy-form.css
     Validation:  App\Http\Controllers\ConsultancyController (server side, mirrors the browser rules). --}}

@push('styles')
    <link rel="preload" href="{{ asset('data/uganda-locations.json') }}" as="fetch" crossorigin="anonymous">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link rel="stylesheet" href="{{ asset('css/umsc-form-kit.css') }}?v={{ @filemtime(public_path('css/umsc-form-kit.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/umsc-consultancy-form.css') }}?v={{ @filemtime(public_path('css/umsc-consultancy-form.css')) }}">
@endpush

@section('content')
    @php
        $isEdit = isset($application) && $application;
        $countryOptions = $countries->pluck('name', 'iso_3166_2')->all();
        $idTypes = \App\Support\FormOptions::foreignIdTypes();
        $types = \App\Support\FormOptions::consultationTypes();
        $typeIcons = \App\Support\FormOptions::consultationTypeIcons();

        $officer = \App\Services\AccessControl::user();
        $isImaam = \App\Services\AccessControl::role()?->slug === 'imaam';
        $masjidName = $isEdit
            ? ($application->mosque_name ?? '')
            : ($isImaam ? trim((string) ($officer?->mosque_name)) : '');
        $fileUrl = fn ($column) => ($isEdit && $application->{$column}) ? asset('storage/' . ltrim($application->{$column}, '/')) : null;

        $prefill = $isEdit ? $application->toArray() : null;

        $steps = [
            ['title' => 'The applicant', 'icon' => 'bx-user'],
            ['title' => 'Address & capacity', 'icon' => 'bx-map'],
            ['title' => 'The matter', 'icon' => 'bx-message-square-detail'],
            ['title' => 'Handling & referral', 'icon' => 'bx-time-five'],
            ['title' => 'Documents', 'icon' => 'bx-folder'],
            ['title' => 'Review & submit', 'icon' => 'bx-check-circle'],
        ];
    @endphp

    <div class="container-xxl flex-grow-1 container-p-y">
        <x-ui.hero :title="$isEdit ? 'Edit consultation request' : 'New consultation request'" icon="bx-conversation" color="#5d6b62"
            :lede="$isEdit ? 'Update request ' . $application->application_id . '. Your changes apply only when you save.' : 'Record a request for Islamic guidance: who is asking, the matter, how urgent it is and any documents.'"
            :crumbs="$isEdit
                ? ['Dashboard' => route('user.dashboard'), 'Consultancy' => route('consultancy.dashboard'), 'Requests' => route('consultancy.status.applications', 100), 'Edit' => null]
                : ['Dashboard' => route('user.dashboard'), 'Consultancy' => route('consultancy.dashboard'), 'New consultation' => null]">
            <a href="{{ $isEdit ? route('consultancy.show', $application->id) : route('consultancy.dashboard') }}" class="ml-btn"><i class="bx bx-arrow-back"></i> {{ $isEdit ? 'Back to request' : 'Dashboard' }}</a>
            <a href="{{ route('consultancy.status.applications', 100) }}" class="ml-btn"><i class="bx bx-list-ul"></i> All consultations</a>
        </x-ui.hero>

        <x-form.wizard id="consultancyForm"
            :action="$isEdit ? route('consultancy.update', $application->id) : route('consultancy.store')"
            :steps="$steps" :draft-key="$isEdit ? 'consultancy-edit-' . $application->id : 'consultancy'"
            payment-module="consultancy"
            :redirect="$isEdit ? route('consultancy.show', $application->id) : route('consultancy.dashboard')"
            :submit-label="$isEdit ? 'Save changes' : 'Submit request'"
            :mode="$isEdit ? 'edit' : 'create'"
            :prefill="$prefill"
            :app-id="$isEdit ? $application->application_id : null"
            :summary="[
                'Applicant' => ['applicant_name'],
                'Type' => ['consultation_type'],
                'Subject' => ['subject'],
                'Urgency' => ['urgency'],
            ]">

            {{-- Step 1: the applicant --}}
            <x-form.step :n="1" title="The applicant">
                <x-form.section title="Who is asking" subtitle="As shown on the national ID or passport" icon="bx-user">
                    <x-form.text name="applicant_name" label="Full name of the applicant" required rule="name" autocomplete="off" :col="12" />
                    <x-form.select name="applicant_gender" label="Gender" :options="\App\Support\FormOptions::genders()" required placeholder="Select gender" />
                    <x-form.select name="applicant_country" id="applicant_country" label="Country of nationality" :options="$countryOptions"
                        value="UG" searchable flags required placeholder="Select country" />
                    <x-form.select name="applicant_id_type" label="ID document type" :options="$idTypes" required
                        placeholder="Select ID document" show-if="#applicant_country!=UG" />
                    <x-form.text name="applicant_id_type_other" label="Specify the ID document" required
                        placeholder="e.g. Driving permit" autocomplete="off" show-if="#applicant_id_type=other" />
                    <x-form.text name="applicant_nin" id="applicant_nin" label="National ID number (NIN)"
                        rule="id" transform="upper" country="#applicant_country" id-type="#applicant_id_type" id-optional hint="Optional." />
                </x-form.section>

                <x-form.section title="How to reach the applicant" icon="bx-phone">
                    <x-form.phone name="applicant_phone" label="Telephone number" :countries="$countries" required />
                    <x-form.text name="applicant_email" label="Email address" type="email" rule="email" icon="bx-envelope" hint="Optional." />
                    <x-form.text name="applicant_occupation" label="Occupation" hint="Optional." />
                </x-form.section>
            </x-form.step>

            {{-- Step 2: address and capacity --}}
            <x-form.step :n="2" title="Address & capacity">
                <x-form.section title="Residential address" subtitle="Where the applicant lives" icon="bx-map">
                    <x-form.location prefix="applicant" :fields="[
                        'district' => 'applicant_district',
                        'county' => 'applicant_municipality',
                        'sub_county' => 'applicant_sub_county',
                        'parish' => 'applicant_parish',
                        'village' => 'applicant_village',
                    ]" />
                </x-form.section>

                <x-form.section title="Who is the consultation for" icon="bx-group">
                    <x-form.select name="capacity" id="capacity" label="The applicant is asking" :options="\App\Support\FormOptions::consultationCapacities()" required placeholder="Select" />
                    <x-form.text name="on_behalf_name" label="Name of the person it is for" required rule="name" autocomplete="off" show-if="#capacity=on_behalf" />
                    <x-form.text name="on_behalf_relationship" label="How is the applicant related to them?" required maxlength="100"
                        placeholder="e.g. Mother, guardian, employer" autocomplete="off" show-if="#capacity=on_behalf" />
                </x-form.section>
            </x-form.step>

            {{-- Step 3: the matter --}}
            <x-form.step :n="3" title="The matter">
                <x-form.section title="What kind of matter is it" subtitle="Choose the closest type" icon="bx-category">
                    <x-form.field label="Type of consultation" required :col="12">
                        <input type="text" name="consultation_type" id="consultation_type" class="uf-csv" tabindex="-1" autocomplete="off" required aria-hidden="true">
                        <div class="cs-types" data-cs-types>
                            @foreach ($types as $key => $text)
                                <button type="button" class="cs-type" data-type="{{ $key }}" aria-pressed="false">
                                    <i class="bx {{ $typeIcons[$key] ?? 'bx-circle' }}" aria-hidden="true"></i><span>{{ $text }}</span>
                                </button>
                            @endforeach
                        </div>
                    </x-form.field>
                    <x-form.text name="consultation_type_other" label="Say what kind of matter it is" required maxlength="255" autocomplete="off" show-if="#consultation_type=other" :col="12" />
                </x-form.section>

                <x-form.section title="Describe the matter" subtitle="The more the Sheikh knows, the better the guidance" icon="bx-message-square-detail">
                    <x-form.text name="subject" label="Subject, in a few words" required maxlength="500" autocomplete="off" :col="12"
                        placeholder="e.g. Selling family land held jointly with brothers" />
                    <div class="col-12" data-cs-dupe hidden></div>
                    <x-form.textarea name="description" label="Full description" required :min-length="20" :max-length="5000" :rows="5"
                        placeholder="What has happened, what the applicant wants to know, and what decision they face." />
                    <x-form.textarea name="background_info" label="Background" :max-length="5000" :rows="3"
                        hint="Optional. What the family, the Imam or others have already said or done." />
                    <x-form.select name="other_party_involved" id="other_party_involved" label="Is another person or family involved?" :options="\App\Support\FormOptions::yesNoLower()" required placeholder="Select" />
                    <x-form.textarea name="other_party_details" label="Who else is involved, and how?" required :min-length="5" :max-length="1000" :rows="2" show-if="#other_party_involved=yes" />
                </x-form.section>
            </x-form.step>

            {{-- Step 4: handling and referral --}}
            <x-form.step :n="4" title="Handling & referral">
                <x-form.section title="How the request should be handled" icon="bx-time-five">
                    <x-form.select name="urgency" id="urgency" label="How urgent is it?" :options="\App\Support\FormOptions::consultationUrgencies()" required placeholder="Select urgency" />
                    <x-form.select name="consultation_mode" id="consultation_mode" label="How should the applicant be advised?" :options="\App\Support\FormOptions::consultationModes()" required placeholder="Select how" />
                    <x-form.day name="preferred_date" label="Preferred date" :not-future="false" :col="6"
                        hint="Optional. A day the applicant would like to be seen or called." min="{{ now()->format('Y-m-d') }}" />
                    <div class="col-12" data-cs-note hidden></div>
                </x-form.section>

                <x-form.section title="Referral and masjid" subtitle="How the applicant came to the Directorate" icon="bx-building-house">
                    <x-form.select name="referral_source" id="referral_source" label="Referred by" :options="\App\Support\FormOptions::consultationReferrals()" required placeholder="Select" />
                    <x-form.text name="referral_detail" label="Who or which office?" required maxlength="150" autocomplete="off" show-if="#referral_source=office|other" />
                    <x-form.text name="mosque_name" label="Masjid" :value="$masjidName" :readonly="$isImaam && $masjidName !== ''" hint="Optional." />
                </x-form.section>
            </x-form.step>

            {{-- Step 5: documents --}}
            <x-form.step :n="5" title="Documents">
                <x-form.section title="Supporting documents" subtitle="PDF, Word, JPG or PNG, up to 5 MB each. Both are optional" icon="bx-folder">
                    <x-form.document name="id_document" label="Copy of the applicant's ID" hint="Optional. PDF, JPG or PNG, up to 5 MB" :existing="$fileUrl('id_document_path')" />
                    <x-form.document name="attachment" label="Document about the matter" hint="Optional. For example a letter, contract or court paper" :existing="$fileUrl('attachment_path')" />
                </x-form.section>
            </x-form.step>
        </x-form.wizard>
    </div>

    @php
        $csConfig = [
            'duplicateUrl' => route('consultancy.check-duplicate'),
            'currentId' => $isEdit ? $application->id : null,
            'types' => $types,
        ];
    @endphp
    <script type="application/json" id="cs-config">@json($csConfig)</script>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script src="{{ asset('js/umsc-form-kit.js') }}?v={{ @filemtime(public_path('js/umsc-form-kit.js')) }}"></script>
    <script src="{{ asset('js/umsc-consultancy-form.js') }}?v={{ @filemtime(public_path('js/umsc-consultancy-form.js')) }}"></script>
@endpush
