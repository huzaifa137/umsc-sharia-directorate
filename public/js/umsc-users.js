window.UMSC_T = window.UMSC_T || function (s) { return s; };
/* Manage users: view and edit modals, status changes, delete, and the temporary-password reveal/copy.
   Markup: resources/views/layouts/views/users-action-modals.blade.php + admin/manage-users.blade.php.
   Config: window.UMSC_USERS = { me, base, list }. Needs Bootstrap Modal and UMSC (umsc-ui.js).
   Temporary passwords are never written into the page. They are fetched when someone asks to see or copy one. */
(function () {
    'use strict';
    // bootstrap.js and umsc-ui.js are loaded in the footer, after the page content, so wait for them.
    function start() {
    var cfg = window.UMSC_USERS || { me: 0, base: '/users', list: '/manage-users' };
    var $ = function (id) { return document.getElementById(id); };
    var all = function (sel, root) { return [].slice.call((root || document).querySelectorAll(sel)); };
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    var viewEl = $('viewUserModal'), editEl = $('editUserModal'), form = $('editUserForm');
    if (!viewEl || !editEl || !form) return;
    var viewModal = bootstrap.Modal.getOrCreateInstance(viewEl);
    var editModal = bootstrap.Modal.getOrCreateInstance(editEl);

    var STATUS = {
        10: ['Active', 'status-active'], 9: ['Suspended', 'status-suspended'],
        8: ['Locked', 'status-suspended'], 0: ['Banned', 'status-banned']
    };
    var ACTION = { 10: ['activate', 'Activate', false], 9: ['suspend', 'Suspend', false], 0: ['ban', 'Ban', true] };

    /* ---------- request helper: always JSON, with readable failures ---------- */
    function api(method, url, body) {
        var opts = { method: method, credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' } };
        if (body instanceof FormData) opts.body = body;
        else if (body) { opts.headers['Content-Type'] = 'application/json'; opts.body = JSON.stringify(body); }
        return fetch(url, opts).then(function (r) {
            if (r.redirected && /login/i.test(r.url)) return { ok: false, status: 401, data: { message: UMSC_T('Your session has ended. Sign in again to continue.') } };
            return r.text().then(function (t) {
                var d; try { d = JSON.parse(t); } catch (e) { d = null; }
                if (!d) d = { message: r.status === 419 ? UMSC_T('Your session expired. Reload the page and try again.') : (r.ok ? '' : UMSC_T('Something went wrong. Please try again.')) };
                if (r.status === 419) d.message = 'Your session expired. Reload the page and try again.';
                return { ok: r.ok, status: r.status, data: d };
            });
        }, function () { return { ok: false, status: 0, data: { message: UMSC_T('Network problem. Check your connection and try again.') } }; });
    }
    function fail(o, fallback) { UMSC.toast('error', (o.data && typeof o.data.message === 'string' && o.data.message) || fallback); }
    function text(id, v) { var el = $(id); if (el) el.textContent = (v === null || v === undefined || v === '') ? '—' : v; }
    function initials(u) { return ((u.firstname || '').charAt(0) + (u.lastname || '').charAt(0)).toUpperCase() || (u.username || '?').charAt(0).toUpperCase(); }
    function fullName(u) { return ((u.firstname || '') + ' ' + (u.lastname || '')).trim() || u.username || 'Account'; }
    function when(v) { if (!v) return null; var d = new Date(v); return isNaN(d) ? String(v) : d.toLocaleString(undefined, { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }); }

    /* ---------- view ---------- */
    function fillView(u) {
        $('viewUserTitle').textContent = fullName(u);
        text('viewUsername', u.username ? '@' + u.username : '');
        var av = $('viewAvatar'); av.textContent = ''; av.style.removeProperty('background-image');
        if (u.profile_photo) { av.style.backgroundImage = 'url("' + cfg.base.replace(/\/users$/, '') + '/storage/' + encodeURI(u.profile_photo) + '")'; av.classList.add('has-photo'); }
        else { av.classList.remove('has-photo'); av.textContent = initials(u); }
        var role = $('viewRole'); role.textContent = u.role_name || 'No role'; role.style.setProperty('--role', u.role_color || '#136a3b');
        var st = STATUS[u.account_status] || ['Not yet active', 'status-inactive'];
        var badge = $('viewAccountStatus'); badge.textContent = ''; var b = document.createElement('span'); b.className = 'status-badge ' + st[1]; b.textContent = st[0]; badge.appendChild(b);
        text('viewEmail', u.email); text('viewPhone', u.phonenumber); text('viewGender', u.gender); text('viewCountry', u.country);
        text('viewRegistrationStatus', u.registration_status_text); text('viewCreatedAt', when(u.created_at));
        text('viewLastLogin', when(u.last_login_at) || 'Never signed in');
        text('viewRegion', u.region); text('viewDistrict', u.district); text('viewCounty', u.county); text('viewMosque', u.mosque_name);

        var card = $('viewCredentialsCard'), body = $('viewCredBody'); body.textContent = '';
        if (u.credentials_status === 'pending' || u.credentials_status === 'updated') {
            card.classList.remove('d-none');
            if (u.credentials_status === 'pending' && u.generated_password) {
                body.appendChild(line('Username', u.username));
                var pw = line('Temporary password', u.generated_password, true); body.appendChild(pw);
                var note = document.createElement('p'); note.className = 'ui-hint mb-0'; note.textContent = UMSC_T('Not yet changed. The person is asked to set their own password the first time they sign in.'); body.appendChild(note);
            } else {
                var ok = document.createElement('p'); ok.className = 'mb-0'; ok.textContent = UMSC_T('The password has been changed by the account holder.'); body.appendChild(ok);
            }
        } else card.classList.add('d-none');

        $('viewEditBtn').classList.toggle('d-none', !document.querySelector('.edit-user[data-id="' + u.id + '"]'));
        $('viewEditBtn').dataset.id = u.id;
    }
    function line(label, value, copyable) {
        var row = document.createElement('div'); row.className = 'adm-credline';
        var l = document.createElement('span'); l.textContent = label;
        var v = document.createElement('code'); v.textContent = value;
        row.appendChild(l); row.appendChild(v);
        if (copyable) { var c = document.createElement('button'); c.type = 'button'; c.className = 'adm-icon-btn'; c.setAttribute('aria-label', 'Copy ' + label.toLowerCase()); c.innerHTML = '<i class="bx bx-copy"></i>'; c.addEventListener('click', function () { copyText(value, c); }); row.appendChild(c); }
        return row;
    }

    function openView(id, btn) {
        if (btn) btn.disabled = true;
        api('GET', cfg.base + '/' + id).then(function (o) {
            if (btn) btn.disabled = false;
            if (!o.ok) return fail(o, 'Unable to load this account.');
            fillView(o.data); viewModal.show();
        });
    }

    /* ---------- edit ---------- */
    var snapshot = '', saving = false, confirming = false;
    function state() { return JSON.stringify(all('input:not([type=file]):not([type=hidden]),select', form).map(function (el) { return el.value; })) + (($('editPhoto').files || []).length); }
    function clearErrors() { all('.is-invalid', form).forEach(function (el) { el.classList.remove('is-invalid'); }); all('[data-err]', form).forEach(function (el) { el.textContent = ''; }); }
    function showErrors(errors) {
        var first = null;
        Object.keys(errors || {}).forEach(function (k) {
            var slot = form.querySelector('[data-err="' + k + '"]'), input = form.querySelector('[name="' + k + '"]');
            var msg = Array.isArray(errors[k]) ? errors[k][0] : errors[k];
            if (slot) slot.textContent = msg;
            if (input) { input.classList.add('is-invalid'); first = first || input; }
        });
        if (first) { first.focus(); first.scrollIntoView({ block: 'center', behavior: 'smooth' }); }
    }
    function fillEdit(u) {
        clearErrors(); form.reset();
        $('editUserId').value = u.id; $('editUserTitle').textContent = 'Edit ' + fullName(u);
        var map = { editUsername: 'username', editEmail: 'email', editPhone: 'phonenumber', editFirstname: 'firstname', editLastname: 'lastname', editGender: 'gender', editCountry: 'country', editRegion: 'region', editDistrict: 'district', editCounty: 'county', editMosque: 'mosque_name' };
        Object.keys(map).forEach(function (id) { $(id).value = u[map[id]] || ''; });
        $('editRegistrationStatus').value = u.registration_status == 1 ? '1' : '0';

        // The person's current role may not be one this officer can hand out; keep it selectable so saving does not change it.
        var sel = $('editUserRole');
        all('option[data-current]', sel).forEach(function (o) { o.remove(); });
        if (u.role_id && !all('option', sel).some(function (o) { return o.value == u.role_id; })) {
            var o = document.createElement('option'); o.value = u.role_id; o.textContent = (u.role_name || 'Current role') + ' (current)'; o.setAttribute('data-current', '1'); sel.appendChild(o);
        }
        sel.value = u.role_id || '';
        var self = u.id == cfg.me; sel.disabled = self; $('editRoleLocked').classList.toggle('d-none', !self);
        snapshot = state();
    }
    function openEdit(id, btn) {
        if (btn) btn.disabled = true;
        api('GET', cfg.base + '/' + id).then(function (o) {
            if (btn) btn.disabled = false;
            if (!o.ok) return fail(o, 'Unable to load this account.');
            fillEdit(o.data);
            if (viewEl.classList.contains('show')) { viewEl.addEventListener('hidden.bs.modal', function once() { viewEl.removeEventListener('hidden.bs.modal', once); editModal.show(); }); viewModal.hide(); }
            else editModal.show();
            setTimeout(function () { var mb = editEl.querySelector('.modal-body'); if (mb) mb.scrollTop = 0; $('editFirstname').focus(); }, 250);
        });
    }
    editEl.addEventListener('hide.bs.modal', function (e) {
        if (saving || confirming || state() === snapshot) return;
        e.preventDefault(); confirming = true;
        UMSC.confirm({ title: UMSC_T('Discard your changes?'), text: UMSC_T('You have unsaved changes to this account.'), confirmText: 'Discard', danger: true }).then(function (ok) { confirming = false; if (ok) { snapshot = state(); editModal.hide(); } });
    });

    form.addEventListener('submit', function (e) {
        e.preventDefault(); if (saving) return; clearErrors();
        var errs = {};
        if (!$('editUsername').value.trim()) errs.username = ['Enter a username.'];
        if (!$('editFirstname').value.trim()) errs.firstname = ['Enter a first name.'];
        if (!$('editUserRole').value) errs.role_id = ['Choose a role.'];
        var f = $('editPhoto').files[0];
        if (f && f.size > 2 * 1024 * 1024) errs.profile_photo = ['The photo must be smaller than 2 MB.'];
        if (Object.keys(errs).length) return showErrors(errs);

        var data = new FormData(form);
        if ($('editUserRole').disabled) data.set('role_id', $('editUserRole').value);   // disabled fields are not submitted
        var btn = $('editUserSubmit'); saving = true; UMSC.busy(btn, true, 'Saving…');
        api('POST', cfg.base + '/' + $('editUserId').value + '/update', data).then(function (o) {
            saving = false; UMSC.busy(btn, false);
            if (o.ok && o.data.status === 'success') { snapshot = state(); editModal.hide(); UMSC.toast('success', o.data.message || 'Account updated.'); setTimeout(function () { location.reload(); }, 700); return; }
            var errors = o.data.errors || (o.data.message && typeof o.data.message === 'object' ? o.data.message : null);
            if (errors) { showErrors(errors); UMSC.toast('error', UMSC_T('Please correct the highlighted fields.')); return; }
            fail(o, 'Unable to save this account.');
        });
    });

    /* ---------- status and delete ---------- */
    function changeStatus(btn) {
        var status = btn.dataset.status, a = ACTION[status] || ['update', 'Update', false], name = btn.dataset.name || 'this account';
        var detail = status == 0 ? UMSC_T('A banned account cannot sign in until an administrator reactivates it.') : status == 9 ? UMSC_T('A suspended account cannot sign in until it is activated again.') : UMSC_T('The account will be able to sign in again.');
        UMSC.confirm({ title: a[1] + ' ' + name + '?', text: detail, confirmText: a[1], danger: a[2] || status == 9 }).then(function (ok) {
            if (!ok) return;
            api('POST', cfg.base + '/' + btn.dataset.id + '/change-status', { status: status }).then(function (o) {
                if (o.ok && o.data.status === 'success') { UMSC.toast('success', o.data.message); setTimeout(function () { location.reload(); }, 700); }
                else fail(o, 'Unable to update the account status.');
            });
        });
    }
    function remove(btn) {
        var name = btn.dataset.name || 'this account';
        UMSC.confirm({ title: 'Delete ' + name + '?', text: 'The account and its profile photo are removed permanently. Records this person submitted stay in the system.', confirmText: UMSC_T('Delete account'), danger: true }).then(function (ok) {
            if (!ok) return;
            api('DELETE', cfg.base + '/' + btn.dataset.id).then(function (o) {
                if (o.ok && o.data.status === 'success') { UMSC.toast('success', o.data.message); setTimeout(function () { location.reload(); }, 700); }
                else fail(o, 'Unable to delete the account.');
            });
        });
    }

    /* ---------- temporary password: fetched on demand, never in the page source ---------- */
    function copyText(t, btn) {
        var done = function () { UMSC.toast('success', UMSC_T('Copied to the clipboard.')); if (btn) { var i = btn.querySelector('i'), c = i.className; i.className = 'bx bx-check'; setTimeout(function () { i.className = c; }, 1200); } };
        if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(t).then(done, function () { UMSC.toast('error', UMSC_T('Could not copy. Select the text and copy it manually.')); }); return; }
        var ta = document.createElement('textarea'); ta.value = t; ta.style.cssText = 'position:fixed;opacity:0'; document.body.appendChild(ta); ta.select();
        try { document.execCommand('copy'); done(); } catch (e) { UMSC.toast('error', UMSC_T('Could not copy.')); } document.body.removeChild(ta);
    }
    function secret(id) { return api('GET', cfg.base + '/' + id).then(function (o) { return o.ok && o.data.generated_password ? o.data.generated_password : null; }); }
    function reveal(btn) {
        var wrap = btn.closest('.adm-secret'), txt = wrap.querySelector('.adm-secret-text'), icon = btn.querySelector('i');
        var mask = function () { txt.textContent = '••••••••'; btn.dataset.on = '0'; icon.className = 'bx bx-show'; btn.setAttribute('aria-label', 'Show password'); };
        if (btn.dataset.on === '1') return mask();
        btn.disabled = true;
        secret(btn.dataset.id).then(function (pw) {
            btn.disabled = false;
            if (!pw) return UMSC.toast('error', UMSC_T('The password is no longer available.'));
            txt.textContent = pw; btn.dataset.on = '1'; icon.className = 'bx bx-hide'; btn.setAttribute('aria-label', 'Hide password');
            clearTimeout(btn._t); btn._t = setTimeout(mask, 15000);   // hides itself again
        });
    }

    document.addEventListener('click', function (e) {
        var t;
        if ((t = e.target.closest('.view-user'))) return openView(t.dataset.id, t);
        if ((t = e.target.closest('.edit-user'))) return openEdit(t.dataset.id, t);
        if ((t = e.target.closest('.status-action'))) { e.preventDefault(); return changeStatus(t); }
        if ((t = e.target.closest('.delete-user'))) { e.preventDefault(); return remove(t); }
        if ((t = e.target.closest('.js-reveal'))) return reveal(t);
        if ((t = e.target.closest('.copy-btn'))) { t.disabled = true; return secret(t.dataset.id).then(function (pw) { t.disabled = false; if (pw) copyText(pw, t); else UMSC.toast('error', UMSC_T('The password is no longer available.')); }); }
        if (e.target.closest('#viewEditBtn')) return openEdit($('viewEditBtn').dataset.id);
    });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
