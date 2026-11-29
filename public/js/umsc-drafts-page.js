window.UMSC_T = window.UMSC_T || function (s) { return s; };
/* "My drafts" page: lists every unfinished form of this officer (stored by umsc-form-kit.js),
   grouped by service. Resume opens the form with ?draft=<id>.
   Markup and styling come from drafts/index.blade.php + umsc-module-list.css + umsc-drafts.css. */
(function () {
    'use strict';
    var root = document.getElementById('drafts-root');
    if (!root || !window.UMSCDrafts) return;

    var Drafts = window.UMSCDrafts;
    var DAY = 864e5, TTL_DAYS = 30, LOW_DAYS = 5;
    var userId = root.dataset.user;
    var forms = {};
    try { forms = JSON.parse(root.dataset.forms || '{}'); } catch (e) {}
    if (Array.isArray(forms)) forms = {};
    var active = 'all';

    function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function when(ts) { return new Date(ts).toLocaleString([], { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }); }
    function daysLeft(ts) { return Math.max(0, Math.ceil(TTL_DAYS - (Date.now() - ts) / DAY)); }
    function plural(n, word) { return n + ' ' + word + (n === 1 ? '' : 's'); }
    function el(id) { return document.getElementById(id); }

    function load() {
        return Drafts.all(userId).filter(function (x) { return forms[x.type] && x.scope.indexOf('-edit-') === -1; });
    }

    function renderTabs(all) {
        var counts = { all: all.length };
        Object.keys(forms).forEach(function (k) { counts[k] = all.filter(function (x) { return x.type === k; }).length; });
        if (active !== 'all' && !forms[active]) active = 'all';

        var html = '<button type="button" class="ml-tab ' + (active === 'all' ? 'is-on' : '') + '" data-tab="all"' +
            (active === 'all' ? ' aria-current="true"' : '') + '><i class="bx bx-layer" aria-hidden="true"></i>All <span class="n">' + counts.all + '</span></button>';
        Object.keys(forms).forEach(function (k) {
            html += '<button type="button" class="ml-tab ' + (active === k ? 'is-on' : '') + '" data-tab="' + esc(k) + '"' +
                (active === k ? ' aria-current="true"' : '') + '><i class="bx ' + esc(forms[k].icon) + '" aria-hidden="true"></i>' +
                esc(forms[k].title) + ' <span class="n">' + counts[k] + '</span></button>';
        });
        el('drafts-tabs').innerHTML = html;
    }

    function renderRow(x) {
        var f = forms[x.type], d = x.draft, left = daysLeft(d.ts);
        return '<tr data-scope="' + esc(x.scope) + '" data-id="' + esc(d.id) + '">' +
            '<td><div class="ml-ref" style="--c:' + esc(f.color || '#136a3b') + '">' +
                '<span class="ml-ref-ico"><i class="bx ' + esc(f.icon) + '"></i></span>' +
                '<div><span class="ml-name dr-name">' + esc(d.label || 'Untitled draft') + '</span><small>' + esc(f.title) + ' application</small></div>' +
            '</div></td>' +
            '<td><span class="ml-pill s-other">Reached step ' + (d.step || 1) + '</span></td>' +
            '<td><div class="ml-when"><b>' + esc(when(d.ts)) + '</b>' +
                '<span class="dr-left ' + (left <= LOW_DAYS ? 'is-low' : '') + '"><i class="bx bx-timer"></i>' + esc(plural(left, 'day')) + ' left</span></div></td>' +
            '<td><div class="ml-acts">' +
                '<a class="dr-btn dr-btn--resume" href="' + esc(f.url) + '?draft=' + encodeURIComponent(d.id) + '"><i class="bx bx-play-circle"></i>Resume</a>' +
                '<button type="button" class="dr-btn dr-btn--delete" data-delete><i class="bx bx-trash"></i>Delete</button>' +
            '</div></td></tr>';
    }

    function render() {
        var all = load();
        renderTabs(all);

        var rows = all.filter(function (x) { return active === 'all' || x.type === active; })
            .sort(function (a, b) { return b.draft.ts - a.draft.ts; });

        el('drafts-body').innerHTML = rows.map(renderRow).join('');

        // banner counters + card header
        el('dr-total').textContent = all.length;
        el('dr-expiring').textContent = all.filter(function (x) { return daysLeft(x.draft.ts) <= LOW_DAYS; }).length;
        el('dr-card-title').textContent = active === 'all' ? UMSC_T('All drafts') : forms[active].title + ' drafts';
        el('dr-card-count').textContent = plural(rows.length, 'draft');

        // empty state
        var empty = el('drafts-empty');
        empty.hidden = rows.length > 0;
        root.querySelector('.ml-scroll').hidden = rows.length === 0;
        if (rows.length === 0) {
            el('dr-empty-title').textContent = active === 'all' ? UMSC_T('No unfinished drafts') : 'No ' + forms[active].title + ' drafts';
            el('dr-empty-text').textContent = UMSC_T('When you leave an application half-way, it is saved here automatically so you can finish it later.');
        }
    }

    function confirmDelete(scope, id) {
        var d = Drafts.get(scope, id), label = d ? d.label : 'this draft';
        var go = function () { Drafts.remove(scope, id); render(); if (window.UMSC && window.UMSC.toast) window.UMSC.toast('success', UMSC_T('Draft deleted.')); };
        if (!window.Swal) { if (confirm(UMSC_T('Delete this draft permanently?'))) go(); return; }
        window.Swal.fire({
            title: UMSC_T('Delete this draft?'), icon: 'warning',
            html: 'The information entered for <b>' + esc(label) + '</b> will be removed from this device and cannot be recovered.',
            showCancelButton: true, confirmButtonText: UMSC_T('Yes, delete it'), cancelButtonText: UMSC_T('Keep it'),
            confirmButtonColor: '#dc2626', focusCancel: true
        }).then(function (r) { if (r.isConfirmed) go(); });
    }

    root.addEventListener('click', function (e) {
        var tab = e.target.closest('[data-tab]');
        if (tab) { active = tab.dataset.tab; render(); return; }
        var del = e.target.closest('[data-delete]');
        if (del) { var tr = del.closest('tr'); confirmDelete(tr.dataset.scope, tr.dataset.id); }
    });

    render();
})();
