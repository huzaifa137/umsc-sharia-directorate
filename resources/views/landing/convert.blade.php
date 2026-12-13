@extends('layouts.app')

{{-- Convert (shahada) application, built from the same reusable <x-form.*> components as the Nikah and Divorce forms.
     Components:  resources/views/components/form/*.blade.php
     Behaviour:   public/js/umsc-form-kit.js (wizard) + public/js/umsc-convert-form.js (age, consent for under 18s, sponsor, declaration)
     Styling:     public/css/umsc-form-kit.css
     Validation:  App\Http\Controllers\ConvertController (server side, mirrors the browser rules). --}}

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
            ['title' => 'Convert', 'icon' => 'bx-user'],
            ['title' => 'Faith background', 'icon' => 'bx-book-open'],
            ['title' => 'Home & family', 'icon' => 'bx-home-heart'],
            ['title' => 'Shahada & witnesses', 'icon' => 'bx-star'],
            ['title' => 'Sponsor & support', 'icon' => 'bx-donate-heart'],
            ['title' => 'Photo & declaration', 'icon' => 'bx-camera'],
            ['title' => 'Review & submit', 'icon' => 'bx-check-shield'],
        ];
    @endphp

    <div class="container-xxl flex-grow-1 container-p-y">
        @if ($isEdit)
            <x-ui.hero title="Edit convert application"
                :lede="'Update the record ' . $application->application_id . '. Your changes apply only when you save.'"
                :crumbs="['Dashboard' => route('user.dashboard'), 'Converts' => route('convert.dashboard'), 'Applications' => route('convert.status.applications', 100), 'Edit' => null]" icon="bx-refresh" color="#be185d">
                <a href="{{ route('convert.status.applications', 100) }}" class="ml-btn"><i class="bx bx-list-ul"></i> All converts applications</a>
            </x-ui.hero>
        @else
            <x-ui.hero title="Convert application"
                lede="Record a new Muslim: who they are, their background, the shahada and its witnesses, their sponsor and the support they need."
                :crumbs="['Dashboard' => route('user.dashboard'), 'Converts' => route('convert.dashboard'), 'New application' => null]" icon="bx-refresh" color="#be185d">
                <a href="{{ route('convert.status.applications', 100) }}" class="ml-btn"><i class="bx bx-list-ul"></i> All converts applications</a>
            </x-ui.hero>
        @endif

        <x-form.wizard id="convertForm"
            :action="$isEdit ? route('convert.update', $application->id) : route('save.convert.application')"
            :steps="$steps" :draft-key="$isEdit ? 'convert-edit-' . $application->id : 'convert'"
            payment-module="convert"
            :redirect="$isEdit ? route('convert.status.applications', 100) : route('convert.dashboard')"
            :submit-label="$isEdit ? 'Save changes' : 'Submit application'"
            :mode="$isEdit ? 'edit' : 'create'"
            :prefill="$isEdit ? $application->toArray() : null"
            :app-id="$isEdit ? $application->application_id : null"
            :summary="[
                'Former name' => ['former_names'],
                'Muslim name' => ['new_names'],
                'Former religion' => ['former_religion'],
                'Date of shahada' => ['conversion_date'],
            ]">

            {{-- Step 1: the convert --}}
            <x-form.step :n="1" title="Convert">
                <x-form.section title="The convert" subtitle="As shown on the national ID or passport" icon="bx-user">
                    <x-form.text name="former_names" label="Full name before conversion" required rule="name" autocomplete="off" />
                    <x-form.text name="new_names" label="Muslim name" rule="name" autocomplete="off"
                        hint="Optional. The name the convert has chosen." />
                    <x-form.select name="gender" label="Gender" :options="\App\Support\FormOptions::genders()" required
                        placeholder="Select gender" />
                    <x-form.day name="date_of_birth" label="Date of birth" required :col="6" :min-year="1900"
                        hint="A convert under 18 needs a parent's or guardian's consent (asked on the Home & family step)." />
                    <div class="col-12" data-cv-age hidden></div>
                    <x-form.select name="marital_status" label="Marital status" :options="\App\Support\FormOptions::maritalStatuses()"
                        required placeholder="Select status" />
                    <x-form.select name="country" label="Country of nationality" :options="$countryOptions"
                        value="UG" searchable flags required placeholder="Select country" />
                    <x-form.select name="id_type" label="ID document type" :options="$idTypes" required
                        placeholder="Select ID document" show-if="#country!=UG" />
                    <x-form.text name="id_type_other" label="Specify the ID document" required
                        placeholder="e.g. Driving permit" autocomplete="off" show-if="#id_type=other" />
                    <x-form.text name="nin" id="nin" label="National ID number (NIN)" rule="id" transform="upper"
                        country="#country" id-type="#id_type" id-optional
                        hint="Optional. If given, the number is checked so a person is not registered twice." />
                    <x-form.select name="tribe" label="Tribe" :options="$tribes" searchable addable required
                        placeholder="Select tribe" />
                    <x-form.text name="occupation" label="Occupation" required autocomplete="off" />
                    <x-form.phone name="contact" label="Telephone number" :countries="$countries" required />
                    <x-form.text name="email" label="Email address" type="email" rule="email" icon="bx-envelope" hint="Optional." />
                </x-form.section>
            </x-form.step>

            {{-- Step 2: faith background --}}
            <x-form.step :n="2" title="Faith background">
                <x-form.section title="Where the convert comes from" subtitle="The faith they are leaving and why" icon="bx-book-open">
                    <x-form.select name="former_religion" id="former_religion" label="Former religion"
                        :options="\App\Support\FormOptions::formerReligions()" required placeholder="Select religion" />
                    <x-form.select name="former_denomination" label="Denomination"
                        :options="\App\Support\FormOptions::formerDenominations()" addable add-label="Other denomination"
                        placeholder="Select denomination" show-if="#former_religion=Christianity" hint="Optional." />
                    <x-form.select name="family_aware" label="Does the family know?"
                        :options="\App\Support\FormOptions::familyAwareness()" required placeholder="Select" />
                    <x-form.textarea name="conversion_reasons" label="Why is the convert embracing Islam?" :rows="3"
                        :max-length="1000" hint="Optional. In the convert's own words." />
                </x-form.section>
            </x-form.step>

            {{-- Step 3: home, family and (under 18) consent --}}
            <x-form.step :n="3" title="Home & family">
                <x-form.section title="Where the convert lives" subtitle="Current residence and home area" icon="bx-map">
                    <x-form.text name="current_residence" label="Current residence" required :col="12"
                        placeholder="Where the convert is staying now" autocomplete="off" />
                    <x-form.location prefix="home" :fields="[
                        'district' => 'district',
                        'county' => 'county',
                        'sub_county' => 'sub_county',
                        'parish' => 'parish',
                        'village' => 'village',
                    ]" />
                </x-form.section>

                <x-form.section title="Parents" subtitle="Optional" icon="bx-group">
                    <x-form.text name="father_name" label="Father's name" autocomplete="off" />
                    <x-form.text name="mother_name" label="Mother's name" autocomplete="off" />
                </x-form.section>

                {{-- Only for a convert under 18: shown and required by public/js/umsc-convert-form.js --}}
                <x-form.section title="Parent or guardian's consent" icon="bx-shield-quarter"
                    subtitle="A convert under 18 needs somebody with parental authority to agree" data-cv-consent hidden>
                    <x-form.text name="consent_given_by" label="Name of the parent or guardian" required autocomplete="off"
                        show-if="#is_minor=Yes" />
                    <x-form.select name="consent_relationship" label="Relationship to the convert"
                        :options="\App\Support\FormOptions::consentRelationships()" required placeholder="Select"
                        show-if="#is_minor=Yes" />
                    <x-form.phone name="consent_phone" label="Telephone number" :countries="$countries" required
                        show-if="#is_minor=Yes" />
                </x-form.section>
                <input type="hidden" id="is_minor" value="No" data-derived>
            </x-form.step>

            {{-- Step 4: the shahada and its witnesses --}}
            <x-form.step :n="4" title="Shahada & witnesses">
                <x-form.section title="The shahada" subtitle="When, where and before whom" icon="bx-star">
                    <x-form.day name="conversion_date" label="Date of the shahada" required :col="6"
                        after="#date_of_birth" after-label="date of birth" />
                    <x-form.text name="conversion_place" label="Place of the shahada" required autocomplete="off"
                        placeholder="Masjid, village or town" />
                    <x-form.text name="mosque_name" label="Masjid name" :value="$masjidName"
                        :readonly="$isImaam && $masjidName !== ''" hint="Optional." />
                    <x-form.text name="imam_name" label="Imam / Sheikh who received the shahada" :value="$imamName"
                        :readonly="$isImaam" hint="Optional." />
                    <x-form.text name="imam_reg" label="Imam registration number" hint="Optional." />
                </x-form.section>

                @foreach ([1, 2] as $i)
                    <x-form.section :title="'Witness ' . $i" subtitle="A Muslim who heard the shahada" icon="bx-id-card">
                        <x-form.text :name="'w' . $i . '_surname'" label="Surname" required rule="name" />
                        <x-form.text :name="'w' . $i . '_given_name'" label="Given name" required rule="name" />
                        <x-form.text :name="'w' . $i . '_nin'" label="National ID number (NIN)" rule="id"
                            transform="upper" hint="Optional." />
                        <x-form.phone :name="'w' . $i . '_phone'" label="Telephone number" :countries="$countries" required />
                        <x-form.text :name="'w' . $i . '_address'" label="Address" required />
                    </x-form.section>
                @endforeach
            </x-form.step>

            {{-- Step 5: sponsor and support after conversion --}}
            <x-form.step :n="5" title="Sponsor & support">
                <x-form.section title="Sponsor" subtitle="Somebody who stands with the new Muslim. Optional" icon="bx-user-check">
                    <x-form.text name="guardian_name" id="guardian_name" label="Sponsor's name" autocomplete="off"
                        hint="Leave empty if the convert has no sponsor yet." />
                    <x-form.select name="guardian_relationship" label="Relationship to the convert"
                        :options="\App\Support\FormOptions::sponsorRelationships()" placeholder="Select"
                        show-if="#guardian_name!=" />
                    <x-form.phone name="guardian_phone" label="Sponsor's telephone" :countries="$countries" required
                        show-if="#guardian_name!=" />
                    <x-form.text name="guardian_occupation" label="Sponsor's occupation" show-if="#guardian_name!=" />
                    <x-form.text name="guardian_address" label="Sponsor's address" :col="12" show-if="#guardian_name!=" />
                    <x-form.textarea name="guardian_declaration" label="Sponsor's statement" :rows="2" :max-length="1000"
                        show-if="#guardian_name!=" hint="Optional. Why the sponsor vouches for the convert." />
                </x-form.section>

                <x-form.section title="Support after conversion" subtitle="Help the new Muslim may need in the first months"
                    icon="bx-donate-heart">
                    <x-form.select name="support_needed" id="support_needed" label="Main support needed"
                        :options="\App\Support\FormOptions::convertSupportNeeds()" required placeholder="Select" />
                    <x-form.textarea name="support_notes" label="Notes on the support" :rows="2" :max-length="500"
                        show-if="#support_needed!=none" hint="Optional." />
                </x-form.section>
            </x-form.step>

            {{-- Step 6: photograph and the convert's own declaration --}}
            <x-form.step :n="6" title="Photo & declaration">
                <x-form.section title="Photograph and signature" subtitle="Both optional" icon="bx-camera">
                    @php($existingPhoto = $isEdit ? $photoUrl($application->photo_path) : null)
                    @php($existingSignature = $isEdit ? $photoUrl($application->signature) : null)
                    <x-form.photo name="photo" label="Passport photograph" :existing="$existingPhoto" />
                    <x-form.document name="signatureFile" label="Signed declaration or signature"
                        :existing="$existingSignature" hint="A scan or photo of the signed page. PDF, JPG or PNG, up to 5 MB" />
                </x-form.section>

                <x-form.section title="Declaration" subtitle="The convert confirms their own choice" icon="bx-badge-check">
                    <x-form.select name="declaration_agreement" label="Is the convert entering Islam of their own free will?"
                        :options="['Yes' => 'Yes, of their own free will', 'No' => 'No']" required :col="12"
                        placeholder="Select" data-rule="agree" />
                </x-form.section>
            </x-form.step>
        </x-form.wizard>
    </div>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script src="{{ asset('js/umsc-form-kit.js') }}?v={{ @filemtime(public_path('js/umsc-form-kit.js')) }}"></script>
    <script src="{{ asset('js/umsc-convert-form.js') }}?v={{ @filemtime(public_path('js/umsc-convert-form.js')) }}"></script>
@endpush
