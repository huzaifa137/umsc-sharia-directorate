window.UMSC_T = window.UMSC_T || function (s) { return s; };
/* Guardianship form extras (loaded after umsc-form-kit.js):
 *  1. "doc" validation rule and the file chip for supporting documents.
 *  2. Powers checklist: checkboxes <-> the hidden powers_csv field (so drafts, edit and review work).
 *  3. Ward age note, duplicate-ward warning, "until 18" / fixed-period end date note.
 *  4. Small helpers: an orphan's father is deceased; health notes become required for special needs / incapacity.
 */
(function () {
    'use strict';
    var qs = function (s, r) { return (r || document).querySelector(s); };
    var qsa = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
    var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };

    /* ---------- 1. validation rule for documents ---------- */
    var R = window.UMSCFormRules = window.UMSCFormRules || {};
    if (!R.doc) {
        R.doc = function (el) {
            var f = el.files && el.files[0]; if (!f) return '';
            var box = el.closest('[data-doc]'), mb = parseFloat((box && box.dataset.maxMb) || '5');
            if (!/^(application\/pdf|image\/jpeg|image\/png)$/.test(f.type) && !/\.(pdf|jpe?g|png)$/i.test(f.name)) return 'Use a PDF, JPG or PNG file.';
            if (f.size > mb * 1048576) return 'The file is larger than ' + mb + ' MB.';
            return '';
        };
    }

    function ageOn(iso) {
        var d = new Date(iso + 'T00:00:00'), n = new Date();
        if (isNaN(d)) return null;
        var a = n.getFullYear() - d.getFullYear();
        if (n < new Date(n.getFullYear(), d.getMonth(), d.getDate())) a--;
        return a;
    }
    function fmt(d) { return d.toLocaleDateString('en-GB', { day: 'numeric', month: 'long', year: 'numeric' }); }

    document.addEventListener('DOMContentLoaded', function () {
        var root = qs('[data-uf]'); if (!root) return;
        var form = qs('form', root);
        var wiz = function () { return root._wizard; };
        var cfg = {}; try { cfg = JSON.parse(qs('#gd-config').textContent || '{}'); } catch (e) {}
        var $j = window.jQuery;
        var get = function (id) { return qs('#' + id, form); };
        var val = function (id) { var el = get(id); return el && !el.disabled ? el.value : ''; };
        var fire = function (el, t) { el.dispatchEvent(new Event(t, { bubbles: true })); };

        /* ---------- document chips ---------- */
        form.addEventListener('change', function (e) {
            var t = e.target;
            if (!t.matches || !t.matches('[data-doc] input[type=file]')) return;
            var box = t.closest('[data-doc]'), chip = qs('[data-doc-chip]', box), f = t.files && t.files[0];
            if (!f) { chip.hidden = true; return; }
            qs('[data-doc-name]', chip).textContent = f.name;
            qs('[data-doc-size]', chip).textContent = (f.size / 1048576).toFixed(2) + ' MB';
            chip.hidden = false;
        });

        /* ---------- 2. powers checklist ---------- */
        var csv = get('powers_csv'), boxes = qsa('[data-power]', form);
        function csvFromBoxes() {
            return boxes.filter(function (b) { return b.checked; }).map(function (b) { return b.value; }).join(',');
        }
        function boxesFromCsv() {
            var chosen = (csv.value || '').split(',').map(function (s) { return s.trim(); }).filter(Boolean);
            boxes.forEach(function (b) { b.checked = chosen.indexOf(b.value) !== -1; });
        }
        boxes.forEach(function (b) {
            b.addEventListener('change', function () {
                csv.value = csvFromBoxes();
                fire(csv, 'input'); fire(csv, 'change');
                var w = wiz(); if (w) w.validateControl(csv, true);
            });
        });
        root.addEventListener('uf:filled', boxesFromCsv);
        root.addEventListener('uf:cleared', function () { boxes.forEach(function (b) { b.checked = false; }); }, true);
        setTimeout(boxesFromCsv, 300);

        // Review: show the powers by name instead of their codes.
        root.addEventListener('uf:review', function (e) {
            var names = cfg.powers || {};
            qsa('.uf-rev-row', e.detail.body).forEach(function (row) {
                var dt = qs('dt', row), dd = qs('dd', row);
                if (!dt || !dd || dt.textContent.trim() !== 'Powers granted' || !csv.value) return;
                dd.textContent = csv.value.split(',').map(function (k) { return names[k] || k; }).join(', ');
            });
        });

        /* ---------- 3a. ward age note ---------- */
        var wardDob = get('ward_dob'), type = get('guardianship_type'), note = qs('[data-gd-age]', root);
        function setNote(box, kind, icon, html) {
            if (!html) { box.hidden = true; box.innerHTML = ''; return; }
            box.hidden = false;
            box.innerHTML = '<div class="gd-note ' + kind + '"><i class="bx ' + icon + '"></i><div>' + html + '</div></div>';
        }
        function wardAge() {
            if (!wardDob || !wardDob.value) { setNote(note); return; }
            var a = ageOn(wardDob.value); if (a === null) return;
            var t = val('guardianship_type');
            if (a >= 18 && t && t !== 'incapacitated') {
                setNote(note, 'is-bad', 'bx-error-circle', '<b>The ward is ' + a + ' years old</b><small>Only an incapacitated person can be placed under guardianship after 18. Change the type of guardianship, or check the date of birth.</small>');
            } else {
                setNote(note, '', 'bx-child', '<b>' + a + ' years old</b>' + (a < 18 ? '<small>Comes of age on ' + fmt(new Date(new Date(wardDob.value + 'T00:00:00').setFullYear(new Date(wardDob.value + 'T00:00:00').getFullYear() + 18))) + '.</small>' : ''));
            }
        }

        /* ---------- 3b. duplicate ward ---------- */
        var dupeBox = qs('[data-gd-dupe]', root), name = get('ward_name'), dupeTimer = null, dupeSeq = 0;
        function checkDupe() {
            if (!name || !wardDob || !cfg.duplicateUrl) return;
            var n = name.value.trim(), d = wardDob.value;
            if (n.length < 3 || !/^\d{4}-\d{2}-\d{2}$/.test(d)) { setNote(dupeBox); return; }
            var seq = ++dupeSeq;
            var url = cfg.duplicateUrl + '?ward_name=' + encodeURIComponent(n) + '&ward_dob=' + encodeURIComponent(d) + (cfg.currentId ? '&except=' + cfg.currentId : '');
            fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (j) {
                    if (seq !== dupeSeq) return;
                    if (j && j.state === 'duplicate') setNote(dupeBox, 'is-bad', 'bx-block', '<b>This ward is already registered</b><small>' + esc(j.message) + '</small>');
                    else setNote(dupeBox);
                })
                .catch(function () { /* the server repeats the check on submit */ });
        }
        function queueDupe() { clearTimeout(dupeTimer); dupeTimer = setTimeout(checkDupe, 500); }

        /* ---------- 3c. end of the guardianship ---------- */
        var expiry = qs('[data-gd-expiry]', root), expiryText = qs('[data-gd-expiry-text]', root);
        function expiryNote() {
            if (!expiry) return;
            var dur = val('guardianship_duration'), text = '';
            if (dur === 'until_majority' && wardDob && wardDob.value) {
                var d = new Date(wardDob.value + 'T00:00:00'); d.setFullYear(d.getFullYear() + 18);
                text = 'Ends when the ward turns 18, on ' + fmt(d) + '.';
            } else if (dur === 'specific_period') {
                var m = parseInt(val('duration_months'), 10);
                text = m > 0 ? 'Runs for ' + m + ' month' + (m === 1 ? '' : 's') + ' from the day it is approved.' : UMSC_T('Enter the number of months.');
            } else if (dur === 'indefinite') {
                text = 'No end date. The Directorate reviews it through the reports the guardian files.';
            }
            expiry.hidden = !text; if (expiryText) expiryText.textContent = text;
        }

        /* ---------- 4. small helpers ---------- */
        function setSelect(el, v) {
            if (!el || el.disabled) return;
            el.value = v;
            if ($j && $j.fn && $j.fn.select2) $j(el).trigger('change.select2');
            fire(el, 'change');
        }
        function onType() {
            var w = wiz();
            if (val('ward_type') === 'orphan' && !val('father_status')) setSelect(get('father_status'), 'deceased');
            var health = get('health_conditions');
            if (health) {
                health.required = val('ward_type') === 'special_needs' || val('guardianship_type') === 'incapacitated';
                if (w) w.refreshAllRequired();
            }
            wardAge(); expiryNote();
        }

        [name, wardDob].forEach(function (el) { if (el) { el.addEventListener('input', queueDupe); el.addEventListener('change', queueDupe); } });
        if (wardDob) { wardDob.addEventListener('input', function () { wardAge(); expiryNote(); }); wardDob.addEventListener('change', function () { wardAge(); expiryNote(); }); }
        ['guardianship_type', 'ward_type', 'guardianship_duration'].forEach(function (id) {
            var el = get(id); if (!el) return;
            el.addEventListener('change', onType);
            if ($j) $j(el).on('select2:select', onType);
        });
        var months = get('duration_months'); if (months) months.addEventListener('input', expiryNote);

        root.addEventListener('uf:filled', function () { onType(); queueDupe(); });
        setTimeout(function () { onType(); queueDupe(); }, 700);
    });
})();
