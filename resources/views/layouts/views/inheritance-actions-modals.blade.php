{{-- Inheritance quick-view (eye icon) and delete flow, rendered ONCE per page.
     Include AFTER the loop over applications, never inside it.
     Reads GET /inheritance/{id}/details (InheritanceController@details), which also returns the settlement.
     Edit opens the full wizard (route inheritance.edit.applications); delete goes to the recycle bin. --}}

<!-- SweetAlert2 -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.all.min.js"></script>

@include('layouts.views.quick-view')

@php
    $ihCanEdit = \App\Services\AccessControl::can('inheritance.edit');
    $ihLabels = [
        'status' => \App\Support\FormOptions::inheritanceStatusLabels(),
        'marital' => \App\Support\FormOptions::maritalStatuses(),
        'applicant' => \App\Support\FormOptions::applicantRelationships(),
        'property' => \App\Support\FormOptions::propertyTypes(),
        'heir' => \App\Support\FormOptions::heirRelationships(),
        'court' => \App\Support\FormOptions::courtOrders(),
    ];
@endphp

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const L = @json($ihLabels);
        const canEdit = @json($ihCanEdit);

        // Head-count columns of the heirs row, in the order a clerk reads them.
        const COUNTS = [
            ['spouse_count', 'Surviving spouses'], ['sons_count', 'Sons'], ['daughters_count', 'Daughters'],
            ['grandsons_count', 'Grandsons (through a son)'], ['granddaughters_count', 'Granddaughters (through a son)'],
            ['full_brothers', 'Full brothers'], ['full_sisters', 'Full sisters'],
            ['paternal_brothers', 'Paternal brothers'], ['paternal_sisters', 'Paternal sisters'],
            ['uterine_brothers', 'Maternal brothers'], ['uterine_sisters', 'Maternal sisters'],
        ];
        const FLAGS = [
            ['father_alive', 'Father alive'], ['mother_alive', 'Mother alive'],
            ['paternal_grandfather_alive', 'Paternal grandfather alive'], ['paternal_grandmother_alive', 'Paternal grandmother alive'],
            ['maternal_grandmother_alive', 'Maternal grandmother alive'], ['pregnant_heir', 'Pregnant heir'], ['minor_heirs', 'Minor heirs'],
        ];
        const DOCS = [
            ['death_certificate_path', 'Death certificate'], ['will_document_path', 'Will'],
            ['family_tree_path', 'Family tree'], ['lc1_letter_path', 'LC1 letter'],
        ];

        document.addEventListener('click', function (e) {
            const btn = e.target.closest('.view-application');
            if (!btn) return;
            const id = btn.dataset.id;

            UmscQV.open({
                url: `/inheritance/${id}/details`,
                title: 'Estate application',
                record: `/records/inheritance/${id}`,
                edit: canEdit ? `/inheritance/${id}/edit` : null,
                meta: (d, h) => ({ sub: d.application_id, status: d.status_label || h.label(L.status, d.status) }),
                build: (d, h) => {
                    const s = d.settlement || {};
                    const est = s.estate || {};
                    const fa = s.faraid || {};
                    const heirs = d.heirs || {};
                    const out = [];

                    if (d.status === 'rejected') {
                        out.push({ raw: `<div class="qv-alert danger"><b>Rejected.</b> ${h.esc(d.rejection_reason || 'No reason recorded.')}</div>` });
                    }
                    (s.warnings || []).forEach(w => out.push({ raw: `<div class="qv-alert ${h.esc(w.level)}">${h.esc(w.text)}</div>` }));

                    // Headline figures
                    out.push({
                        raw: `<div class="qv-stats">
                            <div class="qv-stat"><small>Gross estate</small><b>${h.esc(h.money(est.gross ?? d.total_estate_value) || 'UGX 0')}</b></div>
                            <div class="qv-stat"><small>Liabilities</small><b>${h.esc(h.money(est.liabilities) || 'UGX 0')}</b></div>
                            <div class="qv-stat"><small>Bequest (will)</small><b>${h.esc(h.money(est.will_applied) || 'UGX 0')}</b></div>
                            <div class="qv-stat"><small>For the heirs</small><b>${h.esc(h.money(est.distributable) || 'UGX 0')}</b></div>
                        </div>`,
                    });

                    out.push({
                        title: 'The deceased', icon: 'bx-user-x',
                        rows: [
                            ['Full name', d.deceased_name, { wide: true }],
                            ['Gender', h.label(null, d.gender)],
                            ['National ID / ID document', d.deceased_nin],
                            ['Nationality', d.deceased_country],
                            ['Date of birth', h.date(d.date_of_birth)],
                            ['Tribe', d.tribe],
                            ['Marital status', h.label(L.marital, d.marital_status)],
                            ['Occupation', d.occupation],
                            ['Date of death', h.date(d.date_of_death)],
                            ['Place of death', d.place_of_death],
                            ['Cause of death', d.cause_of_death],
                            ['Death certificate no.', d.death_certificate_number],
                            ['Burial', h.join(d.burial_place, h.date(d.burial_date))],
                            ['Last residence', h.join(d.residence_village, d.residence_parish, d.residence_sub_county, d.residence_municipality, d.residence_district) || d.last_residence, { wide: true }],
                        ],
                    });

                    out.push({
                        title: 'Marriage and applicant', icon: 'bx-link',
                        rows: [
                            ['Nikah reference', d.nikah_reference],
                            ['Surviving spouse', heirs.spouse_name],
                            ['Applicant', d.applicant_name],
                            ['Relationship to the deceased', h.label(L.applicant, d.relationship)],
                            ['Applicant NIN', d.applicant_nin],
                            ['Telephone', d.applicant_phone],
                            ['Email', d.applicant_email],
                            ['Address', d.applicant_address],
                        ],
                    });

                    const props = d.properties || [];
                    out.push({
                        title: 'Assets of the estate', icon: 'bx-building-house',
                        table: {
                            head: ['Type', 'Description', 'Location', 'Reference', 'Share', 'Value (UGX)', ''],
                            right: [4, 5],
                            empty: 'No assets recorded.',
                            rows: props.map(p => [
                                h.label(L.property, p.type), p.description, p.location, p.reference,
                                (p.ownership_percent ?? 100) + '%', h.num(p.value),
                                p.is_disputed ? { __html: h.badge('Disputed', 'no') } : '',
                            ]),
                        },
                    });

                    out.push({
                        title: 'Estate waterfall', icon: 'bx-calculator',
                        table: {
                            head: ['Step', 'UGX'], right: [1],
                            rows: [
                                ['Assets (share owned)', h.num(est.assets)],
                                ['Owed to the estate', h.num(est.receivables)],
                                [{ __html: '<b>Gross estate</b>' }, { __html: '<b>' + h.num(est.gross) + '</b>' }],
                                ['Funeral expenses', h.num(est.funeral)],
                                ['Debts', h.num(est.debts)],
                                ['Unpaid zakat', h.num(est.zakat)],
                                ['Other liabilities', h.num(est.other)],
                                [{ __html: '<b>After liabilities</b>' }, { __html: '<b>' + h.num(est.after_liabilities) + '</b>' }],
                                ['Will (capped at one third)', h.num(est.will_applied)],
                                [{ __html: '<b>Distributable to the heirs</b>' }, { __html: '<b>' + h.num(est.distributable) + '</b>' }],
                            ],
                        },
                    });

                    out.push({
                        title: 'Will, court and disputes', icon: 'bx-gavel',
                        rows: [
                            ['Has a will', h.yn(d.has_will)],
                            ['Left by the will', d.has_will === 'yes' ? h.money(d.will_value) : ''],
                            ['Will beneficiary', d.will_beneficiary],
                            ['Court involvement', h.label(L.court, d.court_order)],
                            ['Court reference', d.court_reference],
                            ['Estate in dispute', h.yn(d.dispute_status)],
                            ['Will notes', d.will_notes, { wide: true }],
                            ['Dispute notes', d.dispute_notes, { wide: true }],
                        ],
                    });

                    out.push({
                        title: 'Heirs recorded', icon: 'bx-group',
                        rows: [
                            ...COUNTS.map(([k, label]) => Number(heirs[k] || 0) > 0 ? [label, String(heirs[k])] : null),
                            ...FLAGS.map(([k, label]) => heirs[k] ? [label, h.yn(heirs[k])] : null),
                            ['Father', heirs.father_name],
                            ['Mother', heirs.mother_name],
                            ['Notes', heirs.heirs_notes, { wide: true }],
                        ],
                    });

                    out.push({
                        title: 'Named heirs', icon: 'bx-id-card',
                        table: {
                            head: ['Name', 'Relationship', 'Born', 'NIN', 'Telephone', 'Guardian', 'Notes'],
                            empty: 'No individual heirs were named.',
                            rows: (d.members || []).map(m => [m.full_name, h.label(L.heir, m.relationship), h.date(m.date_of_birth), m.nin, m.phone, m.guardian_name, m.notes]),
                        },
                    });

                    // Fara'id shares worked out from the head-count
                    const shares = fa.shares || [];
                    if (shares.length) {
                        out.push({
                            title: 'Fara\'id shares (worked out from the heirs above)', icon: 'bx-pie-chart-alt-2',
                            table: {
                                head: ['Heir', 'Basis', 'Share', '%', 'UGX'], right: [3, 4],
                                rows: shares.map(x => [
                                    x.label + (x.count > 1 ? ' (' + x.count + ')' : ''), x.basis, x.fraction,
                                    Number(x.percent).toFixed(2), x.amount !== undefined ? h.num(x.amount) : '',
                                ]),
                            },
                        });
                    }
                    const notes = [...(fa.notes || []), ...((fa.excluded || []).map(x => x.label + ': ' + x.reason))];
                    if (notes.length) {
                        out.push({ raw: notes.map(n => `<div class="qv-alert info">${h.esc(n)}</div>`).join('') });
                    }
                    if (s.disclaimer) {
                        out.push({ raw: `<div class="small text-muted px-1 mb-3">${h.esc(s.disclaimer)}</div>` });
                    }

                    const v = d.verification || {};
                    out.push({
                        title: 'Imam and masjid', icon: 'bx-building-house',
                        rows: [['Imam / Qadhi', v.imam_name], ['Registration number', v.imam_reg_number], ['Masjid', v.mosque_name], ['Verified on', h.date(v.verification_date)]],
                    });

                    const docs = DOCS.filter(([k]) => d[k]).map(([k, label]) =>
                        `<a class="qv-doc" data-docview="file" data-docview-title="${h.esc(label)}" href="/storage/${encodeURI(String(d[k]).replace(/^\/+/, ''))}"><i class="bx bx-file"></i>${h.esc(label)}</a>`).join('');
                    out.push({
                        title: 'Documents', icon: 'bx-paperclip',
                        html: docs || '<div class="text-muted small">No documents uploaded.</div>',
                    });

                    return out;
                },
            });
        });
    });
</script>

@include('layouts.views.inheritance-delete')
