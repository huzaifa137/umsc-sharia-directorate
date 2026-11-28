{{-- Guardianship quick-view (eye icon) and delete flow, rendered ONCE per page.
     Include AFTER the loop over applications, never inside it.
     The modal itself is the shared layouts.views.quick-view; this file only says what a guardianship record shows.
     Reads GET /guardianship/{id}/details. Edit opens the full wizard (route guardianship.edit.applications);
     delete goes to the recycle bin. --}}

<!-- SweetAlert2 -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.all.min.js"></script>

@include('layouts.views.quick-view')

@php
    $gdCanEdit = \App\Services\AccessControl::can('guardianship.edit');
    $gdLabels = [
        'status' => \App\Support\FormOptions::guardianshipStatusLabels(),
        'wardType' => \App\Support\FormOptions::wardTypes(),
        'type' => \App\Support\FormOptions::guardianshipTypes(),
        'parent' => \App\Support\FormOptions::parentStatuses(),
        'education' => \App\Support\FormOptions::educationLevels(),
        'relation' => \App\Support\FormOptions::guardianRelationships(),
        'duration' => \App\Support\FormOptions::guardianshipDurations(),
        'reporting' => \App\Support\FormOptions::reportingFrequencies(),
        'powers' => \App\Support\FormOptions::guardianshipPowers(),
        'consent' => \App\Support\FormOptions::familyConsent(),
        'marital' => \App\Support\FormOptions::guardianMaritalStatuses(),
        'idType' => \App\Support\FormOptions::foreignIdTypes(),
    ];
