@extends('layouts.app')

{{-- Nikah application, built from the reusable <x-form.*> components.
     Components:  resources/views/components/form/*.blade.php
     Behaviour:   public/js/umsc-form-kit.js   Styling: public/css/umsc-form-kit.css
     Field names are unchanged, so MasterController@saveNikahApplication needs no change.
     Translations are intentionally not wired yet. --}}

@push('styles')
    <link rel="preload" href="{{ asset('data/uganda-locations.json') }}" as="fetch" crossorigin="anonymous">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link rel="stylesheet" href="{{ asset('css/umsc-form-kit.css') }}?v={{ @filemtime(public_path('css/umsc-form-kit.css')) }}">
@endpush

@section('content')
    @php
        // Edit mode: the very same wizard, pre-filled from an existing record.
        $isEdit = isset($application) && $application;
        $countryOptions = $countries->pluck('name', 'iso_3166_2')->all();
        $tribes = \App\Support\FormOptions::tribes();
        $idTypes = \App\Support\FormOptions::foreignIdTypes();

        // Imaams get their masjid and name filled in from their account (read-only).
        // Every other role keeps the editable fields.
        $officer = \App\Services\AccessControl::user();
        $isImaam = \App\Services\AccessControl::role()?->slug === 'imaam';
        $imamName = $isEdit ? ($application->imam_name ?? '') : \Helper::fullname();
        $masjidName = $isEdit
            ? ($application->masjid_name ?? '')
            : ($isImaam ? trim((string) ($officer?->mosque_name)) : '');
        $photoUrl = function ($path) {
            return $path ? asset('storage/' . ltrim($path, '/')) : null;
        };
        $steps = [
            ['title' => 'Groom', 'icon' => 'bx-male'],
            ['title' => 'Bride', 'icon' => 'bx-female'],
            ['title' => 'Parents', 'icon' => 'bx-group'],
            ['title' => 'Marriage & witnesses', 'icon' => 'bx-book-heart'],
            ['title' => 'Photographs', 'icon' => 'bx-camera'],
            ['title' => 'Review & submit', 'icon' => 'bx-check-shield'],
        ];
        $spouses = [
            'groom' => ['label' => 'Groom', 'n' => 1, 'icon' => 'bx-male', 'idField' => 'groomNIN', 'phone' => 'groom_telephone'],
            'bride' => ['label' => 'Bride', 'n' => 2, 'icon' => 'bx-female', 'idField' => 'brideNIN', 'phone' => 'bride_telephone'],
        ];
        $parents = [
            'groom' => [
                'Groom' => [
                    'father' => ['status' => 'groomFatherStatus', 'surname' => 'groom_father_surname', 'given' => 'groom_father_given_name', 'nin' => 'groom_father_nin', 'district' => 'groomFatherDistrict', 'tribe' => 'groomFatherTribe'],
                    'mother' => ['status' => 'groomMotherStatus', 'surname' => 'groom_mother_surname', 'given' => 'groom_mother_given_name', 'nin' => 'groomMotherNIN', 'district' => 'groomMotherDistrict', 'tribe' => 'groomMotherTribe'],
                ],
            ],
            'bride' => [
                'Bride' => [
                    'father' => ['status' => 'brideFatherStatus', 'surname' => 'bride_father_surname', 'given' => 'bride_father_given_name', 'nin' => 'brideFatherNIN', 'district' => 'brideFatherDistrict', 'tribe' => 'brideFatherTribe'],
                    'mother' => ['status' => 'brideMotherStatus', 'surname' => 'bride_mother_surname', 'given' => 'bride_mother_given_name', 'nin' => 'brideMotherNIN', 'district' => 'brideMotherDistrict', 'tribe' => 'brideMotherTribe'],
                ],
            ],
        ];
    @endphp

    <div class="container-xxl flex-grow-1 container-p-y">
        @if ($isEdit)
            <x-ui.hero title="Edit Nikah application"
                :lede="'Update the record ' . $application->application_id . '. Your changes apply only when you save.'"
                :crumbs="['Dashboard' => route('user.dashboard'), 'Nikah' => route('nikah.dashboard'), 'Applications' => route('nikkah.applications'), 'Edit' => null]" icon="bx-heart" color="#136a3b">
                <a href="{{ route('nikkah.applications') }}" class="ml-btn"><i class="bx bx-list-ul"></i> All nikah applications</a>
            </x-ui.hero>
        @else
            <x-ui.hero title="Nikah application"
                lede="Register a marriage: groom, bride, parents, witnesses and photographs."
                :crumbs="['Dashboard' => route('user.dashboard'), 'Nikah' => route('nikah.dashboard'), 'New application' => null]" icon="bx-heart" color="#136a3b">
                <a href="{{ route('nikkah.applications') }}" class="ml-btn"><i class="bx bx-list-ul"></i> All nikah applications</a>
            </x-ui.hero>
        @endif

        <x-form.wizard id="nikkahForm"
            :action="$isEdit ? url('/nikah/' . $application->id . '/update') : route('nikkah.save')"
            :steps="$steps" :draft-key="$isEdit ? 'nikah-edit-' . $application->id : 'nikah'"
            payment-module="nikah"
            :redirect="$isEdit ? route('nikkah.applications') : route('nikah.dashboard')"
            :submit-label="$isEdit ? 'Save changes' : 'Submit application'"
            :mode="$isEdit ? 'edit' : 'create'"
            :prefill="$isEdit ? $application->toArray() : null"
            :app-id="$isEdit ? $application->application_id : null"
            :summary="[
                'Groom' => ['groom_given_name', 'groom_surname'],
                'Bride' => ['bride_given_name', 'bride_surname'],
                'Dowry' => ['dowery_type'],
            ]">

            {{-- Steps 1 and 2: groom and bride share one layout --}}
            @foreach ($spouses as $p => $s)
                <x-form.step :n="$s['n']" :title="$s['label']">
                    <x-form.section :title="$s['label'] . '\'s details'" subtitle="As shown on the national ID or passport"
                        :icon="$s['icon']">
                        <x-form.text :name="$p . '_surname'" label="Surname" required rule="name" autocomplete="off" />
                        <x-form.text :name="$p . '_given_name'" label="Given name" required rule="name" autocomplete="off" />
                        <x-form.date :prefix="$p" label="Date of birth" hint="Both parties must be at least 18." />
                        <x-form.select :name="$p . '_country'" label="Country of nationality" :options="$countryOptions"
                            value="UG" searchable flags required placeholder="Select country" />
                        {{-- Shown only for non-Ugandans: which document they give instead of a NIN --}}
                        <x-form.select :name="$p . '_id_type'" label="ID document type" :options="$idTypes"
                            placeholder="Select ID document" :show-if="'#' . $p . '_country!=UG'" />
                        <x-form.text :name="$p . '_id_type_other'" label="Specify the ID document" required
                            placeholder="e.g. Driving permit" autocomplete="off"
                            :show-if="'#' . $p . '_id_type=other'" />
                        <x-form.text :name="$s['idField']" :id="$s['idField']" label="National ID number (NIN)"
                            rule="id" transform="upper" :country="'#' . $p . '_country'"
                            :id-type="'#' . $p . '_id_type'" id-optional
                            hint="Optional. Leave blank if the client has no ID document." />
                        <x-form.phone :name="$s['phone']" label="Telephone number" :countries="$countries" required />
                        <x-form.text :name="$p . '_email'" label="Email address" type="email" rule="email" icon="bx-envelope" />
                        <x-form.select :name="$p . '_tribe'" label="Tribe" :options="$tribes" searchable addable required
                            placeholder="Select tribe" />
                    </x-form.section>

                    <x-form.section title="Residential address"
                        :subtitle="'Where the ' . strtolower($s['label']) . ' currently lives'" icon="bx-map">
                        <x-form.location :prefix="$p" :fields="[
                            'district' => $p . '_district',
                            'county' => $p . '_county',
                            'sub_county' => $p . '_sub_county',
                            'parish' => $p . '_parish',
                            'village' => $p . '_village',
                        ]" />
                        <x-form.text :name="$p . '_plot'" label="Plot number" :col="4" />
                    </x-form.section>
                </x-form.step>
            @endforeach

            {{-- Step 3: parents --}}
            <x-form.step :n="3" title="Parents">
                @foreach ($parents as $side => $groups)
                    @foreach ($groups as $who => $pair)
                        @foreach ($pair as $role => $f)
                            @php $alive = '#' . $f['status'] . '=Alive'; @endphp
                            <x-form.section :title="$who . '\'s ' . $role"
                                :icon="$role === 'father' ? 'bx-user' : 'bx-user-circle'">
                                <x-form.select :name="$f['status']" label="Status" :options="['Alive', 'Deceased']"
                                    required :col="4" placeholder="Select status" />
                                <x-form.text :name="$f['surname']" label="Surname" required rule="name" :col="4" />
                                <x-form.text :name="$f['given']" label="Given name" required rule="name" :col="4" />
                                <x-form.text :name="$f['nin']" label="National ID number (NIN)" rule="id" transform="upper"
                                    :col="4" hint="Optional. Leave blank if the parent has none." />
                                <x-form.select :name="$f['tribe']" label="Tribe" :options="$tribes" searchable addable
                                    :required-if="$alive" :col="4" placeholder="Select tribe" />
                                <x-form.location :prefix="$f['status'] . '_loc'" :span="4" :col="12" :required="false"
                                    :required-if="$alive" :fields="['district' => $f['district']]" />
                            </x-form.section>
                        @endforeach
                    @endforeach
                @endforeach
            </x-form.step>

            {{-- Step 4: marriage details and witnesses --}}
            <x-form.step :n="4" title="Marriage & witnesses">
                <x-form.section title="Marriage details" subtitle="Dowry, officiating imam and masjid" icon="bx-book-heart">
                    <x-form.select name="dowery_type" id="doweryType" label="Dowry type" :options="['cash' => 'Cash', 'asset' => 'Asset']"
                        required placeholder="Select dowry type" />
                    <x-form.text name="dowery_specify" id="doweryDetail" label="Dowry details" required rule="dowry"
                        data-dowry-type="#doweryType" placeholder="Choose a dowry type first" autocomplete="off" />
                    <x-form.text name="imam_name" label="Imam in charge" :value="$imamName" :readonly="$isImaam" />
                    <x-form.text name="masjid_name" label="Masjid name" :value="$masjidName"
                        :readonly="$isImaam && $masjidName !== ''" />
                </x-form.section>

                @foreach ([1 => "groom's side", 2 => "bride's side"] as $i => $side)
                    <x-form.section :title="'Male witness ' . $i . ' (' . $side . ')'" icon="bx-id-card">
                        <x-form.text :name="'witness' . $i . '_surname'" label="Surname" required rule="name" />
                        <x-form.text :name="'witness' . $i . '_given_name'" label="Given name" required rule="name" />
                        <x-form.text :name="'witness' . $i . '_nin'" label="National ID number (NIN)" rule="id"
                            transform="upper" hint="Optional." />
                        <x-form.phone :name="'witness' . $i . '_telephone'" label="Telephone number"
                            :countries="$countries" required />
                        <x-form.text :name="'witness' . $i . '_address'" label="Address" required />
                        <x-form.location :prefix="'witness' . $i" :span="6" :col="12"
                            :fields="['district' => 'witness' . $i . 'District']" />
                    </x-form.section>
                @endforeach
            </x-form.step>

            {{-- Step 5: photographs --}}
            <x-form.step :n="5" title="Photographs">
                <x-form.section title="Passport photographs" subtitle="Clear, front-facing, plain background"
                    icon="bx-camera">
                    @php
                        $groomExisting = $isEdit ? $photoUrl($application->groom_photo_path) : null;
                        $brideExisting = $isEdit ? $photoUrl($application->bride_photo_path) : null;
                    @endphp
                    <x-form.photo name="groomPhoto" label="Groom's photograph" :required="!$groomExisting"
                        :existing="$groomExisting" />
                    <x-form.photo name="bridePhoto" label="Bride's photograph" :required="!$brideExisting"
                        :existing="$brideExisting" />
                </x-form.section>
            </x-form.step>
        </x-form.wizard>
    </div>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script src="{{ asset('js/umsc-form-kit.js') }}?v={{ @filemtime(public_path('js/umsc-form-kit.js')) }}"></script>
@endpush
