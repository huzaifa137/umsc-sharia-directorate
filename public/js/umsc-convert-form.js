window.UMSC_T = window.UMSC_T || function (s) { return s; };
/* Converts form extras (loaded after umsc-form-kit.js):
 *  1. Validation rules: agree (the declaration must be "Yes") and doc (signed page: PDF or photo).
 *  2. Age from the date of birth, with a note on the first step.
 *  3. A convert under 18 needs a parent's or guardian's consent: the consent section on the
 *     Home & family step appears (and becomes required) only then. The server checks the same rule.
 *  4. Document chips for the signed declaration.
 */
(function () {
    'use strict';

    var ADULT_AGE = 18;
    var qs = function (s, r) { return (r || document).querySelector(s); };
    var qsa = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

    /* ---------- 1. validation rules ---------- */

    var R = window.UMSCFormRules = window.UMSCFormRules || {};

    R.agree = R.agree || function (el, v) {
        return v === 'Yes' ? '' : UMSC_T('The convert must confirm that they are entering Islam of their own free will.');
    };

    // Shared with the Inheritance form: if that script is not loaded on this page, define it here.
    R.doc = R.doc || function (el) {
        var f = el.files && el.files[0]; if (!f) return '';
        var box = el.closest('[data-doc]'), mb = parseFloat((box && box.dataset.maxMb) || '5');
        if (!/^(application\/pdf|image\/jpeg|image\/png)$/.test(f.type) && !/\.(pdf|jpe?g|png)$/i.test(f.name)) return 'Use a PDF, JPG or PNG file.';
        if (f.size > mb * 1048576) return 'The file is larger than ' + mb + ' MB.';
        return '';
    };

    /* Whole years between a Y-m-d date of birth and today (never fractional). */
    function ageFrom(dob) {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(dob || '')) return null;
        var b = new Date(dob + 'T00:00:00'), t = new Date();
        if (isNaN(b) || b > t) return null;
        var age = t.getFullYear() - b.getFullYear();
        if (t.getMonth() < b.getMonth() || (t.getMonth() === b.getMonth() && t.getDate() < b.getDate())) age--;
        return age;
    }

    document.addEventListener('DOMContentLoaded', function () {
        var root = qs('[data-uf]'); if (!root) return;
        var form = qs('form', root);
        var dob = qs('#date_of_birth', form);
        var flag = qs('#is_minor', form);
        var note = qs('[data-cv-age]', form);
        var consent = qs('[data-cv-consent]', form);
        if (!dob || !flag) return;

        /* ---------- 2 + 3. age note and consent ---------- */

        function sync() {
            var age = ageFrom(dob.value);
            var minor = age !== null && age < ADULT_AGE;
            var state = minor ? 'Yes' : 'No';

            if (note) {
                if (age === null) {
                    note.hidden = true; note.innerHTML = '';
                } else {
                    note.hidden = false;
                    note.innerHTML = minor
                        ? '<div class="uf-lookup is-warn"><i class="bx bx-shield-quarter"></i><div><b>' + age + ' years old: under 18</b>' +
                          '<small>A parent or guardian must agree. You will be asked for their details on the Home &amp; family step.</small></div></div>'
                        : '<div class="uf-lookup"><i class="bx bx-user-check"></i><div><b>' + age + ' years old</b>' +
                          '<small>An adult: no consent is needed.</small></div></div>';
                }
            }

            if (consent) consent.hidden = !minor;

            if (flag.value !== state) {
                flag.value = state;
                // Lets the form kit show or hide the consent fields and recount what is required.
                flag.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }

        dob.addEventListener('input', sync);
        dob.addEventListener('change', sync);
        root.addEventListener('uf:filled', sync);      // draft restored or record loaded for editing
        root.addEventListener('uf:cleared', sync);
        sync();
        setTimeout(sync, 800);                         // prefill is applied after the locations load

        /* ---------- 4. document chips ---------- */

        form.addEventListener('change', function (e) {
            var t = e.target;
            if (!t.matches || !t.matches('[data-doc] input[type=file]')) return;
            var box = t.closest('[data-doc]'), chip = qs('[data-doc-chip]', box), f = t.files && t.files[0];
            if (!chip) return;
            if (!f) { chip.hidden = true; return; }
            qs('[data-doc-name]', chip).textContent = f.name;
            qs('[data-doc-size]', chip).textContent = (f.size / 1048576).toFixed(2) + ' MB';
            chip.hidden = false;
        });
    });
})();
