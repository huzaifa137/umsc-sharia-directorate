{{-- Converts quick-view (eye icon) and delete flow, rendered ONCE per page.
     Include AFTER the loop over applications, never inside it.
     The modal itself is the shared layouts.views.quick-view; this file only says what a convert record shows. --}}

<!-- SweetAlert2 -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.all.min.js"></script>

@include('layouts.views.quick-view')

@php
    $cvCanEdit = \App\Services\AccessControl::can('convert.edit');
    $cvLabels = [
        'gender' => \App\Support\FormOptions::genders(),
        'marital' => \App\Support\FormOptions::maritalStatuses(),
        'sponsor' => \App\Support\FormOptions::sponsorRelationships(),
        'consent' => \App\Support\FormOptions::consentRelationships(),
        'aware' => \App\Support\FormOptions::familyAwareness(),
        'support' => \App\Support\FormOptions::convertSupportNeeds(),
        'status' => \App\Support\FormOptions::convertStatusLabels(),
    ];
@endphp

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const L = @json($cvLabels);
        const canEdit = @json($cvCanEdit);
        const ADULT_AGE = {{ \App\Http\Controllers\ConvertController::ADULT_AGE }};

        const ageOn = (dob, on) => {
            if (!dob) return null;
            const b = new Date(String(dob).slice(0, 10) + 'T00:00:00');
            const t = on ? new Date(String(on).slice(0, 10) + 'T00:00:00') : new Date();
            if (isNaN(b) || isNaN(t)) return null;
            let a = t.getFullYear() - b.getFullYear();
            if (t.getMonth() < b.getMonth() || (t.getMonth() === b.getMonth() && t.getDate() < b.getDate())) a--;
            return a;
        };

        document.addEventListener('click', function (e) {
            const btn = e.target.closest('.view-application');
            if (!btn) return;
            const id = btn.dataset.id;

            UmscQV.open({
                url: `/convert/${id}/details`,
                title: 'Convert application',
                record: `/records/convert/${id}`,
                edit: canEdit ? `/convert/${id}/edit` : null,
                meta: (d, h) => ({
                    sub: d.application_id,
                    status: h.label(L.status, d.status === 'pending' ? 'submitted' : d.status),
                }),
                build: (d, h) => {
                    const out = [];
                    const photo = d.photo_path ? `/storage/${String(d.photo_path).replace(/^\/+/, '')}` : null;
                    const age = ageOn(d.date_of_birth);
                    const isMinor = age !== null && age < ADULT_AGE;
                    const address = h.join(d.village, d.parish, d.sub_county, d.county, d.district);

                    if (d.status === 'rejected') {
                        out.push({ raw: `<div class="qv-alert danger"><b>Rejected.</b> ${h.esc(d.rejection_reason || 'No reason recorded.')}</div>` });
                    }

                    out.push({
                        title: 'Application', icon: 'bx-file',
                        rows: [
                            ['Reference', d.application_id],
                            ['Status', h.label(L.status, d.status === 'pending' ? 'submitted' : d.status)],
                            ['Submitted', h.datetime(d.created_at)],
                            ['Certified', h.datetime(d.approved_at)],
                        ],
                    });

                    out.push({ people: [{
                        title: 'The convert', icon: 'bx-user', photo,
                        rows: [
                            ['Former name', d.former_names],
                            ['Muslim name', d.new_names],
                            ['Gender', h.label(L.gender, d.gender)],
                            ['Date of birth', h.date(d.date_of_birth) + (age !== null ? ` (${age} years)` : '')],
                            ['Marital status', h.label(L.marital, d.marital_status)],
                            ['Nationality', d.country],
                            ['National ID (NIN)', d.nin],
                            ['ID document', d.country && d.country !== 'UG' ? h.label(null, d.id_type) + (d.id_type_other ? ' (' + d.id_type_other + ')' : '') : ''],
                            ['Tribe', d.tribe],
                            ['Occupation', d.occupation],
                            ['Telephone', d.contact],
                            ['Email', d.email],
                        ],
                    }] });

                    out.push({
                        title: 'Faith background', icon: 'bx-book-open',
                        rows: [
                            ['Former religion', d.former_religion],
                            ['Denomination', d.former_denomination],
                            ['Family aware', h.label(L.aware, d.family_aware)],
                            ['Reasons for embracing Islam', d.conversion_reasons, { wide: true }],
                        ],
                    });

                    out.push({
                        title: 'Home and family', icon: 'bx-home-heart',
                        rows: [
                            ['Current residence', d.current_residence, { wide: true }],
                            ['Home address', address, { wide: true }],
                            ["Father's name", d.father_name],
                            ["Mother's name", d.mother_name],
                        ],
                    });

                    if (isMinor || d.consent_given_by) {
                        out.push({
                            title: 'Consent (convert under 18)', icon: 'bx-shield-quarter',
                            rows: [
                                ['Given by', d.consent_given_by],
                                ['Relationship', h.label(L.consent, d.consent_relationship)],
                                ['Telephone', d.consent_phone],
                            ],
                        });
                    }

                    out.push({
                        title: 'The shahada', icon: 'bx-star',
                        rows: [
                            ['Date of the shahada', h.date(d.conversion_date)],
                            ['Place', d.conversion_place],
                            ['Masjid', d.mosque_name],
                            ['Imam', d.imam_name],
                            ['Imam registration number', d.imam_reg],
                        ],
                    });

                    out.push({
                        title: 'Witnesses', icon: 'bx-id-card',
                        table: {
                            head: ['', 'Name', 'NIN', 'Telephone', 'Address'],
                            rows: [1, 2].map(i => ['Witness ' + i, h.words(d['w' + i + '_given_name'], d['w' + i + '_surname']), d['w' + i + '_nin'], d['w' + i + '_phone'], d['w' + i + '_address']]),
                        },
                    });

                    out.push({
                        title: 'Sponsor and support', icon: 'bx-donate-heart',
                        rows: [
                            ['Sponsor', d.guardian_name],
                            ['Relationship', h.label(L.sponsor, d.guardian_relationship)],
                            ['Occupation', d.guardian_occupation],
                            ['Telephone', d.guardian_phone],
                            ['Address', d.guardian_address, { wide: true }],
                            ['Support needed', h.label(L.support, d.support_needed)],
                            ['Support notes', d.support_notes, { wide: true }],
                        ],
                    });

                    if (d.status === 'accomplished') {
                        out.push({
                            title: 'Officer verification', icon: 'bx-badge-check',
                            rows: [
                                ['Certifying officer', d.officer_name],
                                ['Position', d.officer_position],
                                ['Registration number', d.registration_number],
                                ['Verified on', h.date(d.verification_date)],
                                ['Remarks', d.officer_remarks, { wide: true }],
                            ],
                        });
                    }

                    return out;
                },
            });
        });
    });
</script>

{{-- Edit opens the full wizard (route convert.edit.applications); delete goes to the recycle bin. --}}
@include('layouts.views.convert-delete')