@endphp

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const L = @json($gdLabels);
        const canEdit = @json($gdCanEdit);

        document.addEventListener('click', function (e) {
            const btn = e.target.closest('.view-application');
            if (!btn) return;
            const id = btn.dataset.id;

            UmscQV.open({
                url: `/guardianship/${id}/details`,
                title: 'Guardianship application',
                record: `/records/guardianship/${id}`,
                edit: canEdit ? `/guardianship/${id}/edit` : null,
                meta: (d, h) => ({
                    sub: d.application_id,
                    status: h.label(L.status, d.status === 'submitted' ? 'pending' : d.status),
                }),
                build: (d, h) => {
                    const file = p => p ? `/storage/${String(p).replace(/^\/+/, '')}` : null;
                    const doc = (name, p) => p
                        ? `<a href="${h.esc(file(p))}" data-docview="file" data-docview-title="${h.esc(name)}"><i class="bx bx-paperclip"></i> ${h.esc(name)}</a>` : '';
                    const out = [];

                    if (d.status === 'rejected') {
                        out.push({ raw: `<div class="qv-alert danger"><b>Rejected.</b> ${h.esc(d.rejection_reason || 'No reason recorded.')}</div>` });
                    }

                    out.push({
                        title: 'Application', icon: 'bx-file',
                        rows: [
                            ['Reference', d.application_id],
                            ['Status', h.label(L.status, d.status === 'submitted' ? 'pending' : d.status)],
                            ['Submitted', h.datetime(d.created_at)],
                            ['Approved', h.datetime(d.approved_at)],
                            ['Type of guardianship', h.label(L.type, d.guardianship_type)],
                            ['Ends on', d.guardianship_duration === 'indefinite' ? 'No end date' : h.date(d.expiry_date)],
                        ],
                    });

                    out.push({
                        people: [
                            {
                                title: 'The ward', icon: 'bx-child', photo: file(d.ward_photo_path),
                                rows: [
                                    ['Name', d.ward_name, { wide: true }],
                                    ['Gender', h.label(null, d.ward_gender)],
                                    ['Date of birth', h.date(d.ward_dob)],
                                    ['Age', d.ward_age !== null && d.ward_age !== undefined ? d.ward_age + ' years' : ''],
                                    ['Nationality', d.ward_country],
                                    ['Ward type', h.label(L.wardType, d.ward_type)],
                                    ['Education', h.label(L.education, d.ward_education_level)],
                                    ['Birth certificate no.', d.birth_certificate_number],
                                    ['Health and care needs', d.health_conditions, { wide: true }],
                                ],
                            },
                            {
                                title: 'The guardian', icon: 'bx-user-voice', photo: file(d.guardian_photo_path),
                                rows: [
                                    ['Name', d.guardian_name, { wide: true }],
                                    ['Gender', h.label(null, d.guardian_gender)],
                                    ['Date of birth', h.date(d.guardian_dob)],
                                    ['ID number', d.guardian_nin],
                                    ['ID document', d.guardian_country && d.guardian_country !== 'UG' ? h.label(L.idType, d.guardian_id_type) + (d.guardian_id_type_other ? ' (' + d.guardian_id_type_other + ')' : '') : ''],
                                    ['Nationality', d.guardian_country],
                                    ['Telephone', d.guardian_phone],
                                    ['Email', d.guardian_email],
                                    ['Relationship', h.join(h.label(L.relation, d.relationship_to_ward), d.relationship_detail)],
                                    ['Address', h.join(d.guardian_plot_number ? 'Plot ' + d.guardian_plot_number : '', d.guardian_village, d.guardian_parish, d.guardian_sub_county, d.guardian_municipality, d.guardian_district) || d.guardian_address, { wide: true }],
                                ],
                            },
                        ],
                    });

                    out.push({
                        title: 'Parents', icon: 'bx-group',
                        rows: [
                            ['Father', d.father_name || ''],
                            ['Father status', h.label(L.parent, d.father_status)],
                            ['Mother', d.mother_name || ''],
                            ['Mother status', h.label(L.parent, d.mother_status)],
                        ],
                    });

                    const basis = [];
                    if (d.guardianship_type === 'testamentary') {
                        basis.push(['Testator (who made the will)', d.testator_name], ['Date of the will', h.date(d.will_date)]);
                    }
                    if (d.guardianship_type === 'emergency') {
                        basis.push(['Reason for the emergency', d.emergency_reason, { wide: true }]);
                    }
                    out.push({
                        title: 'Suitability and consent', icon: 'bx-check-shield',
                        rows: [
                            ['Marital status', h.label(L.marital, d.guardian_marital_status)],
                            ['Occupation', d.guardian_occupation],
                            ['Lives with the ward', h.yn(d.lives_with_guardian)],
                            ['People in the household', d.household_size],
                            ['Criminal record', h.yn(d.criminal_record)],
                            ['Family consent', h.label(L.consent, d.family_consent)],
                            ...basis,
                            d.criminal_record === 'yes' ? ['Criminal record details', d.criminal_record_details, { wide: true }] : null,
                            ['Family consent notes', d.family_consent_notes, { wide: true }],
                            ['Previous experience', d.previous_experience, { wide: true }],
                            ['Health of the guardian', d.health_status],
                            ['Religious background', d.religious_background, { wide: true }],
                            ['Why the guardian is applying', d.motivation, { wide: true }],
                        ],
                    });

                    const powers = Array.isArray(d.powers_granted) ? d.powers_granted.map(p => h.label(L.powers, p)).join(', ') : '';
                    out.push({
                        title: 'Terms of guardianship', icon: 'bx-shield-quarter',
                        rows: [
                            ['Duration', h.label(L.duration, d.guardianship_duration) + (d.guardianship_duration === 'specific_period' && d.duration_months ? ' (' + d.duration_months + ' months)' : '')],
                            ['Reporting to the Directorate', h.label(L.reporting, d.reporting_frequency)],
                            ['Powers granted', powers, { wide: true }],
                            ['Restrictions', d.restrictions, { wide: true }],
                            ['Ward owns property', h.yn(d.ward_has_property)],
                            ['Property of the ward', d.ward_property_summary, { wide: true }],
                        ],
                    });

                    out.push({
                        title: 'Witnesses', icon: 'bx-id-card',
                        table: {
                            head: ['', 'Name', 'NIN', 'Telephone', 'Address'],
                            rows: [1, 2].map(i => ['Witness ' + i, d['witness' + i + '_name'], d['witness' + i + '_nin'], d['witness' + i + '_phone'], d['witness' + i + '_address']]),
                        },
                    });

                    out.push({
                        title: 'Imam and masjid', icon: 'bx-building-house',
                        rows: [
                            ['Imam / Qadhi', d.imam_name],
                            ['Registration number', d.imam_reg_number],
                            ['Masjid', d.mosque_name],
                            ['Qadhi area', d.qadhi_area],
                        ],
                    });

                    const docs = [
                        doc('Birth certificate', d.birth_certificate_path), doc('Death certificate', d.death_certificate_path),
                        doc('LC1 letter', d.lc1_letter_path), doc('Court order', d.court_order_path), doc('Will', d.will_document_path),
                    ].filter(Boolean);
                    out.push({
                        title: 'Documents', icon: 'bx-folder',
                        html: docs.length ? `<div class="d-flex flex-wrap gap-3">${docs.join('')}</div>` : '<div class="text-muted small">No documents attached.</div>',
                    });

                    return out;
                },
            });
        });
    });
</script>

{{-- Edit opens the full wizard (route guardianship.edit.applications); delete goes to the recycle bin. --}}
@include('layouts.views.guardianship-delete')
