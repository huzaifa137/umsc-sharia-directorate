window.UMSC_T = window.UMSC_T || function (s) { return s; };
/* Certificates dashboard: row selection, bulk print and quick edit.
   Markup and settings come from admin/certificates.blade.php (data-* on #certs-root). */
(function () {
    'use strict';
    var root = document.getElementById('certs-root');
    if (!root) return;

    var cfg = {
        type: root.dataset.type,
        bulkUrl: root.dataset.bulkUrl,
        bulkLimit: parseInt(root.dataset.bulkLimit, 10) || 100,
        updateUrl: root.dataset.updateUrl,   // contains __ID__
        labels: {}
    };
    try { cfg.labels = JSON.parse(root.dataset.labels || '{}'); } catch (e) {}
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

    function $(sel, ctx) { return (ctx || document).querySelector(sel); }
    function $$(sel, ctx) { return Array.prototype.slice.call((ctx || document).querySelectorAll(sel)); }
    function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function notify(icon, text) {
        if (window.UMSC && typeof window.UMSC.toast === 'function') { window.UMSC.toast(icon, text); return; }
        if (window.Swal) { window.Swal.fire({ toast: true, position: 'top-end', icon: icon, title: text, showConfirmButton: false, timer: 2600 }); }
    }

    /* ---------- place suggestions (same endpoints as the rest of the admin) ---------- */
    function fillList(url, listId) {
        if (!url) return;
        fetch(url, { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.ok ? r.json() : []; })
            .then(function (list) {
                if (!Array.isArray(list)) return;
                $('#' + listId).innerHTML = list.map(function (x) { return '<option value="' + esc(x) + '">'; }).join('');
            })
            .catch(function () { /* suggestions are a convenience, the boxes still work without them */ });
    }
    fillList(root.dataset.regionsUrl, 'certRegionList');
    fillList(root.dataset.districtsUrl, 'certDistrictList');

    /* ---------- selection + bulk print ---------- */
    var selectAll = $('#selectAllCerts');
    var bar = $('#ct-selbar');
    var printBtns = [$('#ct-print-hero'), $('#ct-print-bar')].filter(Boolean);

    function boxes() { return $$('.certRowCheckbox', root); }
    function checked() { return boxes().filter(function (b) { return b.checked; }); }

    function refresh() {
        var all = boxes(), on = checked(), n = on.length;
        $$('[data-selected-count]', root).forEach(function (el) { el.textContent = n; });
        printBtns.forEach(function (b) { b.disabled = n === 0; });
        if (bar) bar.hidden = n === 0;
        if (selectAll) {
            selectAll.checked = all.length > 0 && n === all.length;
            selectAll.indeterminate = n > 0 && n < all.length;
        }
        all.forEach(function (b) { var tr = b.closest('tr'); if (tr) tr.classList.toggle('is-selected', b.checked); });
    }

    if (selectAll) selectAll.addEventListener('change', function () {
        boxes().forEach(function (b) { b.checked = selectAll.checked; });
        refresh();
    });
    root.addEventListener('change', function (e) { if (e.target.classList.contains('certRowCheckbox')) refresh(); });

    var clear = $('#ct-clear-sel');
    if (clear) clear.addEventListener('click', function () { boxes().forEach(function (b) { b.checked = false; }); refresh(); });

    function printSelected() {
        var ids = checked().map(function (b) { return b.value; });
        if (!ids.length) return;
        if (ids.length > cfg.bulkLimit) {
            if (window.Swal) window.Swal.fire(UMSC_T('Too many selected'), 'Select at most ' + cfg.bulkLimit + ' certificates per print.', 'info');
            return;
        }
        if (!window.UMSCDocView) { if (window.Swal) window.Swal.fire(UMSC_T('Not ready'), 'Please reload the page and try again.', 'info'); return; }
        // opens over this page: no new tab, no pop-up blocker
        window.UMSCDocView.open(cfg.bulkUrl + '?type=' + encodeURIComponent(cfg.type) + '&ids=' + ids.join(','), { title: 'Bulk print: ' + ids.length + ' certificate(s)', print: false });
    }
    printBtns.forEach(function (b) { b.addEventListener('click', printSelected); });
    refresh();

    /* ---------- quick edit ---------- */
    var modalEl = $('#quickEditModal');
    if (!modalEl || !window.bootstrap) return;
    var modal = new window.bootstrap.Modal(modalEl);
    var box = $('#quickEditFieldsContainer');
    var errBox = $('#quickEditError');
    var saveBtn = $('#saveQuickEditBtn');
    var current = null;   // the edit button of the row being corrected

    function showError(msg) { errBox.textContent = msg; errBox.hidden = !msg; }

    root.addEventListener('click', function (e) {
        var btn = e.target.closest('.quickEditBtn');
        if (!btn) return;

        var fields = [], values = {};
        try { fields = JSON.parse(btn.dataset.fields || '[]'); values = JSON.parse(btn.dataset.values || '{}'); } catch (x) {}
        current = btn;
        $('#quickEditRef').textContent = '#' + btn.dataset.ref;
        box.innerHTML = fields.map(function (f) {
            return '<div class="mb-3"><label class="form-label" for="qe_' + esc(f) + '">' + esc(cfg.labels[f] || f) + '</label>' +
                '<input type="text" class="form-control quickEditInput" id="qe_' + esc(f) + '" data-field="' + esc(f) + '" maxlength="150" ' +
                'value="' + esc(values[f] == null ? '' : values[f]) + '"></div>';
        }).join('');
        showError('');
        modal.show();
    });

    modalEl.addEventListener('shown.bs.modal', function () { var first = $('.quickEditInput', box); if (first) first.focus(); });

    function save() {
        if (!current) return;
        var payload = {};
        $$('.quickEditInput', box).forEach(function (i) { payload[i.dataset.field] = i.value.trim(); });

        showError('');
        saveBtn.disabled = true;
        saveBtn.textContent = UMSC_T('Saving...');

        // One request for all the boxes: either everything is saved or nothing is.
        fetch(cfg.updateUrl.replace('__ID__', encodeURIComponent(current.dataset.id)), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ fields: payload })
        })
            .then(function (res) {
                return res.json().catch(function () { return {}; }).then(function (data) {
                    if (!res.ok) {
                        var first = data.errors ? Object.values(data.errors)[0][0] : null;
                        throw new Error(first || data.message || ('Could not save (' + res.status + ').'));
                    }
                    return data;
                });
            })
            .then(function (data) {
                if (data.values) current.dataset.values = JSON.stringify(data.values);   // next edit starts from what is saved
                modal.hide();
                notify('success', data.message || 'Saved.');
            })
            .catch(function (err) { showError(err.message || 'Something went wrong. Please try again.'); })
            .then(function () { saveBtn.disabled = false; saveBtn.textContent = UMSC_T('Save changes'); });
    }
    saveBtn.addEventListener('click', save);
    box.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); save(); } });
})();
