window.UMSC_T = window.UMSC_T || function (s) { return s; };
/* UMSC form kit: drives every <x-form.wizard>.
   Stepper, live inline validation, cascading Uganda locations, phone and date helpers,
   photo upload, review step, draft auto-save (localStorage) and AJAX submit.
   No dependency except optional jQuery + Select2 (for searchable selects) and SweetAlert2. */
(function () {
    'use strict';

    var $j = window.jQuery;
    // Page scripts can register extra validation rules: UMSCFormRules.myRule = function (el, value, wizard) { return 'message' or ''; }
    // The rule name is used in data-rule. Existing forms are unaffected.
    window.UMSCFormRules = window.UMSCFormRules || {};
    var qs = function (s, r) { return (r || document).querySelector(s); };
    var qsa = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
    var LEVELS = ['district', 'county', 'sub_county', 'parish', 'village'];
    var locPromise = null;

    function loadLocations(url) {
        if (!locPromise) {
            locPromise = fetch(url).then(function (r) { return r.json(); }).then(function (d) {
                d.districtMap = {};
                d.districts.forEach(function (x) { d.districtMap[x[0]] = x[1]; });
                return d;
            });
        }
        return locPromise;
    }

    /* ---------- helpers: flags, money, amount in words ---------- */

    function flagImg(iso) {
        var img = document.createElement('img');
        img.className = 'uf-flag'; img.alt = ''; img.loading = 'lazy';
        img.src = 'https://flagcdn.com/w20/' + String(iso).toLowerCase() + '.png';
        img.onerror = function () { img.style.display = 'none'; };
        return img;
    }

    function flagNode(iso, text) {
        var span = document.createElement('span');
        span.className = 'uf-flagopt';
        if (/^[A-Za-z]{2}$/.test(iso || '')) span.appendChild(flagImg(iso));
        span.appendChild(document.createTextNode(text));
        return $j(span);
    }

    var ONES = ['', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen'];
    var TENS = ['', '', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];
    var SCALES = ['', 'thousand', 'million', 'billion', 'trillion'];

    function belowThousand(n) {
        var out = '';
        if (n >= 100) { out = ONES[Math.floor(n / 100)] + ' hundred'; n %= 100; if (n) out += ' and '; }
        if (n >= 20) { out += TENS[Math.floor(n / 10)] + (n % 10 ? '-' + ONES[n % 10] : ''); }
        else if (n > 0) { out += ONES[n]; }
        return out;
    }

    // 1500000 -> "One million five hundred thousand"
    function numberToWords(n) {
        if (!n) return 'Zero';
        var parts = [], i = 0, lowest = n % 1000;
        while (n > 0 && i < SCALES.length) {
            var chunk = n % 1000;
            if (chunk) parts.unshift(belowThousand(chunk) + (SCALES[i] ? ' ' + SCALES[i] : ''));
            n = Math.floor(n / 1000); i++;
        }
        var text = parts.join(' ');
        if (parts.length > 1 && lowest > 0 && lowest < 100) {
            var last = belowThousand(lowest);
            text = text.slice(0, text.length - last.length) + 'and ' + last;
        }
        return text.charAt(0).toUpperCase() + text.slice(1);
    }

    function groupDigits(d) { return d.replace(/\B(?=(\d{3})+(?!\d))/g, ','); }


    /* ---------- draft store: many drafts per form, kept on this device ----------
       localStorage key  umsc-drafts:<form>:<userId>  =>  { v: 2, items: [ { id, ts, step, label, fields } ] }
       Also used by the "My drafts" page, which is why it is exposed as window.UMSCDrafts. */
    var DRAFT_PREFIX = 'umsc-drafts:', LEGACY_PREFIX = 'umsc-draft:', DRAFT_TTL = 30 * 864e5, DRAFT_MAX = 25;

    // "Ali Kato & Mary Nanteza": given name + surname of the main parties (groom/bride, husband/wife, deceased, applicant).
    function draftLabel(fields) {
        var groups = {}, order = [];
        Object.keys(fields || {}).forEach(function (k) {
            var m = /^(.*?)_?(given_name|first_name|surname|last_name|full_name|names?)$/i.exec(k);
            if (!m || !fields[k] || /father|mother|witness|imam|mosque|masjid|guardian|wali|spouse|member|propert|kin|heir|_code/i.test(k)) return;
            var g = m[1] || 'main';
            if (!groups[g]) { groups[g] = []; order.push(g); }
            groups[g].push({ k: k, rank: /given|first/i.test(k) ? 0 : (/sur|last/i.test(k) ? 1 : 2), v: String(fields[k]).trim() });
        });
        var out = order.slice(0, 2).map(function (g) {
            return groups[g].sort(function (a, b) { return a.rank - b.rank; }).map(function (x) { return x.v; }).join(' ');
        });
        return out.join(' & ') || 'Untitled draft';
    }

    var Drafts = window.UMSCDrafts = {
        storeKey: function (scope) { return DRAFT_PREFIX + scope; },
        list: function (scope) {
            var items = [];
            try {
                var raw = JSON.parse(localStorage.getItem(DRAFT_PREFIX + scope) || 'null');
                if (raw && Array.isArray(raw.items)) items = raw.items;
                var old = JSON.parse(localStorage.getItem(LEGACY_PREFIX + scope) || 'null');   // migrate the old single draft
                if (old && old.fields) {
                    items.push({ id: 'legacy' + (old.ts || Date.now()), ts: old.ts || Date.now(), step: old.step || 1, fields: old.fields, label: draftLabel(old.fields) });
                    localStorage.removeItem(LEGACY_PREFIX + scope);
                    Drafts.write(scope, items);
                }
            } catch (e) { items = []; }
            var now = Date.now();
            return items.filter(function (d) {
                return d && d.fields && now - d.ts <= DRAFT_TTL &&
                    Object.keys(d.fields).some(function (k) { return d.fields[k] && !/_code$/.test(k); });
            }).sort(function (a, b) { return b.ts - a.ts; });
        },
        write: function (scope, items) {
            try {
                items = items.sort(function (a, b) { return b.ts - a.ts; }).slice(0, DRAFT_MAX);
                if (items.length) localStorage.setItem(DRAFT_PREFIX + scope, JSON.stringify({ v: 2, items: items }));
                else localStorage.removeItem(DRAFT_PREFIX + scope);
                return true;
            } catch (e) { return false; }
        },
        get: function (scope, id) { return Drafts.list(scope).filter(function (d) { return d.id === id; })[0] || null; },
        save: function (scope, draft) {
            var items = Drafts.list(scope).filter(function (d) { return d.id !== draft.id; });
            draft.label = draftLabel(draft.fields);
            items.push(draft);
            return Drafts.write(scope, items);
        },
        remove: function (scope, id) { Drafts.write(scope, Drafts.list(scope).filter(function (d) { return d.id !== id; })); },
        newId: function () { return 'd' + Date.now().toString(36) + Math.random().toString(36).slice(2, 6); },
        // Every draft of this officer across all forms (edit-mode keys are never stored).
        all: function (userId) {
            var out = [];
            try {
                for (var i = 0; i < localStorage.length; i++) {
                    var k = localStorage.key(i);
                    var pre = k.indexOf(DRAFT_PREFIX) === 0 ? DRAFT_PREFIX : (k.indexOf(LEGACY_PREFIX) === 0 ? LEGACY_PREFIX : null);
                    if (!pre) continue;
                    var scope = k.slice(pre.length), bits = scope.split(':');
                    if (String(bits[bits.length - 1]) !== String(userId)) continue;
                    Drafts.list(scope).forEach(function (d) { out.push({ scope: scope, type: bits[0], draft: d }); });
                }
            } catch (e) {}
            return out;
        },
        // Drafts of one form, for the page that opens it.
        count: function (scope) { return Drafts.list(scope).length; }
    };
    window.UMSCDraftLabel = draftLabel;

    function when(ts) { return new Date(ts).toLocaleString([], { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }); }

    function toast(icon, title) {
        if (window.Swal) {
            window.Swal.fire({ toast: true, position: 'top-end', icon: icon, title: title, showConfirmButton: false, timer: 3200, timerProgressBar: true });
        }
    }

    function Wizard(root) {
        this.root = root;
        this.form = qs('form', root);
        this.total = parseInt(root.dataset.total, 10);
        this.cur = 1;
        this.submitting = false;
        this.edit = root.dataset.mode === 'edit';          // editing an existing record
        this.submitLabel = root.dataset.submitLabel || 'Submit application';
        this.payModule = this.edit ? '' : (root.dataset.paymentModule || '');   // payment is taken for new applications only
        this.payAmount = parseInt(root.dataset.paymentAmount || '0', 10) || 0;
        this.payRef = null;                                // UMSC360 reference of a verified payment waiting to be used
        this.dirtyFiles = false;
        this.draftScope = root.dataset.draftKey;           // e.g. inheritance:5
        this.draftId = null;                               // the draft this form is currently writing to
        this.saveTimer = null;
        this.statTimer = null;
        this.panels = qsa('.uf-panel', root);
        this.init();
    }

    Wizard.prototype.init = function () {
        var self = this;
        this.initSelect2();
        this.initDowry();
        this.applyVisibility();
        this.initDob();
        this.initPhones();
        this.initPhotos();
        this.initAddable();
        this.initLocations();
        this.refreshAllRequired();

        var onInput = function (e) { self.onChange(e.target); };
        this.form.addEventListener('input', onInput);
        this.form.addEventListener('change', onInput);
        this.form.addEventListener('focusout', function (e) {
            var c = e.target;
            if (c.closest && c.closest('[data-field]')) { c.dataset.touched = '1'; self.validateControl(c, true); }
        });

        this.root.addEventListener('click', function (e) {
            var t = e.target.closest('button');
            if (!t) return;
            if (t.dataset.goto) self.goTo(parseInt(t.dataset.goto, 10));
            else if (t.hasAttribute('data-prev')) self.goTo(self.cur - 1);
            else if (t.hasAttribute('data-next')) self.goTo(self.cur + 1);
            else if (t.hasAttribute('data-submit')) self.submit();
            else if (t.dataset.editStep) self.goTo(parseInt(t.dataset.editStep, 10));
            else if (t.hasAttribute('data-draft-restore')) self.pickDraft();
            else if (t.hasAttribute('data-draft-discard')) self.hideBanner();          // 'Start a new one': keeps every saved draft
            else if (t.hasAttribute('data-draft-now')) { self.saveDraft(true); toast('success', UMSC_T('Draft saved on this device')); }
            else if (t.hasAttribute('data-draft-clear')) self.confirmClear();
        });

        window.addEventListener('beforeunload', function (e) {
            var changed = self.edit && self.editBaseline && self.snapshot() !== self.editBaseline;
            if ((self.dirtyFiles || changed) && !self.submitted) { e.preventDefault(); e.returnValue = ''; }
        });

        if (!this.edit) this.offerDraft();
        this.show(1, true);
        this.updateStats();
        if (this.edit) this.loadPrefill();
    };

    /* ---------- edit mode: fill the form from the stored record ---------- */

    // Turns one stored record into the same {fieldKey: value} map a draft uses, so editing
    // reuses the proven restore path (cascading locations, phones, dowry, dob, visibility).
    Wizard.prototype.fieldsFromRecord = function (rec) {
        var self = this, out = {};
        var val = function (k) { return rec[k] == null ? '' : String(rec[k]); };
        this.draftControls().forEach(function (c) {
            var k = c.name || c.dataset.draft;
            if (!k) return;
            var m;
            if (c.type === 'date' && c.closest('[data-dob]') && (m = /^(.*)_dob$/.exec(k))) {                  // groom_dob <- 3 columns
                var y = val(m[1] + '_year_date_of_birth'), mo = val(m[1] + '_month_date_of_birth'), d = val(m[1] + '_day_date_of_birth');
                if (y && mo && d) out[k] = y.padStart(4, '0') + '-' + mo.padStart(2, '0') + '-' + d.padStart(2, '0');
                return;
            }
            if ((m = /^(.*)_(code|number)$/.exec(k)) && c.closest('[data-phone]')) {  // +256772123456 -> code + number
                var full = val(m[1]);
                if (!full) return;
                var digits = full.replace(/\D/g, ''), box = c.closest('[data-phone]');
                var opts = qsa('.uf-phone-code option', box).map(function (o) { return { v: o.value, d: String(o.value).replace(/\D/g, '') }; })
                    .filter(function (o) { return o.d && digits.indexOf(o.d) === 0; })
                    .sort(function (a, b) { return b.d.length - a.d.length; });
                var pick = opts[0];
                if (m[2] === 'code') { if (pick) out[k] = pick.v; }
                else out[k] = pick ? digits.slice(pick.d.length) : digits;
                return;
            }
            if (/__new$/.test(k)) return;
            var v = val(k);
            if (!v) return;
            if (c.tagName === 'SELECT' && c.hasAttribute('data-addable') &&
                !Array.prototype.some.call(c.options, function (o) { return o.value === v; })) {
                out[k] = '__new__'; out[k + '__new'] = v;                              // tribe not in the list
                return;
            }
            out[k] = v;
        });
        return out;
    };

    // Lets a page script create dynamic controls (repeating rows) before values are poured in.
    // detail.record is the map about to be applied; a listener may adjust its values in place.
    Wizard.prototype.beforeFill = function (keys, record) {
        this.root.dispatchEvent(new CustomEvent('uf:beforefill', { detail: { keys: keys, record: record } }));
    };

    Wizard.prototype.loadPrefill = function () {
        var self = this, node = qs('script[data-prefill]', this.root), rec = null;
        if (!node) return;
        try { rec = JSON.parse(node.textContent); } catch (e) { return; }
        var L = window.UMSCLoader, token = L ? L.show('Loading application...') : null;
        (this.locReady || Promise.resolve()).then(function () {
            self.beforeFill(Object.keys(rec), rec);
            self.applyFields(self.fieldsFromRecord(rec), 1);
            self.editBaseline = self.snapshot();
        }).catch(function () {
            toast('error', UMSC_T('Some saved values could not be loaded. Please review every step.'));
        }).then(function () { if (L) L.hide(token); });
    };

    // A cheap fingerprint of the form, used to warn about leaving with unsaved edits.
    Wizard.prototype.snapshot = function () {
        return this.draftControls().map(function (c) { return (c.name || c.dataset.draft) + '=' + c.value; }).join('|');
    };

    /* ---------- enhancement widgets ---------- */

    Wizard.prototype.initSelect2 = function () {
        var self = this;
        if (!$j || !$j.fn || !$j.fn.select2) return;
        qsa('select.uf-search', this.root).forEach(function (sel) {
            var opts = { width: '100%', placeholder: sel.dataset.placeholder || '', allowClear: false };
            var isoOf = function (d) { return (d.element && d.element.dataset.iso) || (sel.dataset.flags === 'value' ? d.id : ''); };
            if (sel.classList.contains('uf-phone-code')) {
                opts.templateSelection = function (d) { return d.id ? flagNode(isoOf(d), '+' + d.id) : ''; };
                opts.templateResult = function (d) { return d.id ? flagNode(isoOf(d), d.text) : d.text; };
                opts.dropdownCssClass = 'uf-phone-dropdown';
                opts.dropdownAutoWidth = true;
            } else if (sel.dataset.flags) {
                opts.templateSelection = function (d) { return d.id ? flagNode(isoOf(d), d.text) : d.text; };
                opts.templateResult = function (d) { return d.id ? flagNode(isoOf(d), d.text) : d.text; };
            }
            $j(sel).select2(opts);
            $j(sel).on('select2:select select2:clear', function () { self.onChange(sel); });
            $j(sel).on('select2:close', function () { sel.dataset.touched = '1'; self.validateControl(sel, true); });
        });
    };

    function refreshSelect(sel) { if ($j && $j.fn && $j.fn.select2 && sel.classList.contains('uf-search')) $j(sel).trigger('change.select2'); }

    function setSelectValue(sel, v) { sel.value = v; refreshSelect(sel); }

    Wizard.prototype.initDob = function () {
        qsa('[data-dob] input[type=date]', this.root).forEach(function (inp) {
            var y = function (n) { var d = new Date(); d.setFullYear(d.getFullYear() - n); return d.toISOString().slice(0, 10); };
            inp.max = y(parseInt(inp.dataset.minAge, 10));
            inp.min = y(parseInt(inp.dataset.maxAge, 10));
        });
    };

    Wizard.prototype.syncDob = function (inp) {
        var field = inp.closest('[data-field]');
        var parts = {};
        qsa('[data-dob-part]', field).forEach(function (h) { parts[h.dataset.dobPart] = h; });
        var age = qs('[data-age]', field);
        var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(inp.value);
        if (!m) { parts.day.value = parts.month.value = parts.year.value = ''; age.hidden = true; return; }
        parts.year.value = m[1]; parts.month.value = m[2]; parts.day.value = m[3];
        var b = new Date(inp.value), n = new Date();
        var a = n.getFullYear() - b.getFullYear();
        if (n < new Date(n.getFullYear(), b.getMonth(), b.getDate())) a--;
        age.textContent = a + ' yrs'; age.hidden = false;
    };

    Wizard.prototype.initPhones = function () {
        qsa('[data-phone]', this.root).forEach(function (box) { box.dataset.ready = '1'; });
    };

    // Digits only, trimmed to the length the chosen country allows. Uganda: 9 digits after +256
    // (a leading 0 is tolerated and dropped). Elsewhere: up to 12 digits.
    function phoneCode(box) { return String(qs('.uf-phone-code', box).value || '').replace(/\D/g, ''); }

    Wizard.prototype.normalizePhone = function (box) {
        var code = phoneCode(box), num = qs('input[type=tel]', box);
        var v = num.value.replace(/\D/g, '');
        if (v.indexOf(code) === 0 && v.length > (code === '256' ? 10 : 12)) v = v.slice(code.length); // pasted with +code
        var max = (code === '256' ? 9 : 12) + (v.charAt(0) === '0' ? 1 : 0);
        v = v.slice(0, max);
        if (num.value !== v) num.value = v;
    };

    Wizard.prototype.syncPhone = function (box) {
        var field = box.closest('[data-field]');
        this.normalizePhone(box);
        var code = phoneCode(box);
        var num = qs('input[type=tel]', box);
        var digits = num.value.replace(/\D/g, '').replace(/^0+/, '');
        qs('input[type=hidden]', field).value = digits ? '+' + code + digits : '';
    };

    /* ---------- conditional fields: data-show-if="#source=value" or "#source!=value" ---------- */

    Wizard.prototype.applyVisibility = function () {
        var self = this;
        // DOM order matters: a field hidden earlier counts as empty for the ones that depend on it.
        qsa('[data-show-if]', this.form).forEach(function (f) {
            var m = /^(#[^!=]+)(!?=)(.*)$/.exec(f.dataset.showIf);
            if (!m) return;
            var src = qs(m[1], self.form), show = false;
            if (src && !src.disabled && src.value) {
                var list = m[3].split('|');                              // "#type=talaq|khul" matches either
                show = m[2] === '=' ? list.indexOf(src.value) !== -1 : list.indexOf(src.value) === -1;
            }
            f.hidden = !show;
            qsa('input, select, textarea', f).forEach(function (c) {
                if (c.disabled === !show) return;
                c.disabled = !show; refreshSelect(c);
            });
            if (!show) self.setFieldState(f, '', false);
        });
    };

    /* ---------- dowry: amount in UGX with thousands commas and the amount in words ---------- */

    Wizard.prototype.initDowry = function () {
        var self = this;
        qsa('[data-dowry-type]', this.root).forEach(function (inp) {
            var field = inp.closest('[data-field]');
            var words = document.createElement('div');
            words.className = 'uf-words'; words.hidden = true; words.setAttribute('aria-live', 'polite');
            var ctl = qs('.uf-control', field) || inp;
            ctl.insertAdjacentElement('afterend', words);
            inp.dataset.mode = self.dowryMode(inp);
            self.syncDowry(inp, false);
        });
    };

    Wizard.prototype.dowryMode = function (inp) {
        var t = qs(inp.dataset.dowryType, this.form);
        return t ? t.value : '';
    };

    Wizard.prototype.dowryDigits = function (v) { return String(v).replace(/\D/g, '').replace(/^0+/, '').slice(0, 12); };

    // userChange is true when the person just picked a different dowry type: the old text is cleared.
    Wizard.prototype.syncDowry = function (inp, userChange) {
        var mode = this.dowryMode(inp), field = inp.closest('[data-field]');
        var label = qs('.uf-label-text', field), words = qs('.uf-words', field);
        if (inp.dataset.mode !== mode) {
            if (userChange) inp.value = '';
            inp.dataset.mode = mode;
        }
        inp.readOnly = !mode;
        if (mode === 'cash') {
            label.textContent = UMSC_T('Amount (UGX)'); inp.placeholder = 'e.g. 1,000,000';
            inp.inputMode = 'numeric'; inp.maxLength = 16;
            var before = inp.selectionStart, raw = inp.value, digits = this.dowryDigits(raw);
            var formatted = groupDigits(digits);
            if (formatted !== raw) {
                // keep the caret next to the same digit after commas are inserted
                var left = this.dowryDigits(raw.slice(0, before == null ? raw.length : before)).length;
                inp.value = formatted;
                var pos = 0, seen = 0;
                while (pos < formatted.length && seen < left) { if (/\d/.test(formatted.charAt(pos))) seen++; pos++; }
                try { if (document.activeElement === inp) inp.setSelectionRange(pos, pos); } catch (e) {}
            }
            words.textContent = digits ? numberToWords(parseInt(digits, 10)) + ' Uganda shillings only' : '';
            words.hidden = !digits;
        } else {
            words.hidden = true; words.textContent = '';
            inp.inputMode = 'text'; inp.maxLength = 255;
            if (mode === 'asset') { label.textContent = UMSC_T('Describe the asset'); inp.placeholder = 'e.g. 2 cows and a plot of land'; }
            else { label.textContent = UMSC_T('Dowry details'); inp.placeholder = 'Choose a dowry type first'; }
        }
    };

    Wizard.prototype.initPhotos = function () {
        var self = this;
        qsa('[data-photo]', this.root).forEach(function (box) {
            var inp = qs('input[type=file]', box), drop = qs('.uf-photo-drop', box);
            ['dragenter', 'dragover'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('is-drag'); }); });
            ['dragleave', 'drop'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('is-drag'); }); });
            drop.addEventListener('drop', function (e) {
                if (e.dataTransfer && e.dataTransfer.files.length) { inp.files = e.dataTransfer.files; self.onChange(inp); }
            });
            qs('[data-photo-remove]', box).addEventListener('click', function () { inp.value = ''; self.onChange(inp); });
        });
    };

    Wizard.prototype.renderPhoto = function (inp) {
        var box = inp.closest('[data-photo]'), prev = qs('.uf-photo-preview', box), drop = qs('.uf-photo-drop', box);
        var f = inp.files && inp.files[0];
        if (prev.dataset.url) { URL.revokeObjectURL(prev.dataset.url); prev.dataset.url = ''; }
        var rm = qs('[data-photo-remove]', box), keep = box.dataset.existing;
        if (!f) {
            if (keep) {                                     // fall back to the stored photograph
                qs('img', prev).src = keep;
                qs('[data-photo-name]', prev).textContent = UMSC_T('Current photograph');
                qs('[data-photo-size]', prev).textContent = UMSC_T('Choose Replace to upload a new one');
                if (rm) rm.hidden = true;
                prev.hidden = false; drop.hidden = true;
            } else { prev.hidden = true; drop.hidden = false; }
            this.recalcFiles(); return;
        }
        if (rm) rm.hidden = false;
        var url = URL.createObjectURL(f);
        prev.dataset.url = url;
        qs('img', prev).src = url;
        qs('[data-photo-name]', prev).textContent = f.name;
        qs('[data-photo-size]', prev).textContent = (f.size / 1048576).toFixed(2) + ' MB';
        prev.hidden = false; drop.hidden = true;
        this.recalcFiles();
    };

    Wizard.prototype.recalcFiles = function () {
        this.dirtyFiles = qsa('input[type=file]', this.form).some(function (i) { return i.files && i.files.length; });
    };

    Wizard.prototype.initAddable = function () {
        qsa('select[data-addable]', this.root).forEach(function (sel) { sel.dataset.addInit = '1'; });
    };

    Wizard.prototype.toggleAddable = function (sel) {
        var inp = qs('[data-addnew="' + sel.id + '"]', this.root);
        if (!inp) return;
        var on = sel.value === '__new__';
        inp.classList.toggle('d-none', !on);
        if (on) inp.focus(); else inp.value = '';
    };

    /* ---------- locations ---------- */

    Wizard.prototype.initLocations = function () {
        var self = this;
        this.locReady = loadLocations(this.root.dataset.locationsUrl).then(function (data) {
            self.loc = data;
            qsa('select[data-level="district"]', self.root).forEach(function (sel) {
                self.fillSelect(sel, data.districts.map(function (d) { return d[0]; }), 'Select district');
                sel.disabled = false; refreshSelect(sel);
            });
        }).catch(function () {
            toast('error', UMSC_T('Could not load the location list. Refresh the page.'));
        });
    };

    Wizard.prototype.fillSelect = function (sel, items, placeholder) {
        sel.innerHTML = '';
        var o = document.createElement('option'); o.value = ''; o.textContent = placeholder; sel.appendChild(o);
        items.forEach(function (it) { var op = document.createElement('option'); op.value = it; op.textContent = it; sel.appendChild(op); });
    };

    Wizard.prototype.cascade = function (sel) {
        var group = sel.closest('[data-location]');
        if (!group || !this.loc) return;
        var level = sel.dataset.level, idx = LEVELS.indexOf(level), d = this.loc, v = sel.value;
        var next = qs('select[data-level="' + LEVELS[idx + 1] + '"]', group);
        // reset everything below this level
        for (var i = idx + 1; i < LEVELS.length; i++) {
            var s = qs('select[data-level="' + LEVELS[i] + '"]', group);
            if (!s) continue;
            this.fillSelect(s, [], 'Select ' + LEVELS[i].replace('_', ' '));
            s.disabled = true; refreshSelect(s);
            this.setFieldState(s.closest('[data-field]'), '', false);
        }
        if (!next || !v) return;
        var map = { district: d.districtMap, county: d.subCounties, sub_county: d.parishes, parish: d.villages }[level];
        var items = (map && map[v]) || [];
        var label = LEVELS[idx + 1].replace('_', ' ');
        this.fillSelect(next, items, items.length ? 'Select ' + label : 'No ' + label + ' records');
        next.disabled = !items.length;
        refreshSelect(next);
    };

    /* ---------- validation ---------- */

    function visible(el) { var p = el.closest('.uf-panel'); return !!p; }

    Wizard.prototype.isRequired = function (el) {
        if (el.required) return true;
        var cond = el.dataset.requiredIf;
        if (cond) { var parts = cond.split('='); var src = qs(parts[0]); return !!src && src.value === parts[1]; }
        return false;
    };

    Wizard.prototype.refreshAllRequired = function () {
        var self = this;
        qsa('[data-field]', this.form).forEach(function (f) {
            var c = qs('input:not([type=hidden]), select, textarea', f);
            if (!c) return;
            var req = self.isRequired(c);
            if (c.dataset.rule === 'id') req = req || self.idRequired(c);
            f.classList.toggle('is-required', req);
        });
    };

    // The ID document label for a non-Ugandan: "Passport number", "Refugee ID number", ...
    Wizard.prototype.idLabel = function (el) {
        var sel = el.dataset.idType ? qs(el.dataset.idType, this.form) : null;
        var kind = sel && !sel.disabled ? sel.value : '';
        if (kind === 'passport') return 'Passport number';
        if (kind === 'refugee_id') return 'Refugee ID number';
        if (kind === 'residence_permit') return 'Residence permit number';
        if (kind === 'other') {
            var o = qs('#' + sel.id + '_other', this.form);
            var name = o && !o.disabled ? o.value.trim() : '';
            return name ? name + ' number' : UMSC_T('ID number');
        }
        return 'ID number';
    };

    Wizard.prototype.idRequired = function (el) {
        if (el.hasAttribute('data-id-optional')) return false;      // e.g. Nikah: a foreign client may have no ID document
        var src = el.dataset.country ? qs(el.dataset.country) : null;
        return !!(src && src.value && src.value !== 'UG');
    };

    Wizard.prototype.valueOf = function (el) {
        if (el.type === 'file') return el.files && el.files.length ? 'file' : '';
        if (el.dataset && el.hasAttribute('data-addable') && el.value === '__new__') {
            var t = qs('[data-addnew="' + el.id + '"]', this.root); return t ? t.value.trim() : '';
        }
        return (el.value || '').trim();
    };

    // returns '' when valid, otherwise a message
    Wizard.prototype.check = function (el) {
        if (el.disabled || !visible(el)) return '';
        var rule = el.dataset.rule, val = this.valueOf(el), req = this.isRequired(el);
        if (rule === 'id') {
            req = this.isRequired(el) || this.idRequired(el);
            var src = el.dataset.country ? qs(el.dataset.country) : null;
            var foreign = src && src.value && src.value !== 'UG';
            if (!val) return req ? (foreign ? 'Enter the ' + this.idLabel(el).replace(/^(?!ID )./, function (c) { return c.toLowerCase(); }) + '.' : UMSC_T('Enter the NIN.')) : '';
            if (!foreign) return /^[A-Z0-9]{14}$/i.test(val) ? '' : UMSC_T('A Ugandan NIN has 14 letters and digits.');
            var sel = el.dataset.idType ? qs(el.dataset.idType, this.form) : null;
            if (sel && sel.value === 'passport') return /^[A-Z0-9]{6,15}$/i.test(val) ? '' : UMSC_T('Passport numbers use 6 to 15 letters and digits.');
            return /^[A-Z0-9][A-Z0-9\/-]{3,19}$/i.test(val) ? '' : UMSC_T('Use 4 to 20 letters, digits, / or -.');
        }
        if (!val) {
            if (!req) return '';
            if (rule === 'dowry') {
                var mode = this.dowryMode(el);
                return mode === 'cash' ? UMSC_T('Enter the dowry amount in UGX.') : mode === 'asset' ? UMSC_T('Describe the dowry asset.') : UMSC_T('Choose a dowry type first.');
            }
            if (el.type === 'file') return el.dataset.rule === 'doc' ? UMSC_T('Upload the document (PDF or photo).') : UMSC_T('Please upload a photograph.');
            if (el.tagName === 'SELECT') return 'Please choose an option.';
            return 'This field is required.';
        }
        if (rule && window.UMSCFormRules[rule]) return window.UMSCFormRules[rule](el, val, this) || '';
        switch (rule) {
            case 'name':
                if (val.length < 2) return 'Enter at least 2 characters.';
                if (!/^[\p{L}][\p{L} .'’-]*$/u.test(val)) return 'Use letters only.';
                break;
            case 'email':
                if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(val)) return 'Enter a valid email address.';
                break;
            case 'phone':
                var box = el.closest('[data-phone]'), cc = box ? phoneCode(box) : '256';
                var dg = val.replace(/\D/g, '').replace(/^0+/, '');
                if (cc === '256') {
                    if (!/^[2-9]\d{8}$/.test(dg)) return 'A Ugandan number has 9 digits after +256, e.g. 772 123456.';
                } else if (dg.length < 6 || dg.length > 12) {
                    return 'Enter a valid number (6 to 12 digits, without the country code).';
                }
                break;
            case 'dowry':
                if (this.dowryMode(el) === 'cash') {
                    var amt = this.dowryDigits(val);
                    if (!amt || parseInt(amt, 10) < 1) return 'Enter an amount greater than zero.';
                } else if (val.length < 3) {
                    return 'Describe the asset in a few words.';
                }
                break;
            case 'dob':
                var d = new Date(val), now = new Date();
                if (isNaN(d)) return 'Enter a valid date.';
                var age = now.getFullYear() - d.getFullYear();
                if (now < new Date(now.getFullYear(), d.getMonth(), d.getDate())) age--;
                if (d > now) return 'Date cannot be in the future.';
                if (age < parseInt(el.dataset.minAge, 10)) return 'Must be at least ' + el.dataset.minAge + ' years old.';
                if (age > parseInt(el.dataset.maxAge, 10)) return 'Please check the year.';
                break;
            case 'date':
                var dv = new Date(val + 'T00:00:00');
                if (isNaN(dv)) return 'Enter a valid date.';
                if (el.dataset.notFuture && dv > new Date()) return 'The date cannot be in the future.';
                if (el.dataset.after) {
                    var other = qs(el.dataset.after, this.form);
                    if (other && other.value && !other.disabled && dv < new Date(other.value + 'T00:00:00')) {
                        return 'This date cannot be before the ' + (el.dataset.afterLabel || 'earlier date') + '.';
                    }
                }
                if (dv.getFullYear() < parseInt(el.dataset.minYear || '1950', 10)) return 'Please check the year.';
                if (el.dataset.minAge) {
                    var nw = new Date(), yrs = nw.getFullYear() - dv.getFullYear();
                    if (nw < new Date(nw.getFullYear(), dv.getMonth(), dv.getDate())) yrs--;
                    if (yrs < parseInt(el.dataset.minAge, 10)) return 'Must be at least ' + el.dataset.minAge + ' years old.';
                }
                break;
            case 'amount':
                if (!/^\d{1,3}(,\d{3})*$|^\d+$/.test(val)) return 'Enter the amount in UGX, numbers only.';
                if (parseInt(val.replace(/\D/g, ''), 10) > 999999999999) return 'That amount looks too large.';
                break;
            case 'longtext':
                if (val.length < parseInt(el.dataset.min || '10', 10)) return 'Add a little more detail (at least ' + (el.dataset.min || 10) + ' characters).';
                break;
            case 'file':
                var f = el.files[0], max = parseFloat(el.closest('[data-photo]').dataset.maxMb) * 1048576;
                if (!/^image\/(jpeg|png|webp)$/.test(f.type)) return 'Use a JPG, PNG or WebP image.';
                if (f.size > max) return 'Image is larger than ' + el.closest('[data-photo]').dataset.maxMb + ' MB.';
                break;
        }
        return '';
    };

    Wizard.prototype.setFieldState = function (field, msg, hasValue) {
        if (!field) return;
        field.classList.toggle('has-error', !!msg);
        field.classList.toggle('is-ok', !msg && !!hasValue);
        var box = qs('.uf-error', field);
        if (box) box.textContent = msg || '';
        var c = qs('input:not([type=hidden]), select, textarea', field);
        if (c) { if (msg) c.setAttribute('aria-invalid', 'true'); else c.removeAttribute('aria-invalid'); }
    };

    Wizard.prototype.controlFor = function (el) {
        // a field's single "primary" control for validation
        return el;
    };

    Wizard.prototype.validateControl = function (el, show) {
        var msg = this.check(el);
        if (show) this.setFieldState(el.closest('[data-field]'), msg, this.valueOf(el));
        return msg;
    };

    Wizard.prototype.primaryControls = function (scope) {
        return qsa('[data-field]', scope).map(function (f) {
            return qs('input:not([type=hidden]):not([data-addnew]), select:not(.uf-phone-code), textarea', f);
        }).filter(Boolean);
    };

    Wizard.prototype.validateStep = function (n, show) {
        var self = this, first = null, bad = 0;
        var panel = this.panels.filter(function (p) { return +p.dataset.step === n; })[0];
        if (!panel || panel.classList.contains('uf-review')) return { ok: true, bad: 0 };
        this.primaryControls(panel).forEach(function (c) {
            var msg = self.check(c);
            if (show) self.setFieldState(c.closest('[data-field]'), msg, self.valueOf(c));
            if (msg) { bad++; if (!first) first = c; }
        });
        return { ok: !bad, bad: bad, first: first };
    };

    /* ---------- events ---------- */

    Wizard.prototype.onChange = function (el) {
        if (!el || !el.closest) return;
        var field = el.closest('[data-field]');
        if (el.matches('[data-dob] input[type=date]')) this.syncDob(el);
        if (el.closest('[data-phone]')) this.syncPhone(el.closest('[data-phone]'));
        if (el.type === 'file') { if (el.closest('[data-photo]')) this.renderPhoto(el); else this.recalcFiles(); }
        if (el.hasAttribute('data-addable')) this.toggleAddable(el);
        if (el.dataset && el.dataset.transform === 'upper') { var p = el.selectionStart; el.value = el.value.toUpperCase(); try { el.setSelectionRange(p, p); } catch (e) {} }
        if (el.dataset && el.dataset.level) this.cascade(el);
        this.dowryChanged(el);
        this.applyVisibility();
        if (el.dataset && el.dataset.addnew) { field = el.closest('[data-field]'); el = qs('#' + el.dataset.addnew); }
        this.refreshAllRequired();
        this.updateIdLabels();
        if (field && (el.dataset.touched || field.classList.contains('has-error'))) {
            var target = qs('input:not([type=hidden]):not([data-addnew]), select:not(.uf-phone-code), textarea', field) || el;
            this.validateControl(target, true);
        }
        var self = this;
        if (el.id) {                                     // a date other dates depend on: re-check them
            qsa('[data-after="#' + el.id + '"]', this.form).forEach(function (dep) {
                if (dep.value && !dep.disabled) self.validateControl(dep, true);
            });
        }
        this.updateCounters();
        this.queueStats();
        this.queueSave();
    };

    // Live "n / max" counter under multi-line fields.
    Wizard.prototype.updateCounters = function () {
        qsa('[data-counter]', this.form).forEach(function (n) {
            var ta = n.closest('.uf-control').querySelector('textarea');
            if (ta) n.textContent = ta.value.length + ' / ' + n.dataset.max;
        });
    };

    Wizard.prototype.dowryChanged = function (el) {
        var self = this;
        if (el.hasAttribute && el.hasAttribute('data-dowry-type')) return this.syncDowry(el, false);
        if (!el.id) return;
        qsa('[data-dowry-type]', this.form).forEach(function (inp) {
            if (inp.dataset.dowryType === '#' + el.id) self.syncDowry(inp, true);
        });
    };

    Wizard.prototype.updateIdLabels = function () {
        var self = this;
        qsa('[data-rule="id"]', this.form).forEach(function (el) {
            var f = el.closest('[data-field]'), t = qs('.uf-label-text', f);
            var src = el.dataset.country ? qs(el.dataset.country) : null;
            var foreign = src && src.value && src.value !== 'UG';
            var lab = foreign ? self.idLabel(el) : UMSC_T('National ID number (NIN)');
            if (t) t.textContent = lab;
            el.placeholder = foreign ? lab : '14-character NIN';
            f.classList.toggle('is-required', self.isRequired(el) || self.idRequired(el));
        });
    };

    /* ---------- navigation ---------- */

    Wizard.prototype.goTo = function (n) {
        if (n < 1 || n > this.total) return;
        if (n > this.cur) {
            for (var s = this.cur; s < n; s++) {
                var r = this.validateStep(s, true);
                if (!r.ok) {
                    this.show(s);
                    toast('warning', r.bad + (r.bad === 1 ? ' field needs' : ' fields need') + ' attention');
                    var f = r.first; setTimeout(function () { if (f) { f.scrollIntoView({ block: 'center', behavior: 'smooth' }); try { f.focus({ preventScroll: true }); } catch (e) {} } }, 120);
                    return;
                }
            }
        }
        this.show(n);
    };

    Wizard.prototype.show = function (n, silent) {
        this.cur = n;
        this.panels.forEach(function (p) { p.hidden = +p.dataset.step !== n; });
        if (n === this.total) this.buildReview();
        qs('[data-prev]', this.root).style.visibility = n === 1 ? 'hidden' : 'visible';
        qs('[data-next]', this.root).hidden = n === this.total;
        qs('[data-submit]', this.root).hidden = n !== this.total;
        this.updateStats();
        if (!silent) { var top = qs('.uf-stepper', this.root); if (top) top.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
    };

    /* ---------- progress, summary ---------- */

    Wizard.prototype.queueStats = function () {
        var self = this; clearTimeout(this.statTimer);
        this.statTimer = setTimeout(function () { self.updateStats(); }, 120);
    };

    Wizard.prototype.updateStats = function () {
        var self = this, done = 0, all = 0;
        var perStep = {};
        this.panels.forEach(function (p) {
            var n = +p.dataset.step; if (p.classList.contains('uf-review')) return;
            var d = 0, t = 0;
            self.primaryControls(p).forEach(function (c) {
                if (c.disabled && (!c.hasAttribute('data-level') || /^No /.test(c.options[0].textContent))) return;
                if (!self.isRequired(c) && !(c.dataset.rule === 'id' && self.idRequired(c))) return;
                t++; if (self.valueOf(c) && !self.check(c)) d++;
            });
            perStep[n] = { d: d, t: t };
            qsa('[data-section]', p).forEach(function (sec) {
                var sd = 0, st = 0;
                self.primaryControls(sec).forEach(function (c) {
                    if (!self.isRequired(c)) return; st++; if (self.valueOf(c) && !self.check(c)) sd++;
                });
                var b = qs('[data-section-count]', sec);
                if (b) { b.textContent = st ? sd + ' / ' + st : ''; b.classList.toggle('is-done', st && sd === st); }
            });
            done += d; all += t;
        });
        var pct = all ? Math.round(done / all * 100) : 0;
        qs('[data-pct]', this.root).textContent = pct + '%';
        qs('[data-bar]', this.root).style.width = pct + '%';
        qsa('.uf-step', this.root).forEach(function (b) {
            var n = +b.dataset.goto, s = perStep[n];
            b.classList.toggle('is-current', n === self.cur);
            var complete = s ? (s.t > 0 && s.d === s.t) : false;
            b.classList.toggle('is-done', complete && n !== self.cur);
            var si = qs('.uf-step-dot i', b); if (si) { if (!si.dataset.base) si.dataset.base = si.className; si.className = (complete && n !== self.cur) ? 'bx bx-check' : si.dataset.base; }
        });
        qsa('[data-check]', this.root).forEach(function (b) {
            var n = +b.dataset.check, s = perStep[n], i = qs('i', b), c = qs('[data-check-count]', b);
            var complete = s && s.t > 0 && s.d === s.t;
            b.classList.toggle('is-current', n === self.cur);
            b.classList.toggle('is-done', !!complete);
            i.className = 'bx ' + (complete ? 'bxs-check-circle' : (n === self.cur ? 'bx-radio-circle-marked' : 'bx-circle'));
            c.textContent = s ? s.d + '/' + s.t : '';
        });
        qsa('[data-summary]', this.root).forEach(function (el) {
            var txt = el.dataset.summary.split(' ').map(function (nm) {
                var c = qs('[name="' + nm + '"]', self.form); if (!c) return '';
                return (c.tagName === 'SELECT' && c.value && c.value !== '__new__') ? c.options[c.selectedIndex].textContent.trim() : self.valueOf(c);
            }).filter(Boolean).join(' ');
            el.textContent = txt || 'Not entered yet';
            el.classList.toggle('is-empty', !txt);
        });
    };

    /* ---------- review ---------- */

    function fmtDate(v) {
        var d = new Date(v); if (isNaN(d)) return v;
        return d.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
    }

    Wizard.prototype.displayValue = function (field) {
        var el;
        if ((el = qs('[data-dob] input[type=date]', field))) return el.value ? fmtDate(el.value) : '';
        if ((el = qs('[data-phone]', field))) return qs('input[type=hidden]', field).value;
        if ((el = qs('input[type=file]', field))) return el.files && el.files[0] ? el.files[0].name : '';
        el = qs('input:not([type=hidden]):not([data-addnew]), select, textarea', field);
        if (!el) return '';
        if (el.tagName === 'SELECT') {
            if (el.value === '__new__') { var t = qs('[data-addnew="' + el.id + '"]', field); return t ? t.value.trim() : ''; }
            return el.value ? el.options[el.selectedIndex].textContent.trim() : '';
        }
        return el.value.trim();
    };

    Wizard.prototype.buildReview = function () {
        var self = this, body = qs('[data-review-body]', this.root), html = '', problems = [];
        this.panels.forEach(function (p) {
            if (p.classList.contains('uf-review')) return;
            var n = +p.dataset.step, r = self.validateStep(n, false);
            if (!r.ok) problems.push({ n: n, title: p.dataset.title, bad: r.bad });
            qsa('[data-section]', p).forEach(function (sec) {
                var rows = '';
                qsa('[data-field]', sec).forEach(function (f) {
                    if (f.hidden || f.closest('[data-review-skip]')) return;
                    var lab = qs('.uf-label-text', f); if (!lab) return;
                    var c = qs('input:not([type=hidden]):not([data-addnew]), select', f);
                    if (c && c.disabled && !self.displayValue(f)) return;
                    var v = self.displayValue(f), photo = '';
                    var file = qs('input[type=file]', f);
                    if (file && file.files && file.files[0]) photo = '<img src="' + URL.createObjectURL(file.files[0]) + '" alt="">';
                    var missing = !v && c && self.isRequired(c);
                    rows += '<div class="uf-rev-row"><dt>' + esc(lab.textContent) + '</dt><dd class="' + (missing ? 'is-missing' : '') + '">' +
                        photo + (v ? esc(v) : (missing ? 'Missing' : '<span class="text-muted">Not provided</span>')) + '</dd></div>';
                });
                html += '<section class="uf-card"><header class="uf-card-head"><span class="uf-card-icon"><i class="bx bx-check-shield"></i></span>' +
                    '<div class="uf-card-titles"><h2>' + esc(sec.dataset.title) + '</h2></div>' +
                    '<button type="button" class="btn btn-sm btn-outline-primary" data-edit-step="' + n + '"><i class="bx bx-edit"></i> Edit</button></header>' +
                    '<div class="uf-card-body"><dl class="uf-rev">' + rows + '</dl></div></section>';
            });
        });
        body.innerHTML = html;
        this.root.dispatchEvent(new CustomEvent('uf:review', { detail: { body: body } }));
        var alert = qs('[data-review-alert]', this.root);
        if (problems.length) {
            alert.hidden = false;
            alert.innerHTML = '<i class="bx bx-error-circle"></i><div><b>Some details are missing or invalid</b><br>' +
                problems.map(function (p) { return '<button type="button" class="btn btn-link p-0 me-3" data-edit-step="' + p.n + '">' + esc(p.title) + ' (' + p.bad + ')</button>'; }).join('') + '</div>';
        } else { alert.hidden = true; }
    };

    function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }

    /* ---------- draft ---------- */

    Wizard.prototype.draftControls = function () {
        return qsa('input, select, textarea', this.form).filter(function (c) {
            if (c.type === 'file' || c.type === 'hidden' || c.hasAttribute('data-derived') || c.name === '_token') return false;
            return c.name || c.dataset.draft;
        });
    };

    Wizard.prototype.queueSave = function () {
        if (this.edit) return;                              // editing a saved record: no local drafts
        var self = this; clearTimeout(this.saveTimer);
        this.setSaveState('Saving...');
        this.saveTimer = setTimeout(function () { self.saveDraft(); }, 700);
    };

    Wizard.prototype.setSaveState = function (txt, ok) {
        var s = qs('[data-savestate] span', this.root), r = qs('[data-rail-save]', this.root);
        if (s) s.textContent = txt;
        if (r && ok) r.textContent = txt + '. Kept on this device.';
    };

    Wizard.prototype.saveDraft = function (force) {
        if (this.edit) return;
        var fields = {}, any = false;
        this.draftControls().forEach(function (c) {
            var k = c.name || c.dataset.draft;
            if (c.classList.contains('uf-phone-code')) { fields[k] = c.value; return; }
            if (c.value && !c.disabled) { fields[k] = c.value; any = true; }
        });
        if (!any && !force) { this.setSaveState('Draft saves automatically'); return; }
        if (!this.draftId) this.draftId = Drafts.newId();   // first save of a new form creates its own draft
        var ok = Drafts.save(this.draftScope, { id: this.draftId, ts: Date.now(), step: this.cur, fields: fields });
        if (ok) this.setSaveState('Draft saved ' + new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }), true);
        else this.setSaveState('Draft could not be saved');
    };

    // Removes only the draft this form is working on; other drafts are never touched.
    Wizard.prototype.clearDraft = function () {
        if (this.draftId) Drafts.remove(this.draftScope, this.draftId);
        this.draftId = null;
        this.setSaveState('Draft saves automatically');
    };
    Wizard.prototype.hideBanner = function () { qs('[data-draft-banner]', this.root).hidden = true; };

    Wizard.prototype.offerDraft = function () {
        var items = Drafts.list(this.draftScope), banner = qs('[data-draft-banner]', this.root);
        var want = new URLSearchParams(location.search).get('draft');        // opened from the My drafts page
        if (want) {
            var hit = items.filter(function (d) { return d.id === want; })[0];
            if (hit) { this.restoreDraft(hit.id); return; }
            toast('warning', UMSC_T('That draft is no longer on this device'));
        }
        if (!items.length) return;
        qs('[data-draft-title]', this.root).textContent = items.length === 1 ? UMSC_T('You have an unfinished draft') : 'You have ' + items.length + ' unfinished drafts';
        qs('[data-draft-when]', this.root).textContent = 'Latest: ' + (items[0].label || 'Untitled draft') + ', saved ' + when(items[0].ts);
        qs('[data-draft-restore]', this.root).textContent = items.length === 1 ? 'Resume' : UMSC_T('Choose draft');
        banner.hidden = false;
    };

    // Lists every draft for this form so the officer chooses which one to continue (or delete).
    Wizard.prototype.pickDraft = function () {
        var self = this, items = Drafts.list(this.draftScope);
        if (!items.length) { this.hideBanner(); return; }
        if (!window.Swal) { this.restoreDraft(items[0].id); return; }
        var rows = function () {
            return Drafts.list(self.draftScope).map(function (d) {
                return '<div class="uf-dpick-row" data-id="' + esc(d.id) + '"><div class="uf-dpick-txt"><b>' + esc(d.label || 'Untitled draft') + '</b>' +
                    '<small>Step ' + (d.step || 1) + ' &middot; saved ' + esc(when(d.ts)) + '</small></div>' +
                    '<button type="button" class="swal2-confirm swal2-styled" data-act="resume">Resume</button>' +
                    '<button type="button" class="swal2-deny swal2-styled" data-act="delete" title="Delete this draft">Delete</button></div>';
            }).join('');
        };
        window.Swal.fire({
            title: UMSC_T('Your unfinished drafts'), html: '<div class="uf-dpick">' + rows() + '</div>',
            showConfirmButton: false, showCancelButton: true, cancelButtonText: UMSC_T('Start a new one'), width: 560,
            didOpen: function (el) {
                var box = qs('.uf-dpick', el);
                box.addEventListener('click', function (e) {
                    var b = e.target.closest('button[data-act]'); if (!b) return;
                    var id = b.closest('.uf-dpick-row').dataset.id;
                    if (b.dataset.act === 'resume') { window.Swal.close(); self.restoreDraft(id); return; }
                    self.confirmDiscard(id).then(function (done) {
                        if (!done) { self.pickDraft(); return; }          // cancelled: show the list again
                        if (Drafts.list(self.draftScope).length) self.pickDraft(); else self.hideBanner();
                    });
                });
            }
        }).then(function (r) { if (r.dismiss === window.Swal.DismissReason.cancel) self.hideBanner(); });
    };

    // "Are you sure?" before a draft is deleted, resolves true when it was deleted.
    Wizard.prototype.confirmDiscard = function (id) {
        var self = this, d = Drafts.get(this.draftScope, id);
        var go = function () { Drafts.remove(self.draftScope, id); if (self.draftId === id) self.draftId = null; toast('info', UMSC_T('Draft deleted')); return true; };
        if (!window.Swal) return Promise.resolve(confirm(UMSC_T('Delete this draft permanently?')) ? go() : false);
        return window.Swal.fire({
            title: UMSC_T('Delete this draft?'), icon: 'warning',
            html: 'The information entered for <b>' + esc(d ? d.label : 'this draft') + '</b> will be removed from this device and cannot be recovered.',
            showCancelButton: true, confirmButtonText: UMSC_T('Yes, delete it'), cancelButtonText: UMSC_T('Keep it'),
            confirmButtonColor: '#d33', focusCancel: true
        }).then(function (r) { return r.isConfirmed ? go() : false; });
    };

    Wizard.prototype.restoreDraft = function (id) {
        var self = this, d = Drafts.get(this.draftScope, id);
        if (!d) return;
        this.draftId = d.id;                                 // further edits update this same draft
        (this.locReady || Promise.resolve()).then(function () {
            self.beforeFill(Object.keys(d.fields), d.fields);
            self.applyFields(d.fields, d.step);
            self.hideBanner();
            toast('success', UMSC_T('Draft restored. Add the photographs again.'));
        });
    };

    Wizard.prototype.applyFields = function (fields, step) {
        var self = this, d = { fields: fields, step: step };
        var run = function () {
            // controls are in DOM order, so a location group restores district > county > ... in sequence
            self.draftControls().forEach(function (c) {
                var k = c.name || c.dataset.draft;
                if (!(k in d.fields)) return;
                var v = d.fields[k];
                if (c.tagName === 'SELECT') {
                    if (c.hasAttribute('data-addable') && v === '__new__') { c.value = '__new__'; }
                    else {
                        var known = Array.prototype.some.call(c.options, function (o) { return o.value === v; });
                        if (v && !known && !c.dataset.level) return;
                        if (v && !known && c.dataset.level) {            // stored place missing from the list: keep it
                            var extra = document.createElement('option'); extra.value = v; extra.textContent = v; c.appendChild(extra);
                            c.disabled = false;
                        }
                        c.value = v;
                    }
                    refreshSelect(c);
                    if (c.dataset.level) self.cascade(c);
                    if (c.hasAttribute('data-addable')) self.toggleAddable(c);
                } else { c.value = v; }
            });
            qsa('[data-dob] input[type=date]', self.form).forEach(function (i) { self.syncDob(i); });
            qsa('[data-phone]', self.form).forEach(function (b) { self.syncPhone(b); });
            self.applyVisibility();
            qsa('[data-dowry-type]', self.form).forEach(function (i) { self.syncDowry(i, false); });
            self.updateIdLabels(); self.refreshAllRequired(); self.updateCounters(); self.updateStats();
            self.show(Math.min(d.step || 1, self.total - 1), true);
            self.root.dispatchEvent(new CustomEvent('uf:filled'));
        };
        run();
    };

    Wizard.prototype.confirmClear = function () {
        var self = this;
        var go = function () {
            self.clearDraft(); self.form.reset();
            qsa('select', self.form).forEach(function (s) { refreshSelect(s); });
            qsa('[data-level="district"]', self.form).forEach(function (s) { self.cascade(s); });
            qsa('input[type=file]', self.form).forEach(function (i) { self.renderPhoto(i); });
            self.applyVisibility();
            qsa('[data-dowry-type]', self.form).forEach(function (i) { i.dataset.mode = ''; self.syncDowry(i, false); });
            self.updateIdLabels();
            qsa('[data-field]', self.form).forEach(function (f) { self.setFieldState(f, '', false); });
            self.show(1); self.updateStats();
            self.root.dispatchEvent(new CustomEvent('uf:cleared'));
        };
        if (window.Swal) window.Swal.fire({ title: UMSC_T('Clear everything?'), text: UMSC_T('This empties the form and deletes the draft you are working on. Your other drafts are not affected.'), icon: 'warning', showCancelButton: true, confirmButtonText: UMSC_T('Clear form') }).then(function (r) { if (r.isConfirmed) go(); });
        else if (confirm(UMSC_T('Clear the form and draft?'))) go();
    };

    /* ---------- submit ---------- */

    Wizard.prototype.buildFormData = function () {
        var self = this, fd = new FormData(this.form);
        qsa('select[data-addable]', this.form).forEach(function (s) {
            if (s.value === '__new__') fd.set(s.name, self.valueOf(s));
        });
        if (!this.edit) fd.set('status', 'submitted');      // an edit never changes the workflow status
        if (this.payRef) fd.set('payment_reference', this.payRef);
        return fd;
    };

    Wizard.prototype.submit = function () {
        var self = this;
        if (this.submitting) return;
        for (var n = 1; n < this.total; n++) {
            var r = this.validateStep(n, true);
            if (!r.ok) {
                this.show(n); toast('warning', UMSC_T('Please fix the highlighted fields first'));
                var f = r.first; setTimeout(function () { if (f) { f.scrollIntoView({ block: 'center', behavior: 'smooth' }); try { f.focus({ preventScroll: true }); } catch (e) {} } }, 120);
                return;
            }
        }
        var send = function () { self.send(); };
        var ask = this.edit
            ? { title: UMSC_T('Save these changes?'), text: UMSC_T('The record will be updated with the details on this page.'), confirmButtonText: UMSC_T('Yes, save changes') }
            : { title: UMSC_T('Submit this application?'), text: UMSC_T('Please confirm the details on this page are correct.'), confirmButtonText: UMSC_T('Yes, submit') };
        if (this.payModule && !this.payRef) {
            ask = { title: UMSC_T('Continue to payment?'), text: UMSC_T('The fee is paid by mobile money. The application is submitted only after the payment is confirmed.'), confirmButtonText: UMSC_T('Yes, continue to payment') };
        }
        if (window.Swal) window.Swal.fire({ title: ask.title, text: ask.text, icon: 'question', showCancelButton: true, confirmButtonText: ask.confirmButtonText }).then(function (r) { if (r.isConfirmed) send(); });
        else send();
    };

    Wizard.prototype.setBusy = function (on) {
        var b = qs('[data-submit]', this.root);
        this.submitting = on; b.disabled = on;
        qs('.spinner-border', b).classList.toggle('d-none', !on);
        qs('[data-submit-text]', b).textContent = on ? (this.edit ? UMSC_T('Saving...') : 'Submitting...') : this.submitLabel;
        qsa('[data-prev], [data-next]', this.root).forEach(function (x) { x.disabled = on; });
    };

    // New applications that carry a fee: collect and verify the payment first, then post the form with its reference.
    Wizard.prototype.send = function () {
        var self = this;
        if (!this.payModule || this.payRef) return this.post();
        if (!window.UMSCPayment) return this.fail('Payment is unavailable', 'The payment screen did not load. Refresh the page; your draft is saved.');
        var token = qs('input[name=_token]', this.form);
        window.UMSCPayment.collect({
            module: this.payModule,
            amount: this.payAmount,
            token: token ? token.value : '',
            initiateUrl: this.root.dataset.paymentInitiateUrl,
            statusUrl: this.root.dataset.paymentStatusUrl,
            unclaimedUrl: this.root.dataset.paymentUnclaimedUrl,
            payerName: this.guessPayerName()
        }).then(function (ref) { self.payRef = ref; self.post(); }, function () { /* closed without paying: stay on the review step */ });
    };

    // Pre-fills the payer's name from the first "name" summary on the form (the officer can change it).
    Wizard.prototype.guessPayerName = function () {
        var a = qs('[name="groom_given_name"]', this.form), b = qs('[name="groom_surname"]', this.form);
        if (a && a.value) return (a.value + ' ' + (b ? b.value : '')).trim();
        var n = qs('[name="applicant_name"], [name="full_name"], [name="given_name"]', this.form);
        return n && n.value ? n.value.trim() : '';
    };

    Wizard.prototype.post = function () {
        var self = this, token = qs('input[name=_token]', this.form);
        this.setBusy(true);
        var L = window.UMSCLoader, lt = L ? L.show(this.edit ? UMSC_T('Saving your changes...') : UMSC_T('Submitting application...'), 'Please do not close or refresh this page.') : null;
        var done = function () { if (L) L.hide(lt); };
        fetch(this.form.action, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': token ? token.value : '', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: this.buildFormData(),
            loader: false,                                  // the wizard shows its own loader
            credentials: 'same-origin'
        }).then(function (res) {
            return res.json().catch(function () { return {}; }).then(function (json) { return { res: res, json: json }; });
        }).then(function (o) {
            self.setBusy(false); done();
            if (o.res.status === 422) return self.showServerErrors(o.json.errors || {}, o.json.message);
            if (o.res.status === 402) {                         // payment missing, used or not confirmed yet
                if (o.json.code !== 'payment_not_confirmed') self.payRef = null;
                return self.fail('Payment needed', o.json.message || 'Payment is required before this application can be submitted.');
            }
            if (o.res.status === 419) return self.fail('Your session expired', 'Your draft is saved on this device. Refresh the page, sign in if asked, then press Restore.');
            if (!o.res.ok || o.json.success === false) return self.fail('Submission failed', (o.json.message || 'Something went wrong. Your draft is still saved.') + (o.json.detail ? ' [' + o.json.detail + ']' : ''));
            self.submitted = true; self.dirtyFiles = false; self.clearDraft();
            var go = function () { if (self.root.dataset.redirect) window.location.href = self.root.dataset.redirect; };
            if (window.Swal) window.Swal.fire({ icon: 'success', title: self.edit ? UMSC_T('Application updated') : UMSC_T('Application submitted'), text: o.json.application_id ? 'Application ID: ' + o.json.application_id : '', confirmButtonText: 'Continue', allowOutsideClick: false }).then(function () { if (window.UMSCLoader) window.UMSCLoader.show('Opening...'); go(); });
            else go();
        }).catch(function () {
            self.setBusy(false); done();
            self.fail('No connection', 'Could not reach the server. Your draft is saved. Try again when you are back online.');
        });
    };

    Wizard.prototype.fail = function (title, text) {
        if (window.Swal) window.Swal.fire({ icon: 'error', title: title, text: text });
        else alert(title + '\n' + text);
    };

    Wizard.prototype.showServerErrors = function (errors, message) {
        var self = this, firstStep = null, firstEl = null;
        Object.keys(errors).forEach(function (name) {
            var el = qs('[name="' + name + '"]', self.form) ||
                qs('[name="' + name.replace(/\.(\w+)/g, '[$1]') + '"]', self.form);          // properties.0.type -> properties[0][type]
            if (!el) {                                                                       // an error on a whole list, e.g. "properties"
                var rep = qs('[data-repeater-error="' + name.split('.')[0] + '"]', self.form);
                if (!rep) return;
                var rp = rep.closest('.uf-panel');
                rep.textContent = errors[name][0]; rep.hidden = false;
                if (!firstEl) { firstEl = rep; firstStep = rp ? +rp.dataset.step : null; }
                return;
            }
            var f = el.closest('[data-field]'), p = el.closest('.uf-panel');
            self.setFieldState(f, errors[name][0], true);
            if (!firstEl) { firstEl = el; firstStep = p ? +p.dataset.step : null; }
        });
        if (firstStep) this.show(firstStep);
        toast('error', message || 'Please correct the highlighted fields');
        if (firstEl) setTimeout(function () { firstEl.scrollIntoView({ block: 'center', behavior: 'smooth' }); }, 150);
    };

    document.addEventListener('DOMContentLoaded', function () {
        qsa('[data-uf]').forEach(function (root) { root._wizard = new Wizard(root); });
    });
})();
