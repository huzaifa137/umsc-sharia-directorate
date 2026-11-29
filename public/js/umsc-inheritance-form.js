window.UMSC_T = window.UMSC_T || function (s) { return s; };
/* Inheritance form extras (loaded after umsc-form-kit.js).
 *  1. Validation rules: doc, money, percent, count, anyid, intphone, memberrel.
 *  2. Repeating rows: assets (properties) and named heirs (members), with draft and edit prefill.
 *  3. Marriage lookup: find the Nikah record and fill the deceased and the surviving spouse.
 *  4. Live estate waterfall and Fara'id shares (server calculated, nothing is stored).
 *  5. Gender-aware spouse fields, minor-heir guardian rule, counts vs named heirs reconciliation.
 *  6. National duplicate check, review additions, document chips.
 */
(function () {
    'use strict';

    var qs = function (s, r) { return (r || document).querySelector(s); };
    var qsa = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
    var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };

    var COUNTS = ['spouse_count', 'sons_count', 'daughters_count', 'grandsons_count', 'granddaughters_count',
        'full_brothers', 'full_sisters', 'paternal_brothers', 'paternal_sisters', 'uterine_brothers', 'uterine_sisters'];
    var FLAGS = ['father_alive', 'mother_alive', 'paternal_grandfather_alive', 'paternal_grandmother_alive',
        'maternal_grandmother_alive', 'pregnant_heir', 'minor_heirs'];
    var LIAB = ['funeral_expenses', 'outstanding_debts', 'unpaid_zakat', 'other_liabilities', 'debts_owed_to_estate'];

    // Which head-count a named heir counts against (mirrors InheritanceController::MEMBER_COUNT_FIELD).
    var REL_COUNT = {
        wife: 'spouse_count', husband: 'spouse_count', son: 'sons_count', daughter: 'daughters_count',
        grandson: 'grandsons_count', granddaughter: 'granddaughters_count',
        full_brother: 'full_brothers', full_sister: 'full_sisters',
        paternal_brother: 'paternal_brothers', paternal_sister: 'paternal_sisters',
        uterine_brother: 'uterine_brothers', uterine_sister: 'uterine_sisters'
    };
    var COUNT_LABEL = {
        spouse_count: 'Spouses', sons_count: 'Sons', daughters_count: 'Daughters', grandsons_count: 'Grandsons',
        granddaughters_count: 'Granddaughters', full_brothers: UMSC_T('Full brothers'), full_sisters: UMSC_T('Full sisters'),
        paternal_brothers: UMSC_T('Paternal brothers'), paternal_sisters: UMSC_T('Paternal sisters'),
        uterine_brothers: UMSC_T('Maternal brothers'), uterine_sisters: UMSC_T('Maternal sisters')
    };
    var REL_FLAG = { father: 'father_alive', mother: 'mother_alive', paternal_grandfather: 'paternal_grandfather_alive' };
    var REL_GENDER = { wife: 'female', husband: 'male', son: 'male', daughter: 'female', father: 'male', mother: 'female',
        full_brother: 'male', full_sister: 'female', paternal_brother: 'male', paternal_sister: 'female',
        uterine_brother: 'male', uterine_sister: 'female', grandson: 'male', granddaughter: 'female',
        paternal_grandfather: 'male', grandmother: 'female' };

    /* ---------- helpers ---------- */

    function plain(v) { return String(v == null ? '' : v).replace(/,/g, '').trim(); }
    function num(v) { var n = parseFloat(plain(v)); return isFinite(n) ? n : 0; }
    function fmt(n) { return Number(n || 0).toLocaleString('en-US', { maximumFractionDigits: 2 }); }
    function ugx(n) { return 'UGX ' + fmt(n); }
    function isMoneyKey(k) { return /^(funeral_expenses|outstanding_debts|unpaid_zakat|other_liabilities|debts_owed_to_estate|will_value|properties\[\d+\]\[value\])$/.test(k); }
    // 2500000.00 -> 2,500,000 ; 1000000.5 -> 1,000,000.50 ; anything that is not a plain amount is left as typed
    function tidyMoney(v) {
        var t = plain(v).replace(/\.$/, '');
        if (!/^\d+(\.\d{1,2})?$/.test(t)) return String(v == null ? '' : v);
        var n = parseFloat(t), cents = Math.round((n % 1) * 100) !== 0;
        return n.toLocaleString('en-US', { minimumFractionDigits: cents ? 2 : 0, maximumFractionDigits: 2 });
    }

    // Format an amount field as the officer types: 2500000 -> 2,500,000 (and 2500000.5 -> 2,500,000.5),
    // keeping the cursor where it was among the digits so editing in the middle never jumps.
    function liveMoney(el) {
        var raw = el.value, pos = el.selectionStart == null ? raw.length : el.selectionStart;
        var before = raw.slice(0, pos).replace(/[^0-9.]/g, '').length;
        var clean = raw.replace(/[^0-9.]/g, ''), dot = clean.indexOf('.');
        var whole = dot === -1 ? clean : clean.slice(0, dot);
        var dec = dot === -1 ? null : clean.slice(dot + 1).replace(/\./g, '').slice(0, 2);
        whole = whole.replace(/^0+(?=\d)/, '').slice(0, 13);
        var out = whole.replace(/\B(?=(\d{3})+(?!\d))/g, ',') + (dec === null ? '' : '.' + dec);
        if (out === raw) return;
        el.value = out;
        var n = 0, i = 0;
        while (i < out.length && n < before) { if (/[0-9.]/.test(out.charAt(i))) n++; i++; }
        try { el.setSelectionRange(i, i); } catch (e) { /* not supported on this input */ }
    }

    // 2500000 -> "Two million five hundred thousand Uganda shillings"
    var ONES = ['zero', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen'];
    var TENS = ['', '', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];
    var SCALES = ['', ' thousand', ' million', ' billion', ' trillion'];
    function under1000(n) {
        var s = '';
        if (n >= 100) { s += ONES[Math.floor(n / 100)] + ' hundred'; n %= 100; if (n) s += ' and '; }
        if (n >= 20) { s += TENS[Math.floor(n / 10)]; if (n % 10) s += '-' + ONES[n % 10]; }
        else if (n > 0) s += ONES[n];
        return s;
    }
    function wordsOf(n) {
        if (n === 0) return 'zero';
        var parts = [], i = 0;
        while (n > 0 && i < SCALES.length) { var g = n % 1000; if (g) parts.unshift(under1000(g) + SCALES[i]); n = Math.floor(n / 1000); i++; }
        return parts.join(', ');
    }
    function moneyInWords(v) {
        var t = plain(v).replace(/\.$/, '');
        if (!/^\d+(\.\d{1,2})?$/.test(t)) return '';
        var n = parseFloat(t), whole = Math.floor(n), cents = Math.round((n - whole) * 100);
        if (whole > 9999999999999) return '';
        var w = wordsOf(whole);
        w = w.charAt(0).toUpperCase() + w.slice(1) + (whole === 1 ? ' Uganda shilling' : ' Uganda shillings');
        if (cents) w += ' and ' + wordsOf(cents) + (cents === 1 ? ' cent' : ' cents');
        return w;
    }
    function paintWords(el) {
        var box = el.closest('[data-field]'), ctl = el.closest('.uf-control') || el;
        if (!box) return;
        var w = qs('.uf-words', box);
        if (!w) { w = document.createElement('div'); w.className = 'uf-words'; w.setAttribute('aria-live', 'polite'); ctl.parentNode.insertBefore(w, ctl.nextSibling); }
        var text = el.value ? moneyInWords(el.value) : '';
        w.textContent = text; w.hidden = !text;
    }
    function refreshWords(scope) { qsa('[data-money]', scope || document).forEach(paintWords); }

    function normPhone(v) {
        var t = String(v || '').replace(/[\s()-]/g, '');
        if (!t) return '';
        if (/^\+/.test(t)) return t;
        if (/^00/.test(t)) return '+' + t.slice(2);
        if (/^0\d{9}$/.test(t)) return '+256' + t.slice(1);
        if (/^256\d{9}$/.test(t)) return '+' + t;
        if (/^[2-9]\d{8}$/.test(t)) return '+256' + t;
        return t;
    }

    function ageAt(dob, on) {
        var d = new Date(dob + 'T00:00:00'), at = on ? new Date(on + 'T00:00:00') : new Date();
        if (isNaN(d) || isNaN(at)) return null;
        var a = at.getFullYear() - d.getFullYear();
        if (at < new Date(at.getFullYear(), d.getMonth(), d.getDate())) a--;
        return a;
    }

    /* ---------- 1. validation rules ---------- */

    var R = window.UMSCFormRules = window.UMSCFormRules || {};

    R.doc = function (el) {
        var f = el.files && el.files[0]; if (!f) return '';
        var box = el.closest('[data-doc]'), mb = parseFloat((box && box.dataset.maxMb) || '5');
        if (!/^(application\/pdf|image\/jpeg|image\/png)$/.test(f.type) && !/\.(pdf|jpe?g|png)$/i.test(f.name)) return 'Use a PDF, JPG or PNG file.';
        if (f.size > mb * 1048576) return 'The file is larger than ' + mb + ' MB.';
        return '';
    };
    R.money = function (el, v) {
        // Commas are only for reading: what matters is the digits (and up to 2 decimals).
        if (!/^\d+(\.\d{0,2})?$/.test(plain(v))) return 'Enter the amount using numbers only, for example 2,500,000.';
        if (num(v) > 9999999999999) return 'That amount looks too large.';
        return '';
    };
    R.percent = function (el, v) { return /^\d+$/.test(v) && +v >= 1 && +v <= 100 ? '' : UMSC_T('Enter a whole number from 1 to 100.'); };
    R.anyid = function (el, v) { return /^[A-Za-z0-9][A-Za-z0-9\/-]{3,29}$/.test(v) ? '' : UMSC_T('Use 4 to 30 letters, digits, / or -.'); };
    R.intphone = function (el, v) {
        var t = normPhone(v);
        if (!/^\+\d{6,15}$/.test(t)) return 'Enter a valid telephone number, for example 0772 123456.';
        if (/^\+256/.test(t) && !/^\+256[2-9]\d{8}$/.test(t)) return 'A Ugandan number has 9 digits after +256.';
        return '';
    };
    R.count = function (el, v) {
        if (!/^\d+$/.test(v)) return 'Enter a whole number, 0 or more.';
        var n = +v, max = +(el.dataset.max || 60);
        if (el.id === 'spouse_count') {
            var g = (qs('#gender') || {}).value, ms = (qs('#marital_status') || {}).value;
            if (n > max) return g === 'female' ? UMSC_T('A woman has only one husband.') : UMSC_T('A man may have at most four wives.');
            if (n > 0 && (ms === 'single' || ms === 'widowed')) return 'A person recorded as ' + ms + ' cannot have a surviving spouse.';
            return '';
        }
        return n > max ? 'That is more than ' + max + '.' : '';
    };
    R.memberrel = function (el, v, w) {
        var form = w.form, g = (qs('#gender', form) || {}).value;
        if (REL_FLAG[v]) {
            var f = qs('#' + REL_FLAG[v], form), label = v.replace(/_/g, ' ');
            if (!f || f.disabled || f.value !== 'yes') {
                return v === 'paternal_grandfather' ? UMSC_T('Record the paternal grandfather as alive in the Heirs step first.') : 'The ' + label + ' is recorded as not alive.';
            }
        }
        if (v === 'wife' && g === 'female') return 'A woman has no wife among her heirs.';
        if (v === 'husband' && g === 'male') return 'A man has no husband among his heirs.';
        var cf = REL_COUNT[v];
        if (cf) {
            var named = qsa('[name$="[relationship]"]', form).filter(function (s) { return !s.disabled && REL_COUNT[s.value] === cf; }).length;
            var rec = parseInt((qs('#' + cf, form) || {}).value, 10) || 0;
            if (named > rec) return 'More heirs are named here (' + named + ') than the count recorded (' + rec + '). Correct the count in the Heirs step or remove a row.';
        }
        return '';
    };

    document.addEventListener('DOMContentLoaded', function () {
        var root = qs('[data-uf]'); if (!root) return;
        var form = qs('form', root);
        var wiz = function () { return root._wizard; };
        var csrf = function () { var t = qs('input[name=_token]', form); return t ? t.value : ''; };
        var editing = root.dataset.mode === 'edit';
        var $j = window.jQuery;

        function touchWizard() {
            var w = wiz(); if (!w) return;
            w.applyVisibility(); w.refreshAllRequired(); w.updateCounters(); w.queueStats(); w.queueSave();
        }
        function fire(el, type) { el.dispatchEvent(new Event(type, { bubbles: true })); }
        function setVal(el, v) {
            if (!el) return;
            el.value = v;
            if ($j && $j.fn && $j.fn.select2 && el.classList.contains('uf-search')) $j(el).trigger('change.select2');
        }

        /* ---------- 2. repeating rows ---------- */

        function Repeater(kind) {
            this.kind = kind;
            this.box = qs('[data-repeater="' + kind + '"]', root);
            this.tpl = qs('template[data-row-template="' + kind + '"]', form);
            this.list = qs('[data-rows]', this.box);
            this.total = qs('[data-repeater-total="' + kind + '"]', this.box);
            this.next = 0;
            this.empty = null;
            if (kind === 'members') {
                this.empty = document.createElement('div');
                this.empty.className = 'uf-rows-empty';
                this.empty.innerHTML = '<i class="bx bx-group"></i><span>No heirs named yet. Add each heir you can name; the head-counts in the Heirs step are what the shares use.</span>';
                this.box.insertBefore(this.empty, this.list.nextSibling);
            }
        }
        Repeater.prototype.rows = function () { return qsa(':scope > [data-row]', this.list); };
        Repeater.prototype.add = function (idx) {
            if (idx == null) idx = this.next;
            this.next = Math.max(this.next, idx + 1);
            var holder = document.createElement('div');
            holder.innerHTML = this.tpl.innerHTML.replace(/__i__/g, idx);
            var row = qs('[data-row]', holder);
            row.dataset.rowIndex = idx;
            var after = this.rows().filter(function (r) { return +r.dataset.rowIndex > idx; })[0];
            this.list.insertBefore(row, after || null);
            refreshWords(row);
            this.after();
            return row;
        };
        Repeater.prototype.ensure = function (idx) {
            var found = this.rows().filter(function (r) { return +r.dataset.rowIndex === idx; })[0];
            return found || this.add(idx);
        };
        Repeater.prototype.blank = function (row) {
            return qsa('input, select, textarea', row).every(function (c) {
                if (c.type === 'hidden') return true;
                if (c.tagName === 'SELECT') return c.selectedIndex <= 0 || c.value === '0';
                return !c.value || (c.name && /\[ownership_percent\]$/.test(c.name) && c.value === '100');
            });
        };
        Repeater.prototype.clearBlank = function () {
            var self = this;
            this.rows().forEach(function (r) { if (self.blank(r)) r.remove(); });
            this.after();
        };
        Repeater.prototype.after = function () {
            var rows = this.rows(), kind = this.kind;
            rows.forEach(function (r, i) {
                qs('[data-row-num]', r).textContent = i + 1;
                if (kind === 'members') {
                    var nm = qs('[name$="[full_name]"]', r), rel = qs('[name$="[relationship]"]', r);
                    var t = qs('[data-row-title]', r);
                    t.textContent = (nm && nm.value.trim()) || (rel && rel.value ? rel.options[rel.selectedIndex].textContent.trim() : 'Heir');
                }
            });
            if (this.empty) this.empty.hidden = rows.length > 0;
            this.totals();
        };
        Repeater.prototype.totals = function () {
            if (!this.total) return;
            var rows = this.rows();
            if (this.kind === 'properties') {
                var sum = 0;
                rows.forEach(function (r) {
                    var v = num((qs('[name$="[value]"]', r) || {}).value), p = num((qs('[name$="[ownership_percent]"]', r) || {}).value) || 100;
                    sum += v * p / 100;
                });
                this.total.textContent = rows.length + (rows.length === 1 ? ' asset' : ' assets') + ' · ' + ugx(sum) + ' counted';
            } else {
                this.total.textContent = rows.length ? rows.length + (rows.length === 1 ? ' heir named' : ' heirs named') : '';
            }
        };

        var reps = {
            properties: new Repeater('properties'),
            members: new Repeater('members')
        };
        reps.properties.add(0);

        function rowsChanged() {
            reps.properties.after(); reps.members.after();
            touchWizard(); reconcile(); queueCalc();
        }

        function removeRow(row, rep) {
            var go = function () { row.remove(); rowsChanged(); };
            if (rep.blank(row) || !window.Swal) return go();
            window.Swal.fire({
                title: rep.kind === 'properties' ? UMSC_T('Remove this asset?') : UMSC_T('Remove this heir?'), icon: 'warning',
                showCancelButton: true, confirmButtonText: 'Remove'
            }).then(function (r) { if (r.isConfirmed) go(); });
        }

        function duplicateRow(row, rep) {
            var copy = rep.add();
            qsa('input, select, textarea', row).forEach(function (c) {
                if (!c.name) return;
                var key = c.name.replace(/^[a-z]+\[\d+\]/, '');
                var t = qsa('input, select, textarea', copy).filter(function (x) { return x.name && x.name.replace(/^[a-z]+\[\d+\]/, '') === key; })[0];
                if (t) t.value = c.value;
            });
            rowsChanged();
            var first = qs('input, select', copy); if (first) first.focus();
        }

        root.addEventListener('click', function (e) {
            var b = e.target.closest('button'); if (!b) return;
            if (b.dataset.addRow) {
                var row = reps[b.dataset.addRow].add();
                rowsChanged();
                var f = qs('input:not([type=hidden]), select', row); if (f) f.focus();
                if (b.dataset.addRow === 'members') syncGender();
            } else if (b.hasAttribute('data-row-remove') || b.hasAttribute('data-row-dup')) {
                var r = b.closest('[data-row]'), rep = reps[r.closest('[data-repeater]').dataset.repeater];
                if (b.hasAttribute('data-row-remove')) removeRow(r, rep); else duplicateRow(r, rep);
            }
        });

        // Draft restore and edit prefill: create the rows that the saved values belong to, first.
        root.addEventListener('uf:beforefill', function (e) {
            var keys = e.detail.keys || [], rec = e.detail.record || {};
            ['properties', 'members'].forEach(function (kind) {
                var re = new RegExp('^' + kind + '\\[(\\d+)\\]\\['), seen = {};
                keys.forEach(function (k) { var m = re.exec(k); if (m) seen[m[1]] = 1; });
                var idx = Object.keys(seen).map(Number).sort(function (a, b) { return a - b; });
                reps[kind].clearBlank();
                idx.forEach(function (i) { reps[kind].ensure(i); });
                if (kind === 'properties' && !reps.properties.rows().length) reps.properties.add(0);
            });
            Object.keys(rec).forEach(function (k) { if (isMoneyKey(k)) rec[k] = tidyMoney(rec[k]); });
        });

        root.addEventListener('uf:cleared', function () {
            reps.properties.rows().forEach(function (r) { r.remove(); });
            reps.members.rows().forEach(function (r) { r.remove(); });
            reps.properties.next = 0; reps.members.next = 0;
            reps.properties.add(0); reps.members.after();
            qsa('.uf-doc-chip', form).forEach(function (c) { c.hidden = true; });
            refreshWords(root);
            syncGender(); queueCalc(); reconcile(); touchWizard();
        });

        /* ---------- 3. marriage lookup ---------- */

        var lookup = qs('[data-ih-lookup]', root), result = qs('[data-ih-result]', root);
        function lshow(kind, icon, html) {
            result.hidden = false;
            result.innerHTML = '<div class="uf-lookup ' + kind + '"><i class="bx ' + icon + '"></i><div>' + html + '</div></div>';
        }
        function findMarriage() {
            var input = qs('#nikah_reference', root), ref = (input.value || '').trim().toUpperCase();
            input.value = ref;
            if (ref.length < 8) { lshow('is-warn', 'bx-error', '<b>Enter the full Nikah reference</b><small>It starts with NK-UMSC and is printed on the Nikah certificate.</small>'); return; }
            var btn = qs('[data-ih-find]', lookup); btn.disabled = true;
            fetch(lookup.dataset.url + '?reference=' + encodeURIComponent(ref), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
                .then(function (o) { btn.disabled = false; renderLookup(o.j, o.ok); })
                .catch(function () { btn.disabled = false; lshow('is-bad', 'bx-wifi-off', '<b>Could not reach the server</b><small>Check your connection and try again.</small>'); });
        }
        function renderLookup(j, ok) {
            if (!ok || !j || !j.state) return lshow('is-bad', 'bx-error-circle', '<b>Lookup failed</b><small>' + esc((j && j.message) || 'Try again.') + '</small>');
            var msg = '<small>' + esc(j.message || '') + '</small>';
            if (j.state === 'not_found') return lshow('is-bad', 'bx-search-alt', '<b>No Nikah record with this reference</b>' + msg);
            if (j.state === 'not_issued') return lshow('is-warn', 'bx-time-five', '<b>Marriage found, but no certificate has been issued</b>' + msg);
            if (j.state === 'dissolved') return lshow('is-bad', 'bx-block', '<b>This marriage was dissolved by divorce</b>' + msg);
            if (j.state === 'elsewhere') return lshow('is-warn', 'bx-map-pin', '<b>Marriage found: ' + esc(j.couple) + '</b>' + msg);
            var buttons = (j.options || []).map(function (o, i) {
                return '<button type="button" class="btn btn-sm btn-primary me-2 mt-2" data-ih-use="' + i + '"><i class="bx bx-download"></i> ' + esc(o.label) + '</button>';
            }).join('');
            var others = (j.other_marriages || []).length
                ? '<small class="d-block mt-2"><b>Other current marriages of the husband:</b> ' + j.other_marriages.map(function (m) { return esc(m.wife) + ' (' + esc(m.reference) + ')'; }).join(', ') +
                  '. If the husband died, the wives count has been set to include them; add each wife in the Named heirs step.</small>' : '';
            lshow('', 'bx-check-shield', '<b>' + esc(j.couple) + '</b><small>Nikah ' + esc(j.reference) + ' · registered ' + esc(j.registered_on || '') + '</small>' + msg + '<div>' + buttons + '</div>' + others);
            qsa('[data-ih-use]', result).forEach(function (b) {
                b.addEventListener('click', function () {
                    var w = wiz(), opt = j.options[+b.dataset.ihUse]; if (!w || !opt) return;
                    w.applyFields(w.fieldsFromRecord(opt.fill), 1);
                    syncGender(); queueCalc(); queueDup();
                    lshow('', 'bx-check-circle', '<b>Filled from the Nikah record</b><small>Review the deceased and the Heirs step. Correct anything that has changed since the marriage, and add the date of death.</small>');
                });
            });
        }
        if (lookup) {
            qs('[data-ih-find]', lookup).addEventListener('click', findMarriage);
            qs('#nikah_reference', root).addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); findMarriage(); } });
        }

        /* ---------- 4. live estate and Fara'id panels ---------- */

        var calcTimer = null, calcSeq = 0, lastKey = '', lastResult = null;

        function rowVal(row, f) { var c = qs('[name$="[' + f + ']"]', row); return c && !c.disabled ? c.value : ''; }
        function buildPayload() {
            var v = function (n) { var el = qs('[name="' + n + '"]', form); return el && !el.disabled ? el.value : ''; };
            var d = { gender: v('gender'), has_will: v('has_will'), will_value: v('will_value'), dispute_status: v('dispute_status') };
            LIAB.forEach(function (n) { d[n] = v(n); });
            COUNTS.forEach(function (n) { d[n] = v(n) || 0; });
            FLAGS.forEach(function (n) { d[n] = v(n); });
            d.properties = reps.properties.rows().map(function (r) {
                return { value: rowVal(r, 'value'), ownership_percent: rowVal(r, 'ownership_percent') || 100, is_disputed: rowVal(r, 'is_disputed') || '0' };
            });
            return d;
        }
        function queueCalc() { clearTimeout(calcTimer); calcTimer = setTimeout(runCalc, 450); }
        function runCalc() {
            var url = root.dataset.calcUrl; if (!url) return;
            var data = buildPayload(), key = JSON.stringify(data);
            if (key === lastKey) return;
            lastKey = key;
            var seq = ++calcSeq;
            qsa('[data-calc]', root).forEach(function (p) { p.classList.add('is-loading'); });
            fetch(url, {
                method: 'POST', credentials: 'same-origin', body: key, loader: false,
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' }
            }).then(function (r) { if (!r.ok) throw new Error('calc'); return r.json(); }).then(function (res) {
                if (seq !== calcSeq) return;
                lastResult = res; paintCalc(res);
            }).catch(function () {
                if (seq !== calcSeq) return;
                lastKey = '';
                qsa('[data-calc]', root).forEach(function (p) {
                    p.classList.remove('is-loading');
                    p.innerHTML = '<div class="uf-calc-note"><i class="bx bx-wifi-off"></i> The live figures could not be loaded. They are worked out again when you change a value.</div>';
                });
            });
        }

        function line(label, amount, cls) { return '<div class="uf-wf-row ' + (cls || '') + '"><dt>' + label + '</dt><dd>' + ugx(amount) + '</dd></div>'; }

        function estateHtml(res) {
            var e = res.estate;
            if (!e || (!e.gross && !e.liabilities && !reps.properties.rows().length)) return '<div class="uf-calc-note">Add the assets of the estate to see how it settles.</div>';
            var h = '<dl class="uf-wf">';
            h += line('Assets (deceased\'s share)', e.assets);
            if (e.receivables > 0) h += line('+ Debts owed to the estate', e.receivables);
            h += line('Gross estate', e.gross, 'is-total');
            if (e.funeral > 0) h += line('− Funeral and burial expenses', e.funeral, 'is-minus');
            if (e.debts > 0) h += line('− Outstanding debts', e.debts, 'is-minus');
            if (e.zakat > 0) h += line('− Unpaid zakat', e.zakat, 'is-minus');
            if (e.other > 0) h += line('− Other liabilities', e.other, 'is-minus');
            if (e.liabilities > 0) h += line('After liabilities', e.after_liabilities, 'is-total');
            if (e.will_declared > 0) h += line('− Will (at most one third: ' + ugx(e.will_cap) + ')', e.will_applied, 'is-minus');
            h += line('Left for the heirs', e.distributable, 'is-final');
            h += '</dl>';
            if (e.insolvent) h += '<div class="uf-warn is-danger"><i class="bx bx-error-circle"></i><span>The debts and funeral costs exceed the estate by ' + ugx(e.shortfall) + '.</span></div>';
            return h;
        }

        function sharesHtml(res) {
            var f = res.faraid || {}, h = '';
            var w = (res.warnings || []).map(function (x) {
                return '<div class="uf-warn is-' + esc(x.level) + '"><i class="bx ' + (x.level === 'danger' ? 'bx-error-circle' : x.level === 'warning' ? 'bx-error' : 'bx-info-circle') + '"></i><span>' + esc(x.text) + '</span></div>';
            }).join('');
            if (f.status === 'no_heirs') return '<div class="uf-calc-note">Enter the surviving heirs above to see their shares.</div>' + w;
            if (f.status === 'incomplete') return '<div class="uf-calc-note">Select the deceased\'s gender in step 1 to work out the spouse\'s share.</div>' + w;
            if (f.status === 'needs_ruling') return w;
            var paid = (f.shares || []).some(function (s) { return s.amount != null; });
            h += '<div class="table-responsive"><table class="uf-shares"><thead><tr><th>Heir</th><th>Share</th><th>%</th>' + (paid ? '<th class="text-end">Amount</th>' : '') + '</tr></thead><tbody>';
            (f.shares || []).forEach(function (s) {
                h += '<tr><td>' + esc(s.label) + (s.count > 1 ? ' <span class="text-muted">× ' + s.count + '</span>' : '') + '</td><td>' + esc(s.fraction) + '</td><td>' + (+s.percent).toFixed(2) + '</td>' +
                    (paid ? '<td class="text-end">' + ugx(s.amount) + (s.count > 1 ? '<small class="d-block text-muted">' + ugx(s.per_head_amount) + ' each</small>' : '') + '</td>' : '') + '</tr>';
            });
            h += '</tbody></table></div>';
            (f.notes || []).forEach(function (n) { h += '<div class="uf-calc-note">' + esc(n) + '</div>'; });
            (f.excluded || []).forEach(function (x) { h += '<div class="uf-calc-note is-muted"><b>' + esc(x.label) + ':</b> ' + esc(x.reason) + '</div>'; });
            h += w;
            h += '<div class="uf-calc-foot">' + esc(res.disclaimer || '') + '</div>';
            return h;
        }

        function paintCalc(res) {
            qsa('[data-calc="estate"]', root).forEach(function (p) { p.classList.remove('is-loading'); p.innerHTML = estateHtml(res); });
            qsa('[data-calc="shares"]', root).forEach(function (p) { p.classList.remove('is-loading'); p.innerHTML = sharesHtml(res); });
            var s = qs('#summary_estate');
            if (s) { s.value = res.estate && res.estate.gross > 0 ? ugx(res.estate.gross) : ''; }
            var w = wiz(); if (w) w.queueStats();
            var tot = reps.properties; tot.totals();
        }

        /* ---------- 5. gender-aware fields, minors, reconciliation ---------- */

        function syncGender() {
            var g = (qs('#gender', form) || {}).value, sc = qs('#spouse_count', form); if (!sc) return;
            var lab = qs('.uf-label-text', sc.closest('[data-field]')), nm = qs('[name="spouse_name"]', form), nl = nm && qs('.uf-label-text', nm.closest('[data-field]'));
            var hint = qs('.uf-hint', sc.closest('[data-field]'));
            if (g === 'female') {
                lab.textContent = UMSC_T('Surviving husband (0 or 1)'); sc.max = 1; sc.dataset.max = 1; if (nl) nl.textContent = UMSC_T('Name of the surviving husband');
            } else if (g === 'male') {
                lab.textContent = UMSC_T('Surviving wives (0 to 4)'); sc.max = 4; sc.dataset.max = 4; if (nl) nl.textContent = UMSC_T('Name of the surviving wife');
            } else {
                lab.textContent = UMSC_T('Surviving spouses'); sc.max = 4; sc.dataset.max = 4; if (nl) nl.textContent = UMSC_T('Name of the surviving spouse');
            }
            qsa('[name$="[relationship]"]', form).forEach(function (sel) {
                var w = qs('option[value="wife"]', sel), h = qs('option[value="husband"]', sel);
                if (w) w.disabled = g === 'female'; if (h) h.disabled = g === 'male';
            });
        }

        function minorCheck(row) {
            var dob = qs('[name$="[date_of_birth]"]', row), gd = qs('[name$="[guardian_name]"]', row), flag = qs('[data-row-minor]', row);
            if (!dob || !gd) return;
            var a = dob.value ? ageAt(dob.value, (qs('#date_of_death', form) || {}).value) : null;
            var minor = a !== null && a < 18;
            gd.required = minor;
            if (flag) flag.hidden = !minor;
            var w = wiz(); if (w) w.refreshAllRequired();
            return minor;
        }

        function onRowInput(t) {
            var row = t.closest('[data-row]'); if (!row) return;
            if (t.name && /\[relationship\]$/.test(t.name)) {
                var gd = qs('[name$="[gender]"]', row);
                if (gd && !gd.value && REL_GENDER[t.value]) gd.value = REL_GENDER[t.value];
            }
            if (t.name && /\[(date_of_birth|relationship)\]$/.test(t.name)) { minorCheck(row); reconcile(); }
            reps.members.after(); reps.properties.totals();
        }

        function reconcile() {
            var box = qs('[data-reconcile]', root); if (!box) return;
            var named = {}, minorNamed = false;
            reps.members.rows().forEach(function (r) {
                var rel = (qs('[name$="[relationship]"]', r) || {}).value;
                if (REL_COUNT[rel]) named[REL_COUNT[rel]] = (named[REL_COUNT[rel]] || 0) + 1;
                if (minorCheck(r)) minorNamed = true;
            });
            var rows = '', bad = 0;
            COUNTS.forEach(function (c) {
                var rec = parseInt((qs('#' + c, form) || {}).value, 10) || 0, n = named[c] || 0;
                if (!rec && !n) return;
                var over = n > rec; if (over) bad++;
                rows += '<tr class="' + (over ? 'is-bad' : n === rec ? 'is-ok' : '') + '"><td>' + COUNT_LABEL[c] + '</td><td>' + rec + '</td><td>' + n + '</td><td>' +
                    (over ? UMSC_T('More named than recorded') : n === rec ? 'Complete' : (rec - n) + ' not named yet') + '</td></tr>';
            });
            var h = '';
            if (rows) h += '<div class="table-responsive"><table class="uf-recon"><thead><tr><th>Heirs</th><th>Recorded</th><th>Named</th><th></th></tr></thead><tbody>' + rows + '</tbody></table></div>';
            var mh = qs('#minor_heirs', form);
            if (minorNamed && mh && mh.value === 'no') { h += '<div class="uf-warn is-warning"><i class="bx bx-error"></i><span>A named heir is under 18 but "Are any of the heirs under 18?" is No. Correct it in the Heirs step.</span></div>'; }
            else if (minorNamed && mh && !mh.value) { setVal(mh, 'yes'); fire(mh, 'change'); }
            box.innerHTML = h;
            // re-check relationship selects the officer has already visited
            var w = wiz();
            if (w) qsa('[name$="[relationship]"]', form).forEach(function (s) { if (s.dataset.touched) w.validateControl(s, true); });
        }

        /* ---------- 6. duplicate check ---------- */

        var dupTimer = null;
        function queueDup() { clearTimeout(dupTimer); dupTimer = setTimeout(checkDup, 700); }
        function checkDup() {
            var url = root.dataset.dupUrl, box = qs('[data-dup-result]', root); if (!url || !box) return;
            var nin = ((qs('#deceased_nin', form) || {}).value || '').trim().toUpperCase();
            var name = ((qs('[name="deceased_name"]', form) || {}).value || '').trim();
            var dod = (qs('#date_of_death', form) || {}).value || '';
            if (!nin && !(name && dod)) { box.hidden = true; return; }
            var q = '?nin=' + encodeURIComponent(nin) + '&name=' + encodeURIComponent(name) + '&date_of_death=' + encodeURIComponent(dod) +
                (root.dataset.currentId ? '&except=' + root.dataset.currentId : '');
            fetch(url + q, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (j) {
                    if (j.state === 'duplicate') {
                        box.hidden = false;
                        box.innerHTML = '<div class="uf-lookup is-bad"><i class="bx bx-copy-alt"></i><div><b>An estate is already registered for this person</b><small>' + esc(j.message) + '</small></div></div>';
                    } else { box.hidden = true; box.innerHTML = ''; }
                }).catch(function () { /* the server repeats this check on submit */ });
        }

        /* ---------- events ---------- */

        var relevant = /^(gender|marital_status|has_will|will_value|dispute_status|funeral_expenses|outstanding_debts|unpaid_zakat|other_liabilities|debts_owed_to_estate|father_alive|mother_alive|paternal_grandfather_alive|paternal_grandmother_alive|maternal_grandmother_alive|pregnant_heir|minor_heirs|spouse_count|[a-z_]+_(count)|full_brothers|full_sisters|paternal_brothers|paternal_sisters|uterine_brothers|uterine_sisters|properties\[.*)$/;

        function onAny(e) {
            var t = e.target; if (!t || !t.name && !t.id) return;
            var name = t.name || '';
            if (t.id === 'gender') { syncGender(); }
            if (t.closest && t.closest('[data-row]')) onRowInput(t);
            if (COUNTS.indexOf(name) !== -1 || t.id === 'minor_heirs' || t.id === 'date_of_death' || /_alive$/.test(name)) reconcile();
            if (name === 'date_of_death') reps.members.rows().forEach(minorCheck);
            if (relevant.test(name)) queueCalc();
            if (name === 'deceased_nin' || name === 'deceased_name' || name === 'date_of_death') queueDup();
        }
        form.addEventListener('input', onAny);
        form.addEventListener('change', onAny);
        if ($j) $j(form).on('select2:select select2:clear', function (e) { var t = e.target; if (t && t.id === 'gender') { syncGender(); queueCalc(); } });

        // Capture phase: runs before the kit validates, so what is validated is what gets posted.
        form.addEventListener('input', function (e) {
            var t = e.target;
            if (t.matches && t.matches('[data-money]')) { liveMoney(t); paintWords(t); }
        }, true);
        form.addEventListener('focusout', function (e) {
            var t = e.target;
            if (t.matches && t.matches('[data-money]') && t.value) { t.value = tidyMoney(t.value); paintWords(t); }
            if (t.matches && t.matches('[data-rule="intphone"]') && t.value) t.value = normPhone(t.value);
        }, true);
        form.addEventListener('change', function (e) {
            var t = e.target;
            if (t.matches && t.matches('[data-rule="intphone"]') && t.value) t.value = normPhone(t.value);
        }, true);

        // Document chips
        form.addEventListener('change', function (e) {
            var t = e.target;
            if (!t.matches || !t.matches('[data-doc] input[type=file]')) return;
            var box = t.closest('[data-doc]'), chip = qs('[data-doc-chip]', box), f = t.files && t.files[0];
            if (!f) { chip.hidden = true; return; }
            qs('[data-doc-name]', chip).textContent = f.name;
            qs('[data-doc-size]', chip).textContent = (f.size / 1048576).toFixed(2) + ' MB';
            chip.hidden = false;
        });

        /* ---------- review additions ---------- */

        root.addEventListener('uf:review', function (e) {
            var body = e.detail.body, w = wiz();
            qsa('[data-rule="intphone"]', form).forEach(function (i) { if (i.value) i.value = normPhone(i.value); });

            var assets = reps.properties.rows().map(function (r) {
                var type = qs('[name$="[type]"]', r), dis = rowVal(r, 'is_disputed') === '1';
                return '<tr><td>' + esc(type && type.value ? type.options[type.selectedIndex].textContent : '') + '</td><td>' + esc(rowVal(r, 'description')) + '</td><td class="text-end">' +
                    esc(rowVal(r, 'value')) + '</td><td class="text-end">' + esc(rowVal(r, 'ownership_percent') || '100') + '%</td><td>' + (dis ? '<span class="badge bg-label-danger">Disputed</span>' : '') + '</td></tr>';
            }).join('');
            var members = reps.members.rows().map(function (r) {
                var rel = qs('[name$="[relationship]"]', r);
                return '<tr><td>' + esc(rowVal(r, 'full_name')) + '</td><td>' + esc(rel && rel.value ? rel.options[rel.selectedIndex].textContent : '') + '</td><td>' +
                    esc(rowVal(r, 'date_of_birth')) + '</td><td>' + esc(rowVal(r, 'guardian_name')) + '</td></tr>';
            }).join('');
            var card = function (title, step, inner) {
                return '<section class="uf-card"><header class="uf-card-head"><span class="uf-card-icon"><i class="bx bx-check-shield"></i></span><div class="uf-card-titles"><h2>' + title +
                    '</h2></div><button type="button" class="btn btn-sm btn-outline-primary" data-edit-step="' + step + '"><i class="bx bx-edit"></i> Edit</button></header><div class="uf-card-body">' + inner + '</div></section>';
            };
            var html = card('Assets of the estate', 3, assets
                ? '<div class="table-responsive"><table class="uf-shares"><thead><tr><th>Type</th><th>Description</th><th class="text-end">Value (UGX)</th><th class="text-end">Share</th><th></th></tr></thead><tbody>' + assets + '</tbody></table></div>'
                : '<span class="text-muted">No assets entered.</span>');
            html += card('Named heirs', 5, members
                ? '<div class="table-responsive"><table class="uf-shares"><thead><tr><th>Name</th><th>Relationship</th><th>Date of birth</th><th>Guardian</th></tr></thead><tbody>' + members + '</tbody></table></div>'
                : '<span class="text-muted">No heirs named. The head-counts in the Heirs step are used.</span>');
            html += '<section class="uf-card"><header class="uf-card-head"><span class="uf-card-icon"><i class="bx bx-calculator"></i></span><div class="uf-card-titles"><h2>Settlement preview</h2><p>Indicative only. The Qadhi\'s ruling is final.</p></div></header><div class="uf-card-body" data-review-calc>' +
                (lastResult ? estateHtml(lastResult) + sharesHtml(lastResult) : '<div class="uf-calc-note">Not available yet.</div>') + '</div></section>';
            body.insertAdjacentHTML('beforeend', html);
            // refresh in case a value changed since the last calculation
            runCalc();
            if (w) w.queueStats();
        });

        // Keep the review preview in step if a calculation lands while the review is open.
        var basePaint = paintCalc;
        paintCalc = function (res) {
            basePaint(res);
            var r = qs('[data-review-calc]', root);
            if (r) r.innerHTML = estateHtml(res) + sharesHtml(res);
        };

        // After a draft restore, an edit prefill or a marriage fill: bring everything derived back in step.
        root.addEventListener('uf:filled', function () {
            refreshWords(root);
            syncGender();
            reps.properties.after(); reps.members.after();
            reps.members.rows().forEach(minorCheck);
            reconcile(); lastKey = ''; queueCalc();
        });

        /* ---------- start ---------- */
        refreshWords(root);
        syncGender(); reps.properties.after(); reps.members.after(); reconcile();
        setTimeout(function () { reps.properties.after(); queueCalc(); }, editing ? 900 : 200);
    });
})();
