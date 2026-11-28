/* "My drafts" page: lists every unfinished form of this officer (stored by umsc-form-kit.js),
   grouped by Nikah / Divorce / Inheritance. Resume opens the form with ?draft=<id>. */
(function () {
    'use strict';
    var root = document.getElementById('drafts-root');
    if (!root || !window.UMSCDrafts) return;

    var Drafts = window.UMSCDrafts;
    var userId = root.dataset.user;
    var forms = {};
    try { forms = JSON.parse(root.dataset.forms || '{}'); } catch (e) {}
    if (Array.isArray(forms)) forms = {};
    var active = 'all';

    function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function when(ts) { return new Date(ts).toLocaleString([], { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }); }
    function load() {
        return Drafts.all(userId).filter(function (x) { return forms[x.type] && x.scope.indexOf('-edit-') === -1; });
    }

    function render() {
        var all = load(), tabs = document.getElementById('drafts-tabs'), body = document.getElementById('drafts-body');
        var counts = { all: all.length };
        Object.keys(forms).forEach(function (k) { counts[k] = all.filter(function (x) { return x.type === k; }).length; });
        if (active !== 'all' && !forms[active]) active = 'all';

        var t = '<li class="nav-item"><button class="nav-link ' + (active === 'all' ? 'active' : '') + '" data-tab="all">All <span class="badge bg-label-secondary ms-1">' + counts.all + '</span></button></li>';
        Object.keys(forms).forEach(function (k) {
            t += '<li class="nav-item"><button class="nav-link ' + (active === k ? 'active' : '') + '" data-tab="' + k + '"><i class="bx ' + esc(forms[k].icon) + ' me-1"></i>' +
                esc(forms[k].title) + ' <span class="badge bg-label-secondary ms-1">' + counts[k] + '</span></button></li>';
        });
        tabs.innerHTML = t;

        var rows = all.filter(function (x) { return active === 'all' || x.type === active; })
            .sort(function (a, b) { return b.draft.ts - a.draft.ts; });
        body.innerHTML = rows.map(function (x) {
            var f = forms[x.type], d = x.draft;
            return '<tr data-scope="' + esc(x.scope) + '" data-id="' + esc(d.id) + '">' +
                '<td class="ps-4 fw-semibold">' + esc(d.label || 'Untitled draft') + '</td>' +
                '<td><i class="bx ' + esc(f.icon) + ' me-1"></i>' + esc(f.title) + '</td>' +
                '<td>Reached step ' + (d.step || 1) + '</td>' +
                '<td>' + esc(when(d.ts)) + '</td>' +
                '<td class="text-end pe-4">' +
                '<a class="btn btn-sm btn-primary me-1" href="' + esc(f.url) + '?draft=' + encodeURIComponent(d.id) + '">Resume</a>' +
                '<button class="btn btn-sm btn-outline-danger" data-delete>Delete</button></td></tr>';
        }).join('');
        document.getElementById('drafts-empty').hidden = rows.length > 0;
    }

    function confirmDelete(scope, id) {
        var d = Drafts.get(scope, id), label = d ? d.label : 'this draft';
        var go = function () { Drafts.remove(scope, id); render(); };
        if (!window.Swal) { if (confirm('Delete this draft permanently?')) go(); return; }
        window.Swal.fire({
            title: 'Delete this draft?', icon: 'warning',
            html: 'The information entered for <b>' + esc(label) + '</b> will be removed from this device and cannot be recovered.',
            showCancelButton: true, confirmButtonText: 'Yes, delete it', cancelButtonText: 'Keep it',
            confirmButtonColor: '#d33', focusCancel: true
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
