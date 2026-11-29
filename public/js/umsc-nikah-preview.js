window.UMSC_T = window.UMSC_T || function (s) { return s; };
/* Nikah application preview (eye icon). One shared dialog for every Nikah list page.
   Capture phase on purpose: it replaces the legacy modal handlers. Reads the stored record
   from GET /nikah/applications/{id} and lays it out in the same order as the registration form. */
(function () {
    'use strict';

    var root, body, headTitle, headSub, headBadge, actions, lastFocus, reqId = 0;
    var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
    var has = function (v) { return v !== null && v !== undefined && String(v).trim() !== ''; };
    var val = function (v) { return has(v) ? '<span>' + esc(String(v).trim()) + '</span>' : '<span class="np-nil">Not provided</span>'; };
    var region;
    try { region = new Intl.DisplayNames(['en'], { type: 'region' }); } catch (e) { region = null; }

    function country(code) { if (!has(code)) return ''; try { return (region && region.of(String(code).toUpperCase())) || code; } catch (e) { return code; } }

    function dob(r, p) {
        var d = r[p + '_day_date_of_birth'], m = r[p + '_month_date_of_birth'], y = r[p + '_year_date_of_birth'];
        if (!has(d) || !has(m) || !has(y)) return '';
        var dt = new Date(+y, +m - 1, +d); if (isNaN(dt)) return d + '/' + m + '/' + y;
        var now = new Date(), age = now.getFullYear() - dt.getFullYear();
        if (now < new Date(now.getFullYear(), dt.getMonth(), dt.getDate())) age--;
        return dt.toLocaleDateString('en-GB', { day: 'numeric', month: 'long', year: 'numeric' }) + ' (' + age + ' years)';
    }

    function phone(v) {
        if (!has(v)) return '';
        var s = String(v).trim();
        var m = /^\+256(\d{3})(\d{6})$/.exec(s);
        return m ? '+256 ' + m[1] + ' ' + m[2] : s;
    }

    function place(parts) { return parts.filter(has).join(', '); }

    function idLabel(r, p) {
        var t = r[p + '_id_type'], foreign = has(r[p + '_country']) && r[p + '_country'] !== 'UG';
        if (!foreign) return 'National ID (NIN)';
        var map = { passport: UMSC_T('Passport number'), refugee_id: UMSC_T('Refugee ID number'), residence_permit: UMSC_T('Residence permit number') };
        return t === 'other' ? (r[p + '_id_type_other'] || 'ID number') : (map[t] || 'ID number');
    }

    function money(r) {
        if (!has(r.dowery_specify)) return '';
        if (r.dowery_type === 'cash') {
            var n = parseInt(String(r.dowery_specify).replace(/\D/g, ''), 10);
            return isNaN(n) ? r.dowery_specify : 'UGX ' + n.toLocaleString('en-US');
        }
        return r.dowery_specify;
    }

    function photoUrl(path) { return has(path) ? '/storage/' + String(path).replace(/^\/+/, '') : ''; }

    function rows(list) {
        return '<dl class="np-dl">' + list.map(function (x) {
            return '<div class="np-row' + (x[2] ? ' np-wide' : '') + '"><dt>' + esc(x[0]) + '</dt><dd>' + val(x[1]) + '</dd></div>';
        }).join('') + '</dl>';
    }

    function card(title, icon, inner, cls) {
        return '<section class="np-card ' + (cls || '') + '"><h3><i class="bx ' + icon + '"></i>' + esc(title) + '</h3>' + inner + '</section>';
    }

    function initials(r, p) { return ((r[p + '_given_name'] || '').charAt(0) + (r[p + '_surname'] || '').charAt(0)).toUpperCase() || '?'; }

    function spouse(r, p, label, icon) {
        var name = place([r[p + '_given_name'], r[p + '_surname']]).replace(/, /g, ' ');
        var img = photoUrl(r[p + '_photo_path']);
        var nin = p === 'groom' ? r.groomNIN : r.brideNIN;
        return '<section class="np-card np-spouse np-' + p + '">' +
            '<div class="np-spouse__top">' +
                '<div class="np-photo">' + (img ? '<img src="' + esc(img) + '" alt="' + esc(label + ' photograph') + '" loading="lazy" onerror="this.parentNode.classList.add(\'is-empty\');this.remove()">' : '') + '<b>' + esc(initials(r, p)) + '</b></div>' +
                '<div><span class="np-role"><i class="bx ' + icon + '"></i>' + esc(label) + '</span><h3 class="np-name">' + esc(name || 'Not provided') + '</h3>' +
                '<span class="np-sub">' + esc(country(r[p + '_country']) || '') + (has(r[p + '_tribe']) ? ' · ' + esc(r[p + '_tribe']) : '') + '</span></div>' +
            '</div>' +
            rows([
                ['Date of birth', dob(r, p)],
                [idLabel(r, p), nin],
                ['Telephone', phone(r[p + '_telephone'])],
                ['Email', r[p + '_email']],
                ['Residence', place([r[p + '_village'], r[p + '_parish'], r[p + '_sub_county'], r[p + '_county'], r[p + '_district']]), true],
                ['Plot number', r[p + '_plot']]
            ]) + '</section>';
    }

    function parent(r, title, f) {
        var alive = f.status && r[f.status];
        var name = place([r[f.given], r[f.surname]]).replace(/, /g, ' ');
        return '<section class="np-card np-mini"><h4>' + esc(title) +
            (has(alive) ? '<em class="np-tag ' + (alive === 'Deceased' ? 'is-dead' : 'is-alive') + '">' + esc(alive) + '</em>' : '') + '</h4>' +
            '<div class="np-mini__name">' + val(name) + '</div>' +
            rows([['NIN', r[f.nin]], ['Tribe', r[f.tribe]], ['District', r[f.district]]]) + '</section>';
    }

    function witness(r, i, side) {
        var p = 'witness' + i, name = place([r[p + '_given_name'], r[p + '_surname']]).replace(/, /g, ' ');
        return '<section class="np-card np-mini"><h4>Male witness ' + i + '<em class="np-tag">' + esc(side) + '</em></h4>' +
            '<div class="np-mini__name">' + val(name) + '</div>' +
            rows([['NIN', r[p + '_nin']], ['Telephone', phone(r[p + '_telephone'])], ['Address', place([r[p + '_address'], r[p + 'District']])]]) + '</section>';
    }

    function statusInfo(s) {
        s = String(s || '').toLowerCase();
        if (s === 'approved') return ['ok', 'Approved'];
        if (s === 'rejected') return ['bad', 'Rejected'];
        return ['warn', 'Pending'];
    }

    function build(r) {
        var groomName = place([r.groom_given_name, r.groom_surname]).replace(/, /g, ' '),
            brideName = place([r.bride_given_name, r.bride_surname]).replace(/, /g, ' ');
        var st = statusInfo(r.status);
        headTitle.textContent = (groomName || 'Groom') + '  &  ' + (brideName || 'Bride');
        headSub.innerHTML = '<span class="np-ref">' + esc(r.application_id || '') + '</span>' +
            (r.created_at ? '<span>Registered ' + esc(new Date(r.created_at).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })) + '</span>' : '');
        headBadge.className = 'np-badge np-badge--' + st[0]; headBadge.textContent = st[1];

        var parents = [
            ['Groom\'s father', { status: 'groomFatherStatus', given: 'groom_father_given_name', surname: 'groom_father_surname', nin: 'groom_father_nin', tribe: 'groomFatherTribe', district: 'groomFatherDistrict' }],
            ['Groom\'s mother', { status: 'groomMotherStatus', given: 'groom_mother_given_name', surname: 'groom_mother_surname', nin: 'groomMotherNIN', tribe: 'groomMotherTribe', district: 'groomMotherDistrict' }],
            ['Bride\'s father', { status: 'brideFatherStatus', given: 'bride_father_given_name', surname: 'bride_father_surname', nin: 'brideFatherNIN', tribe: 'brideFatherTribe', district: 'brideFatherDistrict' }],
            ['Bride\'s mother', { status: 'brideMotherStatus', given: 'bride_mother_given_name', surname: 'bride_mother_surname', nin: 'brideMotherNIN', tribe: 'brideMotherTribe', district: 'brideMotherDistrict' }]
        ];

        var dowry = money(r), isCash = r.dowery_type === 'cash';
        body.innerHTML =
            '<div class="np-couple">' + spouse(r, 'groom', 'Groom', 'bx-male') + spouse(r, 'bride', 'Bride', 'bx-female') + '</div>' +
            '<h2 class="np-h"><i class="bx bx-book-heart"></i>Marriage</h2>' +
            '<div class="np-marriage">' +
                '<div class="np-dowry"><span>' + (isCash ? UMSC_T('Dowry (cash)') : r.dowery_type === 'asset' ? UMSC_T('Dowry (asset)') : 'Dowry') + '</span><b>' + (has(dowry) ? esc(dowry) : '<i class="np-nil">Not provided</i>') + '</b></div>' +
                card('Officiating', 'bx-building', rows([['Imam in charge', r.imam_name], ['Masjid', r.masjid_name]]), 'np-flat') +
            '</div>' +
            '<h2 class="np-h"><i class="bx bx-group"></i>Parents</h2><div class="np-grid4">' +
                parents.map(function (x) { return parent(r, x[0], x[1]); }).join('') + '</div>' +
            '<h2 class="np-h"><i class="bx bx-id-card"></i>Witnesses</h2><div class="np-grid2">' +
                witness(r, 1, 'Groom\'s side') + witness(r, 2, 'Bride\'s side') + '</div>' +
            '<h2 class="np-h"><i class="bx bx-info-circle"></i>Registration</h2>' +
            card('Record details', 'bx-folder-open', rows([
                ['Application ID', r.application_id], ['Status', st[1]],
                ['Registered by region', r.officer_region], ['District', r.officer_district], ['County', r.officer_county],
                ['Last updated', r.updated_at ? new Date(r.updated_at).toLocaleString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '']
            ]), 'np-flat');

        var id = r.id, row = document.querySelector('.edit-application[data-id="' + id + '"]');
        actions.innerHTML =
            '<a class="np-btn" href="/records/nikah/' + esc(id) + '"><i class="bx bx-folder-open"></i>Full record</a>' +
            (row ? '<button type="button" class="np-btn" data-np-edit="' + esc(id) + '"><i class="bx bx-edit-alt"></i>Edit</button>' : '') +
            '<button type="button" class="np-btn" data-np-print><i class="bx bx-printer"></i>Print</button>';
    }

    function skeleton() {
        body.innerHTML = '<div class="np-skel"><div></div><div></div><i></i><i></i><i></i></div>';
        headTitle.textContent = UMSC_T('Loading application...'); headSub.textContent = ''; headBadge.className = 'np-badge'; headBadge.textContent = ''; actions.innerHTML = '';
    }

    function make() {
        if (root) return;
        root = document.createElement('div');
        root.className = 'np'; root.hidden = true;
        root.innerHTML =
            '<div class="np-backdrop" data-np-close></div>' +
            '<div class="np-dialog" role="dialog" aria-modal="true" aria-labelledby="np-title" tabindex="-1">' +
                '<header class="np-head"><div class="np-head__id"><h2 id="np-title"></h2><p class="np-subline"></p></div>' +
                '<span class="np-badge"></span><div class="np-actions"></div>' +
                '<button type="button" class="np-x" data-np-close aria-label="Close"><i class="bx bx-x"></i></button></header>' +
                '<div class="np-body"></div></div>';
        document.body.appendChild(root);
        body = root.querySelector('.np-body'); headTitle = root.querySelector('#np-title'); headSub = root.querySelector('.np-subline');
        headBadge = root.querySelector('.np-badge'); actions = root.querySelector('.np-actions');
        root.addEventListener('click', function (e) {
            if (e.target.closest('[data-np-close]')) return close();
            if (e.target.closest('[data-np-print]')) return window.print();
            var ed = e.target.closest('[data-np-edit]');
            if (ed) { var b = document.querySelector('.edit-application[data-id="' + ed.getAttribute('data-np-edit') + '"]'); close(); if (b) b.click(); }
        });
        document.addEventListener('keydown', function (e) { if (!root.hidden && e.key === 'Escape') close(); });
    }

    function open() { root.hidden = false; requestAnimationFrame(function () { root.classList.add('is-open'); }); document.documentElement.classList.add('np-lock'); root.querySelector('.np-dialog').focus(); }
    function close() {
        if (!root || root.hidden) return;
        reqId++; root.classList.remove('is-open'); document.documentElement.classList.remove('np-lock');
        setTimeout(function () { root.hidden = true; }, 140);
        if (lastFocus && lastFocus.focus) { try { lastFocus.focus(); } catch (e) {} }
    }

    document.addEventListener('click', function (e) {
        var btn = e.target.closest && e.target.closest('.view-application');
        if (!btn || !btn.dataset.id) return;
        e.preventDefault(); e.stopPropagation(); e.stopImmediatePropagation();
        make(); lastFocus = btn; skeleton(); open();
        var mine = ++reqId;
        fetch('/nikah/applications/' + encodeURIComponent(btn.dataset.id), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', loader: false })
            .then(function (res) { if (!res.ok) throw new Error('HTTP ' + res.status); return res.json(); })
            .then(function (r) { if (mine === reqId) build(r); })
            .catch(function () {
                if (mine !== reqId) return;
                headTitle.textContent = UMSC_T('Could not load the application');
                body.innerHTML = '<div class="np-fail"><i class="bx bx-error-circle"></i><p>The record could not be loaded. Check your connection and try again.</p>' +
                    '<button type="button" class="np-btn" data-np-retry>Try again</button></div>';
                body.querySelector('[data-np-retry]').addEventListener('click', function () { btn.click(); });
            });
    }, true);
})();
