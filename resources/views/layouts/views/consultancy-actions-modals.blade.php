{{-- Consultancy quick-view (eye icon) and delete flow, rendered ONCE per page.
     Include AFTER the loop over requests, never inside it.
     The modal itself is the shared layouts.views.quick-view; this file only says what a consultation shows.
     Reads GET /consultancy/{id}/details. Edit opens the full wizard (route consultancy.edit); delete goes to the recycle bin. --}}

<!-- SweetAlert2 -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.all.min.js"></script>

@include('layouts.views.quick-view')

@php
    $csCanEdit = \App\Services\AccessControl::can('consultancy.edit');
    $csLabels = [
        'status' => \App\Support\FormOptions::consultancyStatusLabels(),
        'type' => \App\Support\FormOptions::consultationTypes(),
        'capacity' => \App\Support\FormOptions::consultationCapacities(),
        'mode' => \App\Support\FormOptions::consultationModes(),
        'urgency' => \App\Support\FormOptions::consultationUrgencies(),
        'referral' => \App\Support\FormOptions::consultationReferrals(),
        'idType' => \App\Support\FormOptions::foreignIdTypes(),
    ];
@endphp

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const L = @json($csLabels);
        const canEdit = @json($csCanEdit);

        document.addEventListener('click', function (e) {
            const btn = e.target.closest('.view-application');
            if (!btn) return;
            const id = btn.dataset.id;

            UmscQV.open({
                url: `/consultancy/${id}/details`,
                title: 'Consultation request',
                record: `/consultancy/${id}`,
                edit: canEdit ? `/consultancy/${id}/edit` : null,
                meta: (d, h) => ({ sub: d.application_id, status: h.label(L.status, d.status) }),
                build: (d, h) => {
                    const file = p => p ? `/storage/${String(p).replace(/^\/+/, '')}` : null;
                    const doc = (name, p) => p
                        ? `<a href="${h.esc(file(p))}" target="_blank" rel="noopener"><i class="bx bx-paperclip"></i> ${h.esc(name)}</a>` : '';
                    const out = [];

                    if (d.status === 'rejected') {
                        out.push({ raw: `<div class="qv-alert danger"><b>Rejected.</b> ${h.esc(d.rejection_reason || 'No reason recorded.')}</div>` });
                    }

                    out.push({
                        title: 'Request', icon: 'bx-file',
                        rows: [
                            ['Reference', d.application_id],
                            ['Status', h.label(L.status, d.status)],
                            ['Submitted', h.datetime(d.created_at)],
                            ['Reviewed', h.datetime(d.reviewed_at)],
                            ['Signed', h.datetime(d.signed_at)],
                            ['Type', h.label(L.type, d.consultation_type) + (d.consultation_type_other ? ' (' + d.consultation_type_other + ')' : '')],
                            ['Urgency', h.label(L.urgency, d.urgency)],
                            ['How they want to be advised', h.label(L.mode, d.consultation_mode)],
                            ['Preferred date', h.date(d.preferred_date)],
                        ],
                    });

                    out.push({
                        title: 'The applicant', icon: 'bx-user',
                        rows: [
                            ['Name', d.applicant_name, { wide: true }],
                            ['Gender', h.label(null, d.applicant_gender)],
                            ['Nationality', d.applicant_country],
                            ['ID number', d.applicant_nin],
                            ['ID document', d.applicant_country && d.applicant_country !== 'UG' ? h.label(L.idType, d.applicant_id_type) + (d.applicant_id_type_other ? ' (' + d.applicant_id_type_other + ')' : '') : ''],
                            ['Telephone', d.applicant_phone],
                            ['Email', d.applicant_email],
                            ['Occupation', d.applicant_occupation],
                            ['Asking', h.label(L.capacity, d.capacity)],
                            d.capacity === 'on_behalf' ? ['Consultation is for', h.join(d.on_behalf_name, d.on_behalf_relationship ? '(' + d.on_behalf_relationship + ')' : ''), { wide: true }] : null,
                            ['Address', h.join(d.applicant_village, d.applicant_parish, d.applicant_sub_county, d.applicant_municipality, d.applicant_district) || d.applicant_address, { wide: true }],
                        ],
                    });

                    out.push({
                        title: 'The matter', icon: 'bx-message-square-detail',
                        rows: [
                            ['Subject', d.subject, { wide: true }],
                            ['Description', d.description, { wide: true }],
                            ['Background', d.background_info, { wide: true }],
                            ['Another party involved', h.yn(d.other_party_involved)],
                            d.other_party_involved === 'yes' ? ['Who is involved', d.other_party_details, { wide: true }] : null,
                            ['Referred by', h.join(h.label(L.referral, d.referral_source), d.referral_detail ? '(' + d.referral_detail + ')' : '')],
                            ['Masjid', d.mosque_name],
                        ],
                    });

                    if (d.islamic_guidance) {
                        out.push({
                            title: 'Guidance', icon: 'bx-book-open',
                            rows: [
                                ['Islamic guidance', d.islamic_guidance, { wide: true }],
                                ['Recommendation', d.recommendation, { wide: true }],
                                ['Conditions', d.conditions, { wide: true }],
                                ['Restrictions', d.restrictions, { wide: true }],
                                ['Qur’an', d.quran_reference],
                                ['Hadith', d.hadith_reference],
                                ['Scholar', d.scholar_reference],
                                ['Follow-up date', h.date(d.follow_up_date)],
                                ['Reviewed by', d.reviewer],
                                ['Signed by', d.signatory],
                            ],
                        });
                    }

                    const docs = [doc('Supporting document', d.attachment_path), doc('ID copy', d.id_document_path)].filter(Boolean);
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

{{-- Edit opens the full wizard (route consultancy.edit); delete goes to the recycle bin. --}}
@include('layouts.views.consultancy-delete')
