window.UMSC_T = window.UMSC_T || function (s) { return s; };
/* UMSC Approvals: the action dialog used on the record page and the case page. */
(function () {
    'use strict';

    const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    /* ---------- toast ---------- */
    function toast(message, bad) {
        // SweetAlert toast (umsc-ui.js) so every action in the system reports back the same way.
        if (window.UMSC && typeof window.UMSC.toast === 'function') { window.UMSC.toast(bad ? 'error' : 'success', message); return; }
        let box = document.querySelector('.ap-toasts');
        if (!box) { box = document.createElement('div'); box.className = 'ap-toasts'; box.setAttribute('role', 'status'); document.body.appendChild(box); }
        const t = document.createElement('div');
        t.className = 'ap-toast' + (bad ? ' ap-toast--bad' : '');
        t.innerHTML = '<i class="bx ' + (bad ? 'bx-error-circle' : 'bx-check-circle') + '"></i><span>' + esc(message) + '</span>';
        box.appendChild(t);
        setTimeout(() => t.remove(), 5000);
    }
    window.apToast = toast;

    // A toast queued before a page reload.
    try {
        const q = sessionStorage.getItem('ap-toast');
        if (q) { sessionStorage.removeItem('ap-toast'); toast(q); }
    } catch (e) { /* storage blocked: fine */ }

    /* ---------- action definitions ---------- */
    const ACTIONS = {
        approve:  { title: 'Approve', icon: 'bx-check-circle', tone: 'ok', cta: 'Approve', ctaClass: 'ap-btn--ok', sub: (c) => c.current_step ? 'Step: ' + c.current_step.name : '' },
        return:   { title: UMSC_T('Send back'), icon: 'bx-undo', tone: 'warn', cta: UMSC_T('Send back'), ctaClass: 'ap-btn--warn', sub: () => 'Tell the next officer exactly what needs fixing.' },
        reject:   { title: 'Reject', icon: 'bx-x-circle', tone: 'bad', cta: UMSC_T('Reject case'), ctaClass: 'ap-btn--bad', sub: () => 'This closes the case. It cannot be undone except by an administrator.' },
        cancel:   { title: UMSC_T('Cancel case'), icon: 'bx-block', tone: 'bad', cta: UMSC_T('Cancel case'), ctaClass: 'ap-btn--bad', sub: () => 'Withdraw this case from the approval chain.' },
        resubmit: { title: 'Resubmit', icon: 'bx-send', tone: 'ok', cta: 'Resubmit', ctaClass: 'ap-btn--ok', sub: () => 'Put the corrected case back into the chain.' },
        reassign: { title: 'Reassign', icon: 'bx-transfer', tone: 'info', cta: UMSC_T('Save assignment'), ctaClass: 'ap-btn--ok', sub: () => 'Hand this step to one named officer.' },
        comment:  { title: UMSC_T('Add a comment'), icon: 'bx-comment-detail', tone: 'info', cta: UMSC_T('Post comment'), ctaClass: 'ap-btn--ok', sub: () => 'Visible to everyone who can open this case.' },
        override: { title: UMSC_T('Director override'), icon: 'bx-shield-quarter', tone: 'warn', cta: UMSC_T('Record override'), ctaClass: 'ap-btn--warn', sub: () => 'Decide outside the chain. This is flagged in the trail.' },
        reopen:   { title: UMSC_T('Reopen case'), icon: 'bx-revision', tone: 'info', cta: 'Reopen', ctaClass: 'ap-btn--ok', sub: () => 'Runs the approval chain again from the start.' },
        priority: { title: UMSC_T('Set priority'), icon: 'bx-flag', tone: 'warn', cta: UMSC_T('Save priority'), ctaClass: 'ap-btn--ok', sub: () => 'High and urgent cases sort to the top of every inbox.' },
    };

    function dialog() {
        let d = document.getElementById('ap-dialog');
        if (!d) { d = document.createElement('dialog'); d.id = 'ap-dialog'; d.className = 'ap-dialog'; document.body.appendChild(d); }
        return d;
    }

    function reasonSelect(list, id) {
        if (!list || !list.length) return '';
        return '<div class="ap-field"><label for="' + id + '">Reason</label><select class="ap-select" id="' + id + '" name="reason"><option value="">Choose a reason…</option>' +
            list.map((r) => '<option value="' + esc(r.code) + '">' + esc(r.label) + '</option>').join('') + '</select></div>';
    }

    function body(action, c) {
        const caps = c.caps, rs = caps.reasons || {};
        const note = (label, req, ph) => '<div class="ap-field"><label for="ap-comment">' + label + (req ? '' : ' <small>(optional)</small>') + '</label><textarea class="ap-textarea" id="ap-comment" name="comment" placeholder="' + esc(ph || '') + '"></textarea></div>';

        switch (action) {
            case 'approve':
                return (caps.acting_for ? '<p class="ap-banner ap-banner--info" style="margin:0"><i class="bx bx-user-voice"></i><span>You are approving on behalf of <b style="display:inline">' + esc(caps.acting_for.name) + '</b> (delegation).</span></p>' : '') +
                    note('Comment', c.current_step && c.current_step.require_comment, 'Add a note for the record…');
            case 'return': {
                const t = (caps.return_targets || []).map((x, i) => '<label class="ap-radio"><input type="radio" name="target" value="' + esc(x.key) + '"' + (i === 0 ? ' checked' : '') + '><span>' + esc(x.label) + '</span></label>').join('');
                return '<div class="ap-field"><label>Send it back to</label><div style="display:grid;gap:8px">' + t + '</div></div>' + reasonSelect(rs.return, 'ap-reason') + note('What needs to be fixed?', true, 'Be specific so it can be corrected first time…');
            }
            case 'reject': return reasonSelect(rs.reject, 'ap-reason') + note('Explanation', true, 'This is kept on the record…');
            case 'cancel': return reasonSelect(rs.cancel, 'ap-reason') + note('Explanation', true, 'Why is this case being withdrawn?');
            case 'resubmit': return note('Note to the approvers', false, 'What did you change?');
            case 'comment': return note('Comment', true, 'Write your comment…');
            case 'reopen': return note('Reason for reopening', true, 'At least 10 characters. This is kept in the trail.');
            case 'override':
                return '<div class="ap-field"><label>Decision</label><div style="display:grid;gap:8px"><label class="ap-radio"><input type="radio" name="decision" value="approve" checked><span><b>Approve now</b><br><small class="ap-muted">Finalises the record and skips every remaining step.</small></span></label><label class="ap-radio"><input type="radio" name="decision" value="reject"><span><b>Reject now</b><br><small class="ap-muted">Closes the case as rejected.</small></span></label></div></div>' +
                    note('Reason', true, 'At least 10 characters. Shown permanently in the trail.');
            case 'priority':
                return '<div class="ap-field"><label for="ap-priority">Priority</label><select class="ap-select" id="ap-priority" name="priority">' +
                    ['normal', 'high', 'urgent'].map((p) => '<option value="' + p + '"' + (c.priority === p ? ' selected' : '') + '>' + p.charAt(0).toUpperCase() + p.slice(1) + '</option>').join('') + '</select></div>';
            case 'reassign':
                return '<div class="ap-field"><label for="ap-find">Find an officer</label><input class="ap-input" id="ap-find" type="search" placeholder="Type a name…" autocomplete="off"><input type="hidden" name="user_id"><div class="ap-results" id="ap-results" hidden></div><p class="ap-hint" id="ap-picked">Leave empty to hand the step back to its role.</p></div>' + note('Note', false, 'Why is this being reassigned?');
        }
        return '';
    }

    function open(action, c, onDone) {
        const def = ACTIONS[action];
        const d = dialog();
        d.innerHTML =
            '<form method="dialog" novalidate>' +
            '<div class="ap-dialog__head"><span class="ap-dialog__icon ap-dialog__icon--' + def.tone + '"><i class="bx ' + def.icon + '"></i></span>' +
            '<div><h3 class="ap-dialog__title">' + esc(def.title) + '</h3><p class="ap-dialog__sub">' + esc(c.reference) + (def.sub(c) ? ' · ' + esc(def.sub(c)) : '') + '</p></div>' +
            '<button type="button" class="ap-dialog__x" data-x aria-label="Close">&times;</button></div>' +
            '<div class="ap-dialog__body">' + body(action, c) + '<p class="ap-err" id="ap-err" hidden></p></div>' +
            '<div class="ap-dialog__foot"><button type="button" class="ap-btn" data-x>Cancel</button><button type="submit" class="ap-btn ' + def.ctaClass + '" id="ap-go">' + esc(def.cta) + '</button></div></form>';

        const form = d.querySelector('form'), err = d.querySelector('#ap-err'), go = d.querySelector('#ap-go');
        d.querySelectorAll('[data-x]').forEach((b) => b.addEventListener('click', () => d.close()));
        if (!d.open) d.showModal();
        (d.querySelector('textarea, select, input[type=search]') || go).focus();

        if (action === 'reassign') wireAssign(d, c);

        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            err.hidden = true;
            const fd = new FormData(form);
            const payload = { action, lock_version: c.lock_version };
            fd.forEach((v, k) => { if (v !== '') payload[k] = v; });

            const need = (cond, msg, el) => { if (cond) { err.textContent = msg; err.hidden = false; d.querySelector(el)?.classList.add('is-bad'); d.querySelector(el)?.focus(); return true; } return false; };
            const comment = (payload.comment || '').trim();
            if (['return', 'reject', 'cancel'].includes(action) && (c.caps.reasons?.[action] || []).length && need(!payload.reason, 'Please choose a reason.', '[name=reason]')) return;
            if (action === 'return' && need(comment.length < 5, 'Say what needs to be fixed (at least 5 characters).', '#ap-comment')) return;
            if (['reject', 'cancel'].includes(action) && !(c.caps.reasons?.[action] || []).length && need(comment.length < 5, 'Please add an explanation (at least 5 characters).', '#ap-comment')) return;
            if (['override', 'reopen'].includes(action) && need(comment.length < 10, 'Please give a clear reason (at least 10 characters).', '#ap-comment')) return;
            if (action === 'comment' && need(comment.length < 2, 'Write a comment first.', '#ap-comment')) return;
            if (action === 'approve' && c.current_step?.require_comment && need(comment.length < 5, 'This step needs a comment with your approval.', '#ap-comment')) return;

            go.disabled = true;
            const label = go.textContent; go.textContent = 'Working…';
            try {
                const res = await fetch(c.act_url, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() }, body: JSON.stringify(payload) });
                const data = await res.json().catch(() => ({ success: false, message: UMSC_T('Unexpected response from the server.') }));
                if (!res.ok || !data.success) throw new Error(data.message || (data.errors && Object.values(data.errors)[0][0]) || 'Something went wrong.');
                d.close();
                try { sessionStorage.setItem('ap-toast', data.message); } catch (e2) { /* ignore */ }
                if (onDone) onDone(data); else location.reload();
            } catch (ex) {
                err.textContent = ex.message; err.hidden = false; toast(ex.message, true);
                go.disabled = false; go.textContent = label;
            }
        });
    }

    function wireAssign(d, c) {
        const input = d.querySelector('#ap-find'), list = d.querySelector('#ap-results'), hid = d.querySelector('[name=user_id]'), picked = d.querySelector('#ap-picked');
        let timer;
        const search = async () => {
            const r = await fetch(c.act_url.replace('/act', '/assignees') + '?q=' + encodeURIComponent(input.value), { headers: { Accept: 'application/json' } });
            const rows = await r.json();
            list.hidden = !rows.length;
            list.innerHTML = rows.map((u) => '<button type="button" data-id="' + u.id + '" data-name="' + esc(u.name) + '">' + esc(u.name) + '<span>' + esc((u.role || '') + (u.where ? ' · ' + u.where : '')) + '</span></button>').join('');
        };
        input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(search, 220); });
        input.addEventListener('focus', search);
        list.addEventListener('click', (e) => {
            const b = e.target.closest('button[data-id]'); if (!b) return;
            hid.value = b.dataset.id; input.value = b.dataset.name; list.hidden = true;
            picked.innerHTML = 'Selected: <b>' + esc(b.dataset.name) + '</b>. Clear the box to hand the step back to its role.';
        });
        input.addEventListener('input', () => { if (!input.value) { hid.value = ''; picked.textContent = UMSC_T('Leave empty to hand the step back to its role.'); } });
    }

    /* ---------- wire triggers ---------- */
    document.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-ap-act]');
        if (btn) {
            const host = btn.closest('[data-ap-case]');
            const dataEl = host && host.querySelector('script[type="application/json"]');
            if (!dataEl) return;
            e.preventDefault();
            open(btn.dataset.apAct, JSON.parse(dataEl.textContent));
            return;
        }

        const v = e.target.closest('[data-ap-verify]');
        if (v) {
            e.preventDefault();
            v.disabled = true;
            fetch(v.dataset.apVerify, { headers: { Accept: 'application/json' } }).then((r) => r.json()).then((j) => {
                toast(j.valid ? 'Trail verified: all ' + j.count + ' entries are intact.' : 'WARNING: the trail was altered at entry #' + j.broken_at + '.', !j.valid);
            }).finally(() => { v.disabled = false; });
        }
    });

    window.UMSCApprovals = { open, toast };
}());
