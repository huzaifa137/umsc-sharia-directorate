window.UMSC_T = window.UMSC_T || function (s) { return s; };
/* Roles & privileges page: role switcher, compare view and the role editor modal.
   Data comes from window.UMSC_ROLES ({ roles, urls }) written by the page. Needs Bootstrap's Modal and UMSC (umsc-ui.js). */
(function () {
    'use strict';
    // bootstrap.js and umsc-ui.js are loaded in the footer, after the page content, so wait for them.
    function start() {
    var cfg = window.UMSC_ROLES || { roles: {}, urls: {} };
    var $ = function (id) { return document.getElementById(id); };
    var all = function (sel, root) { return [].slice.call((root || document).querySelectorAll(sel)); };
    var meta = document.querySelector('meta[name="csrf-token"]');
    var csrf = meta ? meta.content : '';

    /* ---------- view switch + role selection ---------- */
    all('.adm-tab[data-view]').forEach(function (t) {
        t.addEventListener('click', function () {
            all('.adm-tab[data-view]').forEach(function (x) { x.classList.toggle('is-active', x === t); x.setAttribute('aria-selected', x === t); });
            var detail = t.dataset.view === 'detail';
            if ($('view-detail')) $('view-detail').hidden = !detail;
            if ($('view-compare')) $('view-compare').hidden = detail;
        });
    });
    all('.adm-roleitem').forEach(function (b) {
        b.addEventListener('click', function () {
            all('.adm-roleitem').forEach(function (x) { x.classList.toggle('is-active', x === b); });
            all('.adm-pane').forEach(function (p) { p.hidden = p.dataset.pane !== b.dataset.role; });
        });
    });

    /* ---------- role editor ---------- */
    var modalEl = $('roleModal');
    if (!modalEl) return;
    var modal = bootstrap.Modal.getOrCreateInstance(modalEl);
    var form = $('roleForm');
    var f = { id: $('roleId'), name: $('roleName'), scope: $('roleDataScope'), desc: $('roleDescription'), color: $('roleColor'), level: $('roleLevel') };
    var fixedFields = [f.name, f.scope, f.level];
    var boxes = all('.permission-checkbox');
    var snapshot = '';
    var saving = false;

    function selected() { return boxes.filter(function (c) { return c.checked; }).map(function (c) { return parseInt(c.value, 10); }); }
    function state() {
        return JSON.stringify([f.name.value.trim(), f.scope.value, f.desc.value.trim(), f.color.value, String(f.level.value), selected().sort()]);
    }
    function dirty() { return state() !== snapshot; }
    function updateCount() { var n = $('permCount'); if (n) n.textContent = selected().length; }
    function clearErrors() {
        all('.is-invalid', form).forEach(function (el) { el.classList.remove('is-invalid'); });
        all('[data-err]', form).forEach(function (el) { el.textContent = ''; });
    }
    function showErrors(errors) {
        var first = null;
        Object.keys(errors || {}).forEach(function (key) {
            var slot = form.querySelector('[data-err="' + key + '"]');
            var input = form.querySelector('[name="' + key + '"]');
            if (slot) slot.textContent = errors[key][0];
            if (input) { input.classList.add('is-invalid'); first = first || input; }
        });
        if (first) { first.focus(); first.scrollIntoView({ block: 'center', behavior: 'smooth' }); }
    }

    function reset() {
        form.reset(); clearErrors();
        f.id.value = '';
        $('roleModalTitle').textContent = UMSC_T('New role');
        $('systemRoleNotice').classList.add('d-none');
        fixedFields.forEach(function (el) { el.disabled = false; });
        boxes.forEach(function (c) { c.checked = false; });
        if ($('permSearch')) { $('permSearch').value = ''; filter(''); }
    }
    function populate(role) {
        f.id.value = role.id; f.name.value = role.name; f.scope.value = role.data_scope;
        f.desc.value = role.description || ''; f.color.value = role.color || '#136a3b'; f.level.value = role.level;
        boxes.forEach(function (c) {
            c.checked = !!role.full_access || (role.permissions || []).some(function (p) { return p.id == c.value; });
        });
        $('systemRoleNotice').classList.toggle('d-none', !role.is_system);
        fixedFields.forEach(function (el) { el.disabled = !!role.is_system; });
    }
    function open(role) {
        reset();
        if (role) { $('roleModalTitle').textContent = UMSC_T('Edit role'); populate(role); }
        updateCount();
        snapshot = state();
        modal.show();
        setTimeout(function () { var mb = modalEl.querySelector('.modal-body'); if (mb) mb.scrollTop = 0; if (f.name && !f.name.disabled) f.name.focus(); }, 200);
    }

    /* Unsaved changes: closing the editor with edits asks first, so a long privilege selection is never lost by accident. */
    var confirming = false;
    modalEl.addEventListener('hide.bs.modal', function (e) {
        if (saving || confirming || !dirty()) return;
        e.preventDefault();
        confirming = true;
        UMSC.confirm({ title: UMSC_T('Discard your changes?'), text: UMSC_T('You have unsaved changes to this role.'), confirmText: 'Discard', danger: true }).then(function (ok) {
            confirming = false;
            if (ok) { snapshot = state(); modal.hide(); }
        });
    });
    window.addEventListener('beforeunload', function (e) { if (modalEl.classList.contains('show') && dirty() && !saving) { e.preventDefault(); e.returnValue = ''; } });

    var openBtn = $('openCreateRoleBtn');
    if (openBtn) openBtn.addEventListener('click', function () { open(null); });
    all('.edit-role-btn').forEach(function (b) { b.addEventListener('click', function () { open(cfg.roles[b.dataset.id]); }); });

    /* ---------- privilege picker ---------- */
    var free = function (c) { return !c.disabled; };
    $('selectAllPerms').addEventListener('click', function () { boxes.filter(free).forEach(function (c) { c.checked = true; }); updateCount(); });
    $('deselectAllPerms').addEventListener('click', function () { boxes.filter(free).forEach(function (c) { c.checked = false; }); updateCount(); });
    all('.select-all-link').forEach(function (a) {
        a.addEventListener('click', function (e) {
            e.preventDefault();
            var group = boxes.filter(function (c) { return c.dataset.module === a.dataset.module && free(c); });
            var every = group.every(function (c) { return c.checked; });
            group.forEach(function (c) { c.checked = !every; });
            updateCount();
        });
    });
    boxes.forEach(function (c) { c.addEventListener('change', updateCount); });

    function filter(q) {
        q = (q || '').trim().toLowerCase();
        var any = false;
        all('[data-group]').forEach(function (g) {
            var shown = 0;
            all('.form-check', g).forEach(function (row) {
                var hit = !q || row.textContent.toLowerCase().indexOf(q) !== -1;
                row.hidden = !hit; if (hit) shown++;
            });
            g.hidden = !shown; if (shown) any = true;
        });
        var none = $('permNoMatch'); if (none) none.classList.toggle('d-none', any);
    }
    if ($('permSearch')) $('permSearch').addEventListener('input', function () { filter(this.value); });

    /* ---------- delete ---------- */
    all('.delete-role-btn').forEach(function (b) {
        b.addEventListener('click', function () {
            UMSC.confirm({ title: 'Delete "' + b.dataset.name + '"?', text: 'This cannot be undone. Accounts must be moved to another role first.', confirmText: UMSC_T('Delete role'), danger: true }).then(function (ok) {
                if (!ok) return;
                request('DELETE', cfg.urls.base + '/' + b.dataset.id).then(function (o) {
                    if (o.d.status) { UMSC.toast('success', o.d.message); setTimeout(function () { location.reload(); }, 600); }
                    else UMSC.toast('error', o.d.message || 'Unable to delete role.');
                });
            });
        });
    });

    /* ---------- save ---------- */
    function request(method, url, body) {
        var opts = { method: method, headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' };
        if (body) { opts.headers['Content-Type'] = 'application/json'; opts.body = JSON.stringify(body); }
        return fetch(url, opts).then(function (r) {
            return r.json().catch(function () { return {}; }).then(function (d) {
                if (r.status === 419) d = { status: false, message: UMSC_T('Your session expired. Reload the page and try again.') };
                else if (r.status >= 500) d = { status: false, message: UMSC_T('Something went wrong on the server. Please try again.') };
                return { r: r, d: d };
            });
        }).catch(function () { return { r: null, d: { status: false, message: UMSC_T('Network problem. Check your connection and try again.') } }; });
    }

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (saving) return;
        clearErrors();
        var name = f.name.value.trim();
        if (!f.name.disabled && name.length < 3) { showErrors({ name: ['Enter a role name of at least 3 characters.'] }); return; }

        var id = f.id.value, btn = $('roleSubmitBtn');
        var payload = {
            name: f.name.disabled ? cfg.roles[id].name : name,
            description: f.desc.value.trim(),
            data_scope: f.scope.disabled ? cfg.roles[id].data_scope : f.scope.value,
            level: f.level.disabled ? cfg.roles[id].level : (parseInt(f.level.value, 10) || 1),
            color: f.color.value,
            permissions: selected()
        };
        saving = true; UMSC.busy(btn, true, 'Saving…');
        request(id ? 'PUT' : 'POST', id ? cfg.urls.base + '/' + id : cfg.urls.store, payload).then(function (o) {
            saving = false; UMSC.busy(btn, false);
            if (o.d.status) { snapshot = state(); modal.hide(); UMSC.toast('success', o.d.message); setTimeout(function () { location.reload(); }, 600); return; }
            if (o.r && o.r.status === 422 && o.d.errors) { showErrors(o.d.errors); UMSC.toast('error', UMSC_T('Please correct the highlighted fields.')); return; }
            UMSC.toast('error', o.d.message || 'Unable to save the role.');
        });
    });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
