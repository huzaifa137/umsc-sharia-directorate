/* UMSC staff shell: global search (command palette), notifications, logout.
   Vanilla JS, no globals except window.UMSCShell. Reads its settings from #umsc-shell-config.
   Language is handled entirely on the server (see config/languages.php): the page arrives
   already translated. The few messages this script renders itself are written in English and
   passed through window.UMSC_T, which the server defines when another language is active. */
(function () {
    'use strict';

    var cfgEl = document.getElementById('umsc-shell-config');
    if (!cfgEl) return;
    var cfg = cfgEl.dataset;

    /* ------------------------------------------------------------------
       1. Messages this script renders itself (English source text).
          The English strings below must be listed in config/languages.php
          => js_strings so the server can translate them.
       ------------------------------------------------------------------ */
    var EN = {
        quick_links: 'Quick links', results: 'Results', type_more: 'Type at least 2 characters to search.',
        searching: 'Searching\u2026', no_results: 'No results found.', search_failed: 'Search failed. Please try again.',
        session_expired: 'Your session has expired. Please sign in again.',
        logout_title: 'Are you sure?', logout_text: 'You will be logged out of your session.',
        logout_yes: 'Yes, log me out', logout_no: 'Cancel'
    };
    function tr(english) { return typeof window.UMSC_T === 'function' ? window.UMSC_T(english) : english; }
    function t(key) { return EN[key] === undefined ? key : tr(EN[key]); }

    /* ------------------------------------------------------------------
       3. Logout confirmation (keeps the existing SweetAlert flow)
       ------------------------------------------------------------------ */
    function initLogout() {
        var btn = document.getElementById('logout-btn');
        if (!btn) return;
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            if (!window.Swal) { window.location.href = cfg.logoutUrl; return; }
            window.Swal.fire({
                title: t('logout_title'), text: t('logout_text'), icon: 'warning',
                showCancelButton: true, confirmButtonColor: '#136a3b', cancelButtonColor: '#5d6b62',
                confirmButtonText: t('logout_yes'), cancelButtonText: t('logout_no'), reverseButtons: true
            }).then(function (r) { if (r.isConfirmed) window.location.href = cfg.logoutUrl; });
        });
    }

    /* ------------------------------------------------------------------
       4. Notifications: chat unread count (sidebar badge + bell)
       ------------------------------------------------------------------ */
    function initNotifications() {
        if (!cfg.chatUnreadUrl) return;
        var sideBadge = document.getElementById('sidebar-chat-badge');
        var bell = document.getElementById('topbar-chat-badge');
        var empty = document.getElementById('notes-empty');
        var item = document.getElementById('notes-chat');
        var count = document.getElementById('notes-chat-count');

        function render(n) {
            var txt = n > 99 ? '99+' : String(n);
            [sideBadge, bell].forEach(function (el) {
                if (!el) return;
                el.textContent = txt;
                el.classList.toggle('d-none', n <= 0);
            });
            if (empty) empty.classList.toggle('d-none', n > 0);
            if (item) item.classList.toggle('d-none', n <= 0);
            if (count) count.textContent = txt;
        }
        function refresh() {
            if (document.hidden) return;
            fetch(cfg.chatUnreadUrl, { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) { return r.json(); })
                .then(function (d) { render(d && d.status ? (parseInt(d.count, 10) || 0) : 0); })
                .catch(function () { });
        }
        refresh();
        setInterval(refresh, 15000);
        document.addEventListener('visibilitychange', function () { if (!document.hidden) refresh(); });
    }

    /* ------------------------------------------------------------------
       5. Command palette (global search over /smart-search)
       ------------------------------------------------------------------ */
    var MODULE_ROUTES = { nikah: '/records/nikah/', divorce: '/records/divorce/', inheritance: '/records/inheritance/', guardianship: '/records/guardianship/', convert: '/records/convert/', consultancy: '/consultancy/' };
    var MODULE_LABEL = { nikah: 'Nikah', divorce: 'Divorce', inheritance: 'Inheritance', guardianship: 'Guardianship', convert: 'Convert', consultancy: 'Consultancy' };
    var MODULE_ICON = { nikah: 'bx-heart-circle', divorce: 'bx-unlink', inheritance: 'bx-briefcase-alt-2', guardianship: 'bx-shield-quarter', convert: 'bx-user-plus', consultancy: 'bx-conversation' };

    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]; }); }

    function initPalette() {
        var pal = document.getElementById('shell-palette');
        var input = document.getElementById('shell-pal-input');
        var list = document.getElementById('shell-pal-list');
        var scopes = document.getElementById('shell-pal-scopes');
        if (!pal || !input || !list) return;

        var scope = '', timer = null, reqId = 0, lastFocus = null;

        function quickLinks() {
            // Harvest the sidebar, so the quick list always matches the user's permissions.
            var out = [];
            document.querySelectorAll('#layout-menu .menu-link[href]').forEach(function (a) {
                var href = a.getAttribute('href');
                if (!href || href.indexOf('javascript') === 0) return;
                var lab = a.querySelector('[data-menu-label]');
                var parent = a.closest('.menu-sub') ? a.closest('.menu-sub').parentElement.querySelector(':scope > .menu-link [data-menu-label]') : null;
                var text = (lab ? lab.textContent : a.textContent).trim();
                if (parent) text = parent.textContent.trim() + ' · ' + text;
                var icon = a.querySelector('.menu-icon') || (a.closest('.menu-sub') ? a.closest('.menu-sub').parentElement.querySelector(':scope > .menu-link .menu-icon') : null);
                var cls = icon ? (Array.prototype.find.call(icon.classList, function (c) { return c.indexOf('bx-') === 0; }) || 'bx-right-arrow-alt') : 'bx-right-arrow-alt';
                out.push({ href: href, text: text, icon: cls });
            });
            return out;
        }

        // Quick-link labels in the sidebar start with the service name ("Nikah · Dashboard").
        var SCOPE_LABEL = { nikah: 'Nikah', divorce: 'Divorce', inheritance: 'Inheritance', guardianship: 'Guardianship', convert: 'Converts', consultancy: 'Consultancy' };

        function showQuick() {
            var links = quickLinks();
            if (scope && SCOPE_LABEL[scope]) {
                links = links.filter(function (l) { return l.text.indexOf(SCOPE_LABEL[scope]) === 0; });
            }
            var title = t('quick_links') + (scope && SCOPE_LABEL[scope] ? ' \u00b7 ' + tr(SCOPE_LABEL[scope]) : '');
            var html = '<li class="s-pal-title">' + esc(title) + '</li>';
            links.forEach(function (l) {
                html += '<li class="s-pal-item"><a href="' + esc(l.href) + '"><i class="bx ' + esc(l.icon) + '"></i><span class="s-pal-main"><strong>' + esc(l.text) + '</strong></span></a></li>';
            });
            if (scope && SCOPE_LABEL[scope]) {
                html += '<li class="s-pal-note">' + esc(tr('Type at least 2 characters to search only in') + ' ' + tr(SCOPE_LABEL[scope]) + '.') + '</li>';
            }
            list.innerHTML = html;
            select(0);
        }
        function msg(text) { list.innerHTML = '<li class="s-pal-msg">' + esc(text) + '</li>'; }

        function items() { return Array.prototype.slice.call(list.querySelectorAll('.s-pal-item a')); }
        function select(i) {
            var els = items();
            els.forEach(function (a) { a.classList.remove('is-sel'); });
            if (!els.length) return;
            i = Math.max(0, Math.min(els.length - 1, i));
            els[i].classList.add('is-sel');
            els[i].scrollIntoView({ block: 'nearest' });
        }
        function selIndex() { return items().findIndex(function (a) { return a.classList.contains('is-sel'); }); }

        function open() {
            lastFocus = document.activeElement;
            pal.hidden = false;
            pal.classList.add('is-open');
            document.body.style.overflow = 'hidden';
            input.value = '';
            input.focus();
            showQuick();
        }
        function close() {
            pal.classList.remove('is-open');
            pal.hidden = true;
            document.body.style.overflow = '';
            if (lastFocus && lastFocus.focus) lastFocus.focus();
        }

        function renderResults(rows) {
            if (!rows.length) { msg(t('no_results') + (scope && SCOPE_LABEL[scope] ? ' (' + tr(SCOPE_LABEL[scope]) + ')' : '')); return; }
            var html = '<li class="s-pal-title">' + esc(t('results')) + '</li>';
            rows.forEach(function (r) {
                var base = MODULE_ROUTES[r.module];
                if (!base) return;
                var href = cfg.base.replace(/\/$/, '') + base + encodeURIComponent(r.reference_id);
                var label = tr(MODULE_LABEL[r.module] || r.module);
                var date = r.application_date ? String(r.application_date).substring(0, 10) : '';
                html += '<li class="s-pal-item"><a href="' + esc(href) + '"><i class="bx ' + (MODULE_ICON[r.module] || 'bx-file') + '"></i>' +
                    '<span class="s-pal-main"><strong>' + esc(r.application_id) + '</strong><span>' + esc(r.title || '') + (date ? ' · ' + esc(date) : '') + '</span></span>' +
                    '<span class="s-tag">' + esc(label) + '</span></a></li>';
            });
            list.innerHTML = html;
            select(0);
        }

        function run() {
            var q = input.value.trim();
            if (q.length < 2) { q.length === 0 ? showQuick() : msg(t('type_more')); return; }
            var my = ++reqId;
            msg(t('searching'));
            var token = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
            var body = new URLSearchParams();
            body.append('keyword', q); body.append('scope', scope); body.append('_token', token);
            fetch(cfg.searchUrl, {
                method: 'POST', credentials: 'same-origin',
                headers: { 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                body: body
            }).then(function (r) {
                if (r.status === 401) { throw new Error('auth'); }
                if (!r.ok) throw new Error('http');
                return r.json();
            }).then(function (rows) {
                if (my !== reqId) return;
                renderResults(Array.isArray(rows) ? rows : []);
            }).catch(function (err) {
                if (my !== reqId) return;
                msg(err && err.message === 'auth' ? t('session_expired') : t('search_failed'));
            });
        }

        input.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(run, 250); });
        input.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowDown') { e.preventDefault(); select(selIndex() + 1); }
            else if (e.key === 'ArrowUp') { e.preventDefault(); select(selIndex() - 1); }
            else if (e.key === 'Enter') { var els = items(); var i = selIndex(); if (els[i]) { e.preventDefault(); window.location.href = els[i].href; } }
        });
        if (scopes) scopes.addEventListener('click', function (e) {
            var chip = e.target.closest('.s-chip');
            if (!chip) return;
            scope = chip.getAttribute('data-scope') || '';
            scopes.querySelectorAll('.s-chip').forEach(function (c) {
                var on = c === chip;
                c.classList.toggle('is-on', on);
                c.setAttribute('aria-pressed', on ? 'true' : 'false');
            });
            input.focus();
            clearTimeout(timer);
            run();
        });
        pal.addEventListener('mousedown', function (e) { if (e.target === pal) close(); });
        list.addEventListener('mousemove', function (e) { var a = e.target.closest('.s-pal-item a'); if (a) { var els = items(); select(els.indexOf(a)); } });

        document.querySelectorAll('[data-open-search]').forEach(function (b) { b.addEventListener('click', open); });
        document.addEventListener('keydown', function (e) {
            var tag = (e.target.tagName || '').toLowerCase();
            var typing = tag === 'input' || tag === 'textarea' || tag === 'select' || e.target.isContentEditable;
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); pal.classList.contains('is-open') ? close() : open(); }
            else if (e.key === '/' && !typing && !pal.classList.contains('is-open')) { e.preventDefault(); open(); }
            else if (e.key === 'Escape' && pal.classList.contains('is-open')) { close(); }
        });
        // Mac shows the right modifier hint
        if (/Mac|iPhone|iPad/.test(navigator.platform)) {
            document.querySelectorAll('.s-search kbd').forEach(function (k) { k.textContent = '\u2318 K'; });
        }
    }

    /* 5. Refresh button (phones/tablets): spin the icon, then reload the page */
    function initReload() {
        var btn = document.getElementById('topbar-reload');
        if (!btn) return;
        btn.addEventListener('click', function () {
            if (btn.classList.contains('is-spinning')) return;
            btn.classList.add('is-spinning');
            var icon = document.getElementById('topbar-reload-icon');
            if (icon) icon.classList.add('fa-spin');
            // short pause so the spin is seen before the page goes away
            setTimeout(function () { window.location.reload(); }, 450);
        });
        // coming back via the back/forward cache: stop any frozen spin
        window.addEventListener('pageshow', function () { btn.classList.remove('is-spinning'); var i = document.getElementById('topbar-reload-icon'); if (i) i.classList.remove('fa-spin'); });
    }

    function init() { initLogout(); initNotifications(); initPalette(); initReload(); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();

    window.UMSCShell = { t: t };
})();
