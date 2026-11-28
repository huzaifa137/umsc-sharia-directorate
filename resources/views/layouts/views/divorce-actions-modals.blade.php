{{-- Divorce quick-view (eye icon) and delete flow, rendered ONCE per page.
     Include AFTER the loop over applications, never inside it.
     The modal itself is the shared layouts.views.quick-view; this file only says what a divorce record shows. --}}

<!-- SweetAlert2 -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.all.min.js"></script>

@include('layouts.views.quick-view')

@php
    $dvCanEdit = \App\Services\AccessControl::can('divorce.edit');
    $dvLabels = [
        'type' => \App\Support\FormOptions::divorceTypes(),
        'initiator' => \App\Support\FormOptions::divorceInitiators(),
        'talaq' => \App\Support\FormOptions::talaqCounts(),
        'faskh' => \App\Support\FormOptions::faskhGrounds(),
        'mahr' => \App\Support\FormOptions::mahrStatus(),
        'pregnancy' => \App\Support\FormOptions::pregnancyStatus(),
        'status' => \App\Support\FormOptions::divorceStatusLabels(),
    ];
@endphp

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const L = @json($dvLabels);
        const canEdit = @json($dvCanEdit);

        document.addEventListener('click', function (e) {
            const btn = e.target.closest('.view-application');
            if (!btn) return;
            const id = btn.dataset.id;

            UmscQV.open({
                url: `/divorce/${id}/details`,
                title: 'Divorce application',
                record: `/records/divorce/${id}`,
                edit: canEdit ? `/divorce/${id}/edit` : null,
                meta: (d, h) => ({
                    sub: d.application_id,
                    status: h.label(L.status, d.status === 'submitted' ? 'pending' : d.status),
                }),
                build: (d, h) => {
                    const photo = p => p ? `/storage/${String(p).replace(/^\/+/, '')}` : null;
                    const address = p => h.join(d[p + '_village'], d[p + '_parish'], d[p + '_sub_county'], d[p + '_municipality'], d[p + '_district']);
                    const person = (p, titleText, icon) => ({
                        title: titleText, icon, photo: photo(d[p + '_photo_path']),
                        rows: [
                            ['Name', h.words(d[p + '_given_name'], d[p + '_surname']), { wide: true }],
                            ['National ID (NIN)', d[p + '_nin']],
                            ['ID document', d[p + '_country'] && d[p + '_country'] !== 'UG' ? h.label(null, d[p + '_id_type']) + (d[p + '_id_type_other'] ? ' (' + d[p + '_id_type_other'] + ')' : '') : ''],
                            ['Nationality', d[p + '_country']],
                            ['Telephone', d[p + '_phone']],
                            ['Email', d[p + '_email']],
                            ['Tribe', d[p + '_tribe']],
                            ['Plot number', d[p + '_plot_number']],
                            ['Address', address(p), { wide: true }],
                        ],
                    });

                    const out = [];

                    if (d.status === 'rejected' || d.status === 'cancelled') {
                        out.push({ raw: `<div class="qv-alert danger"><b>Rejected.</b> ${h.esc(d.rejection_reason || 'No reason recorded.')}</div>` });
                    }

                    out.push({
                        title: 'Application', icon: 'bx-file',
                        rows: [
                            ['Reference', d.application_id],
                            ['Status', h.label(L.status, d.status === 'submitted' ? 'pending' : d.status)],
                            ['Submitted', h.datetime(d.created_at)],
                            ['Finalised', h.datetime(d.approved_at)],
                            ['Linked Nikah record', d.nikah_reference],
                            ['Date of the marriage', h.date(d.marriage_date)],
                        ],
                    });

                    out.push({ people: [person('groom', 'Husband', 'bx-male'), person('bride', 'Wife', 'bx-female')] });

                    const talaq = d.divorce_type === 'talaq' && d.talaq_count ? ' (' + h.label(L.talaq, d.talaq_count) + ')' : '';
                    out.push({
                        title: 'The divorce', icon: 'bx-unlink',
                        rows: [
                            ['Type', h.label(L.type, d.divorce_type) + talaq],
                            ['Date of the divorce', h.date(d.divorce_date)],
                            ['Initiated by', h.label(L.initiator, d.divorce_initiated_by)],
                            ['Place', d.divorce_place],
                            d.divorce_type === 'khul' ? ['Khul\' compensation', h.money(d.khul_compensation)] : null,
                            d.divorce_type === 'faskh' ? ['Ground for dissolution', h.label(L.faskh, d.faskh_ground)] : null,
                            ['Reason', d.divorce_reason, { wide: true }],
                        ],
                    });

                    out.push({
                        title: 'Reconciliation and iddah', icon: 'bx-heart',
                        rows: [
                            ['Reconciliation attempted', h.yn(d.reconciliation_attempted)],
                            ['Wife pregnant', h.label(L.pregnancy, d.wife_pregnant)],
                            ['Iddah ends', h.date(d.iddah_end_date)],
                            ['Reconciliation details', d.reconciliation_details, { wide: true }],
                        ],
                    });

                    out.push({
                        title: 'Children and mahr', icon: 'bx-child',
                        rows: [
                            ['Children involved', h.yn(d.children_involved)],
                            ['Number of children', d.children_involved && h.yn(d.children_involved) === 'Yes' ? d.num_children : ''],
                            ['Custody arrangement', d.custody_arrangement],
                            ['Mahr status', h.label(L.mahr, d.mahr_status)],
                            ['Maintenance for the children', d.child_maintenance, { wide: true }],
                            ['Mahr notes', d.mahr_notes, { wide: true }],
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
                        title: 'Imam and masjid', icon: 'bx-building-house',
                        rows: [
                            ['Imam / Qadhi', d.imam_name],
                            ['Registration number', d.imam_reg],
                            ['Masjid', d.mosque_name],
                            ['Qadhi area', d.qadhi_area],
                        ],
                    });

                    return out;
                },
            });
        });
    });
</script>

{{-- Edit opens the full wizard (route divorce.edit.applications); delete goes to the recycle bin. --}}
@include('layouts.views.divorce-delete')
