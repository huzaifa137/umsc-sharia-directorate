/* Consultancy form extras (loaded after umsc-form-kit.js):
 *  1. "doc" validation rule and the file chip for supporting documents.
 *  2. Consultation-type card picker <-> the hidden consultation_type field (so drafts, edit and review work).
 *  3. Duplicate-request warning (same telephone number, type and subject).
 *  4. A note about urgency and how the applicant wants to be advised.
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
            if (!/\.(pdf|jpe?g|png|docx?)$/i.test(f.name)) return 'Use a PDF, Word, JPG or PNG file.';
            if (f.size > mb * 1048576) return 'The file is larger than ' + mb + ' MB.';
            return '';
        };
    }

    document.addEventListener('DOMContentLoaded', function () {
        var root = qs('[data-uf]'); if (!root) return;
        var form = qs('form', root);
        var wiz = function () { return root._wizard; };
        var cfg = {}; try { cfg = JSON.parse(qs('#cs-config').textContent || '{}'); } catch (e) {}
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

        /* ---------- 2. type picker ---------- */
        var typeInput = get('consultation_type'), cards = qsa('[data-type]', form);
        function cardsFromInput() {
            cards.forEach(function (c) {
                var on = c.dataset.type === typeInput.value;
                c.classList.toggle('is-on', on); c.setAttribute('aria-pressed', on ? 'true' : 'false');
            });
        }
        cards.forEach(function (c) {
            c.addEventListener('click', function () {
                typeInput.value = c.dataset.type;
                cardsFromInput();
                fire(typeInput, 'input'); fire(typeInput, 'change');
                var w = wiz(); if (w) w.validateControl(typeInput, true);
                queueDupe();
            });
        });
        root.addEventListener('uf:filled', function () { cardsFromInput(); queueDupe(); onHandling(); });
        root.addEventListener('uf:cleared', function () { cards.forEach(function (c) { c.classList.remove('is-on'); c.setAttribute('aria-pressed', 'false'); }); }, true);
        setTimeout(cardsFromInput, 300);

        // Review: show the type by name instead of its code.
        root.addEventListener('uf:review', function (e) {
            var names = cfg.types || {};
            qsa('.uf-rev-row', e.detail.body).forEach(function (row) {
                var dd = qs('dd', row), dt = qs('dt', row);
                if (!dt || !dd || dt.textContent.trim() !== 'Type of consultation') return;
                dd.textContent = names[typeInput.value] || typeInput.value;
            });
        });

        /* ---------- notes ---------- */
        function setNote(box, kind, icon, html) {
            if (!html) { box.hidden = true; box.innerHTML = ''; return; }
            box.hidden = false;
            box.innerHTML = '<div class="cs-note ' + kind + '"><i class="bx ' + icon + '"></i><div>' + html + '</div></div>';
        }

        /* ---------- 3. duplicate request ---------- */
        var dupeBox = qs('[data-cs-dupe]', root), subject = get('subject'), phone = get('applicant_phone'), dupeTimer = null, dupeSeq = 0;
        function checkDupe() {
            if (!subject || !phone || !cfg.duplicateUrl) return;
            var s = subject.value.trim(), p = phone.value.trim(), t = typeInput.value;
            if (s.length < 5 || !/^\+\d{6,15}$/.test(p) || !t) { setNote(dupeBox); return; }
            var seq = ++dupeSeq;
            var url = cfg.duplicateUrl + '?phone=' + encodeURIComponent(p) + '&type=' + encodeURIComponent(t) + '&subject=' + encodeURIComponent(s) + (cfg.currentId ? '&except=' + cfg.currentId : '');
            fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (j) {
                    if (seq !== dupeSeq) return;
                    if (j && j.state === 'duplicate') setNote(dupeBox, 'is-bad', 'bx-block', '<b>This request may already exist</b><small>' + esc(j.message) + '</small>');
                    else setNote(dupeBox);
                })
                .catch(function () { /* the server repeats the check on submit */ });
        }
        function queueDupe() { clearTimeout(dupeTimer); dupeTimer = setTimeout(checkDupe, 500); }
        [subject, phone].forEach(function (el) { if (el) { el.addEventListener('input', queueDupe); el.addEventListener('change', queueDupe); } });

        /* ---------- 4. urgency and mode ---------- */
        var handling = qs('[data-cs-note]', root);
        function onHandling() {
            var u = val('urgency'), m = val('consultation_mode');
            if (u === 'emergency' && m === 'written') {
                setNote(handling, 'is-bad', 'bx-error-circle', '<b>An emergency needs a conversation</b><small>Choose a call, a video call or a meeting, so the Sheikh can speak to the applicant today.</small>');
            } else if (u === 'emergency') {
                setNote(handling, 'is-warn', 'bx-alarm-exclamation', '<b>Emergency</b><small>The request will be marked urgent for the reviewer. Please also telephone the Directorate so it is seen today.</small>');
            } else if (u === 'urgent') {
                setNote(handling, 'is-warn', 'bx-time-five', '<b>Urgent</b><small>The request will be flagged for a reply within the next few days.</small>');
            } else { setNote(handling); }
        }
        ['urgency', 'consultation_mode'].forEach(function (id) {
            var el = get(id); if (!el) return;
            el.addEventListener('change', onHandling);
            if (window.jQuery) window.jQuery(el).on('select2:select', onHandling);
        });
        setTimeout(function () { onHandling(); queueDupe(); }, 700);
    });
})();
