/* Divorce form extras (loaded after umsc-form-kit.js):
 *  1. Marriage lookup: find a Nikah record by reference and fill the spouses' details.
 *  2. Suggests "Initiated by" from the type of divorce.
 *  3. Live iddah note: when the wife's waiting period ends, from the divorce date.
 */
(function () {
    'use strict';
    var qs = function (s, r) { return (r || document).querySelector(s); };
    var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };

    document.addEventListener('DOMContentLoaded', function () {
        var root = qs('[data-uf]'); if (!root) return;
        var form = qs('form', root);
        var wiz = function () { return root._wizard; };
        var box = qs('[data-dv-lookup]', root), result = qs('[data-dv-result]', root);

        /* ---------- 1. marriage lookup ---------- */
        function show(kind, icon, html) {
            result.hidden = false;
            result.innerHTML = '<div class="uf-lookup ' + kind + '"><i class="bx ' + icon + '"></i><div>' + html + '</div></div>';
        }
        function find() {
            var input = qs('#nikah_reference', root), ref = (input.value || '').trim().toUpperCase();
            input.value = ref;
            if (ref.length < 8) { show('is-warn', 'bx-error', '<b>Enter the full Nikah reference</b><small>It starts with NK-UMSC and is printed on the Nikah certificate.</small>'); return; }
            var btn = qs('[data-dv-find]', box); btn.disabled = true;
            var url = box.dataset.url + '?reference=' + encodeURIComponent(ref) + (box.dataset.currentId ? '&except=' + box.dataset.currentId : '');
            fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
                .then(function (o) { btn.disabled = false; render(o.j, o.ok); })
                .catch(function () { btn.disabled = false; show('is-bad', 'bx-wifi-off', '<b>Could not reach the server</b><small>Check your connection and try again.</small>'); });
        }
        function render(j, ok) {
            if (!ok || !j || !j.state) { show('is-bad', 'bx-error-circle', '<b>Lookup failed</b><small>' + esc((j && j.message) || 'Try again.') + '</small>'); return; }
            var msg = '<small>' + esc(j.message || '') + '</small>';
            if (j.state === 'not_found') return show('is-bad', 'bx-search-alt', '<b>No Nikah record with this reference</b>' + msg);
            if (j.state === 'not_issued') return show('is-warn', 'bx-time-five', '<b>Marriage found, but no certificate has been issued</b>' + msg);
            if (j.state === 'already_divorced') return show('is-bad', 'bx-block', '<b>A divorce is already registered for this marriage</b>' + msg);
            if (j.state === 'elsewhere') return show('is-warn', 'bx-map-pin', '<b>Marriage found: ' + esc(j.couple) + '</b>' + msg);
            show('', 'bx-check-shield',
                '<b>' + esc(j.couple) + '</b><small>Nikah ' + esc(j.reference) + ' · registered ' + esc(j.registered_on || '') + '</small>' + msg +
                '<button type="button" class="btn btn-sm btn-primary" data-dv-use><i class="bx bx-download"></i> Use these details</button>');
            var use = qs('[data-dv-use]', result);
            if (use) use.addEventListener('click', function () {
                var w = wiz(); if (!w) return;
                w.applyFields(w.fieldsFromRecord(j.fill), 1);
                show('', 'bx-check-circle', '<b>Details filled from the Nikah record</b><small>Review the Husband and Wife steps. Fix anything that has changed since the marriage.</small>');
            });
        }
        if (box) {
            qs('[data-dv-find]', box).addEventListener('click', find);
            qs('#nikah_reference', root).addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); find(); } });
        }

        /* ---------- 2. initiator suggestion ---------- */
        var type = qs('#divorce_type', form), by = qs('#divorce_initiated_by', form);
        var map = { talaq: 'husband', khul: 'wife', mubarat: 'mutual', faskh: 'court' };
        var onType = function () {
            if (!type || !by || by.value || !map[type.value]) return;
            by.value = map[type.value];
            if (window.jQuery && window.jQuery.fn.select2) window.jQuery(by).trigger('change.select2');
            by.dispatchEvent(new Event('change', { bubbles: true }));
        };
        if (type) { type.addEventListener('change', onType); if (window.jQuery) window.jQuery(type).on('select2:select', onType); }

        /* ---------- 3. iddah note ---------- */
        var dd = qs('#divorce_date', form), preg = qs('#wife_pregnant', form), note = qs('[data-iddah-text]', root);
        function iddah() {
            if (!note) return;
            var v = dd && dd.value;
            if (!v) { note.textContent = "Enter the divorce date to see when the wife's iddah ends."; return; }
            if (preg && preg.value === 'yes') { note.textContent = "The wife is pregnant: her iddah lasts until she delivers, so no end date is recorded."; return; }
            var d = new Date(v + 'T00:00:00'); d.setMonth(d.getMonth() + 3);
            var txt = d.toLocaleDateString('en-GB', { day: 'numeric', month: 'long', year: 'numeric' });
            note.textContent = "Three months from the divorce date: the iddah ends on or about " + txt + ". The wife may not remarry before then." +
                (preg && preg.value === 'unknown' ? ' Confirm pregnancy status before the record is finalised.' : '');
        }
        [dd, preg].forEach(function (el) { if (el) { el.addEventListener('change', iddah); el.addEventListener('input', iddah); } });
        if (window.jQuery && preg) window.jQuery(preg).on('select2:select', iddah);
        setTimeout(iddah, 600); setInterval(iddah, 2500);   // also covers draft restore / edit prefill
    });
})();
