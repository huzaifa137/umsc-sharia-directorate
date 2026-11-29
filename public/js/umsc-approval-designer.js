window.UMSC_T = window.UMSC_T || function (s) { return s; };
/* UMSC Approvals: Workflow Designer. Plain JS, no build step. */
(function () {
    'use strict';
    const D = JSON.parse(document.getElementById('dz-data').textContent);
    const S = D.state, U = S.urls;
    const roles = D.roles, roleById = Object.fromEntries(roles.map((r) => [r.id, r]));
    let steps = S.steps.map((s) => ({ ...s, conditions: (s.conditions || []).map((c) => ({ ...c })) }));
    let settings = { ...S.settings };
    let sel = 0, dirty = false, isDraft = S.draft, errors = [], warnings = [], dragFrom = null;

    const $ = (s, r = document) => r.querySelector(s);
    const $$ = (s, r = document) => [...r.querySelectorAll(s)];
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
    const toast = (m, bad) => (window.apToast ? window.apToast(m, bad) : alert(m));
    const call = (url, body) => fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() }, body: JSON.stringify(body || {}) })
        .then(async (r) => ({ ok: r.ok, data: await r.json().catch(() => ({ message: UMSC_T('Unexpected response.') })) }));
    const uid = () => 's_' + Math.random().toString(36).slice(2, 12);
    const mark = () => { dirty = true; renderState(); };

    const SCOPE = { auto: 'Automatic', county: UMSC_T('County of the application'), district: UMSC_T('District of the application'), region: UMSC_T('Region of the application'), national: UMSC_T('Anywhere (national)') };
    function scopeText(s) {
        if (s.approver_type === 'user') return 'Named officer';
        if (s.scope !== 'auto') return SCOPE[s.scope];
        const d = roleById[s.role_id]?.data_scope;
        return { county: UMSC_T('County of the application'), self: UMSC_T('County of the application'), district: UMSC_T('District of the application'), region: UMSC_T('Region of the application') }[d] || 'Anywhere (national)';
    }
    const who = (s) => (s.approver_type === 'user' ? (s.user_name || 'Choose an officer') : (roleById[s.role_id]?.name || 'Choose a role'));

    /* ---------------- state bar ---------------- */
    function renderState() {
        const live = S.live_version;
        $('#dz-state').innerHTML = isDraft || dirty
            ? '<span class="dz-dot dz-dot--draft"></span><span><b>Draft</b>' + (dirty ? ' · unsaved changes' : ' · saved') + (live ? ' · live is v' + live : '') + '</span>'
            : '<span class="dz-dot dz-dot--live"></span><span><b>Live: version ' + live + '</b> · ' + (S.active ? 'approval chain is ON' : 'approval chain is OFF') + (S.in_flight ? ' · ' + S.in_flight + ' case(s) in progress' : '') + '</span>';
        $('#dz-save').disabled = !dirty;
        $('#dz-publish').disabled = !(isDraft || dirty);
        $('#dz-discard').hidden = !isDraft;
    }
    window.addEventListener('beforeunload', (e) => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });

    /* ---------------- chain ---------------- */
    function nodeTags(s) {
        const t = [];
        if (s.required_approvals > 1) t.push('<span class="dz-tag">' + s.required_approvals + ' signatures</span>');
        if (s.sla_hours) t.push('<span class="dz-tag">' + (s.sla_hours >= 48 ? Math.round(s.sla_hours / 24) + ' days' : s.sla_hours + ' h') + ' deadline</span>');
        (s.conditions || []).forEach((c) => t.push('<span class="dz-tag dz-tag--cond">only if ' + esc((c.field || '?').replace(/_/g, ' ')) + ' ' + esc(D.operators[c.op] || c.op) + (['filled', 'empty'].includes(c.op) ? '' : ' ' + esc(c.value)) + '</span>'));
        if (!s.can_return) t.push('<span class="dz-tag dz-tag--warn">cannot send back</span>');
        if (!s.can_reject) t.push('<span class="dz-tag dz-tag--warn">cannot reject</span>');
        if (s.require_comment) t.push('<span class="dz-tag">comment required</span>');
        if (s.if_no_approver === 'skip') t.push('<span class="dz-tag">skips if nobody</span>');
        if (s.escalate_to_role_id) t.push('<span class="dz-tag">escalates to ' + esc(roleById[s.escalate_to_role_id]?.name || '') + '</span>');
        return t.join('');
    }

    function renderChain() {
        const link = (i) => '<div class="dz-link"><button type="button" data-add="' + i + '" title="Add a step here" aria-label="Add a step here"><i class="bx bx-plus"></i></button></div>';
        let html = '<div class="dz-start"><i class="bx bx-edit-alt"></i> Record lodged by the officer</div>' + link(0);
        steps.forEach((s, i) => {
            html += '<div class="dz-node ' + (i === sel ? 'is-sel' : '') + '" draggable="true" tabindex="0" data-i="' + i + '" role="button" aria-label="Step ' + (i + 1) + ': ' + esc(s.name) + '">' +
                '<span class="dz-grip" title="Drag to reorder"><i class="bx bx-grid-vertical"></i></span><span class="dz-num">' + (i + 1) + '</span>' +
                '<div style="min-width:0"><p class="dz-node__name">' + esc(s.name || 'Untitled step') + '</p>' +
                '<p class="dz-node__sub"><span><i class="bx ' + (s.approver_type === 'user' ? 'bx-user' : 'bx-id-card') + '"></i>' + esc(who(s)) + '</span><span><i class="bx bx-map"></i>' + esc(scopeText(s)) + '</span></p>' +
                '<div class="dz-tags">' + nodeTags(s) + '</div></div>' +
                '<div class="dz-node__tools"><button type="button" class="dz-icon-btn" data-up="' + i + '" ' + (i === 0 ? 'disabled' : '') + ' aria-label="Move up"><i class="bx bx-chevron-up"></i></button>' +
                '<button type="button" class="dz-icon-btn" data-down="' + i + '" ' + (i === steps.length - 1 ? 'disabled' : '') + ' aria-label="Move down"><i class="bx bx-chevron-down"></i></button>' +
                '<button type="button" class="dz-icon-btn dz-icon-btn--bad" data-del="' + i + '" aria-label="Remove step"><i class="bx bx-trash"></i></button></div></div>' + link(i + 1);
        });
        html += '<div class="dz-end"><i class="bx bx-badge-check"></i> Record finalised and certificate issued</div>';
        if (!steps.length) html = '<button type="button" class="dz-add" data-add="0"><i class="bx bx-plus"></i> Add the first step</button>';
        $('#dz-chain').innerHTML = html;
    }

    function renderNotes() {
        $('#dz-notes').innerHTML = errors.map((e) => '<div class="dz-note dz-note--err"><i class="bx bx-error-circle"></i><span>' + esc(e) + '</span></div>').join('') +
            warnings.map((w) => '<div class="dz-note dz-note--warn"><i class="bx bx-info-circle"></i><span>' + esc(w) + '</span></div>').join('');
    }

    /* ---------------- chain interactions ---------------- */
    function select(i) { sel = Math.max(0, Math.min(i, steps.length - 1)); renderChain(); renderStepForm(); tab('step'); }
    function addStep(at) {
        const role = roles.find((r) => !['imaam'].includes(r.slug)) || roles[0];
        steps.splice(at, 0, { step_key: uid(), name: UMSC_T('New step'), description: '', approver_type: 'role', role_id: role?.id, user_id: null, user_name: null, scope: 'auto', required_approvals: 1, sla_hours: 72, escalate_to_role_id: null, can_return: true, can_reject: true, require_comment: false, if_no_approver: 'block', conditions: [] });
        sel = at; mark(); renderChain(); renderStepForm(); tab('step'); $('#f-name')?.select();
        toast(UMSC_T('Step added. Name it and choose who approves.'));
    }
    function move(i, d) { const j = i + d; if (j < 0 || j >= steps.length) return; [steps[i], steps[j]] = [steps[j], steps[i]]; sel = j; mark(); renderChain(); renderStepForm(); toast(UMSC_T('Step moved to position') + ' ' + (j + 1) + '.'); }
    async function remove(i) {
        if (steps.length === 1) return toast('A chain needs at least one step.', true);
        const sure = await UMSC.confirm({ title: 'Remove this step?', text: '"' + steps[i].name + '" is taken out of the chain. Nothing changes for cases until you publish.', confirmText: 'Remove step', danger: true });
        if (!sure) return;
        if (!steps[i]) return;
        const gone = steps[i].name;
        steps.splice(i, 1); sel = Math.min(sel, steps.length - 1); mark(); renderChain(); renderStepForm();
        toast('"' + gone + '" ' + UMSC_T('removed. Save the draft to keep this change.'));
    }

    const chain = $('#dz-chain');
    chain.addEventListener('click', (e) => {
        const add = e.target.closest('[data-add]'); if (add) return addStep(+add.dataset.add);
        const up = e.target.closest('[data-up]'); if (up) return move(+up.dataset.up, -1);
        const dn = e.target.closest('[data-down]'); if (dn) return move(+dn.dataset.down, 1);
        const del = e.target.closest('[data-del]'); if (del) return remove(+del.dataset.del);
        const n = e.target.closest('.dz-node'); if (n) select(+n.dataset.i);
    });
    chain.addEventListener('keydown', (e) => {
        const n = e.target.closest('.dz-node'); if (!n || e.target !== n) return;
        const i = +n.dataset.i;
        if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); select(i); }
        else if (e.altKey && e.key === 'ArrowUp') { e.preventDefault(); move(i, -1); setTimeout(() => $('.dz-node[data-i="' + (i - 1) + '"]')?.focus()); }
        else if (e.altKey && e.key === 'ArrowDown') { e.preventDefault(); move(i, 1); setTimeout(() => $('.dz-node[data-i="' + (i + 1) + '"]')?.focus()); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); $('.dz-node[data-i="' + (i - 1) + '"]')?.focus(); }
        else if (e.key === 'ArrowDown') { e.preventDefault(); $('.dz-node[data-i="' + (i + 1) + '"]')?.focus(); }
    });
    chain.addEventListener('dragstart', (e) => { const n = e.target.closest('.dz-node'); if (!n) return; dragFrom = +n.dataset.i; n.classList.add('is-drag'); e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', String(dragFrom)); });
    chain.addEventListener('dragend', () => { dragFrom = null; $$('.dz-node').forEach((n) => n.classList.remove('is-drag', 'is-over')); });
    chain.addEventListener('dragover', (e) => { const n = e.target.closest('.dz-node'); if (!n || dragFrom === null) return; e.preventDefault(); $$('.dz-node').forEach((x) => x.classList.toggle('is-over', x === n && +x.dataset.i !== dragFrom)); });
    chain.addEventListener('drop', (e) => {
        const n = e.target.closest('.dz-node'); if (!n || dragFrom === null) return; e.preventDefault();
        const to = +n.dataset.i; if (to === dragFrom) return;
        const [m] = steps.splice(dragFrom, 1); steps.splice(to, 0, m); sel = to; dragFrom = null; mark(); renderChain(); renderStepForm(); toast(UMSC_T('Step moved to position') + ' ' + (to + 1) + '.');
    });

    /* ---------------- step form ---------------- */
    function renderStepForm() {
        const p = $('#pane-step'), s = steps[sel];
        if (!s) { p.innerHTML = '<p class="ap-muted">Add a step to begin.</p>'; return; }
        const roleOpts = roles.map((r) => '<option value="' + r.id + '"' + (s.role_id === r.id ? ' selected' : '') + '>' + esc(r.name) + '</option>').join('');
        const escOpts = '<option value="">No escalation</option>' + roles.map((r) => '<option value="' + r.id + '"' + (s.escalate_to_role_id === r.id ? ' selected' : '') + '>' + esc(r.name) + '</option>').join('');
        const scopeOpts = Object.entries(SCOPE).map(([k, v]) => '<option value="' + k + '"' + (s.scope === k ? ' selected' : '') + '>' + v + (k === 'auto' ? ' (follows the role)' : '') + '</option>').join('');
        const tgl = (k, t, d) => '<div class="dz-toggle"><label class="dz-switch"><input type="checkbox" data-k="' + k + '"' + (s[k] ? ' checked' : '') + ' aria-label="' + t + '"><i></i></label><div><b>' + t + '</b><span>' + d + '</span></div></div>';

        p.innerHTML =
            '<div class="ap-field"><label for="f-name">Step name</label><input class="ap-input" id="f-name" data-k="name" value="' + esc(s.name) + '" maxlength="120"></div>' +
            '<div class="ap-field"><label for="f-desc">Instructions <small>(shown to the approver)</small></label><textarea class="ap-textarea" id="f-desc" data-k="description" style="min-height:64px" maxlength="500">' + esc(s.description || '') + '</textarea></div>' +
            '<div class="ap-field"><label>Who approves</label><div style="display:grid;grid-template-columns:1fr 1fr;gap:8px">' +
            '<label class="ap-radio"><input type="radio" name="atype" data-k="approver_type" value="role"' + (s.approver_type === 'role' ? ' checked' : '') + '><span>A role</span></label>' +
            '<label class="ap-radio"><input type="radio" name="atype" data-k="approver_type" value="user"' + (s.approver_type === 'user' ? ' checked' : '') + '><span>One officer</span></label></div></div>' +
            (s.approver_type === 'role'
                ? '<div class="ap-field"><label for="f-role">Role</label><select class="ap-select" id="f-role" data-k="role_id" data-num>' + roleOpts + '</select></div>' +
                  '<div class="ap-field"><label for="f-scope">Jurisdiction</label><select class="ap-select" id="f-scope" data-k="scope">' + scopeOpts + '</select><p class="ap-hint">Picks the approver from the same county, district or region as the officer who lodged the record.</p></div>'
                : '<div class="ap-field"><label for="f-user">Officer</label><input class="ap-input" id="f-user" type="search" autocomplete="off" placeholder="Search by name…" value="' + esc(s.user_name || '') + '"><div class="ap-results" id="f-user-res" hidden></div></div>') +
            '<div class="dz-row2"><div class="ap-field"><label for="f-req">Signatures needed</label><input class="ap-input" id="f-req" type="number" min="1" max="10" data-k="required_approvals" data-num value="' + s.required_approvals + '"></div>' +
            '<div class="ap-field"><label for="f-sla">Deadline <small>(hours)</small></label><input class="ap-input" id="f-sla" type="number" min="1" data-k="sla_hours" data-num data-nullable value="' + (s.sla_hours ?? '') + '" placeholder="None"></div></div>' +
            '<div class="ap-field"><label for="f-esc">If the deadline passes, also let</label><select class="ap-select" id="f-esc" data-k="escalate_to_role_id" data-num data-nullable>' + escOpts + '</select></div>' +
            '<div>' + tgl('can_return', 'Can send back', 'The approver may return the case for correction.') + tgl('can_reject', 'Can reject', 'The approver may close the case as rejected.') + tgl('require_comment', 'Comment required to approve', 'Forces a written note with every approval.') + '</div>' +
            '<div class="ap-field"><label for="f-none">If nobody can act</label><select class="ap-select" id="f-none" data-k="if_no_approver"><option value="block"' + (s.if_no_approver === 'block' ? ' selected' : '') + '>Wait, and alert administrators</option><option value="skip"' + (s.if_no_approver === 'skip' ? ' selected' : '') + '>Skip this step automatically</option></select></div>' +
            '<div class="ap-field"><label>Only when <small>(optional conditions, all must be true)</small></label><div id="f-conds" style="display:grid;gap:12px">' + condRows(s) + '</div><button type="button" class="ap-btn ap-btn--sm ap-btn--ghost" id="f-addcond" style="margin-block-start:8px"><i class="bx bx-plus"></i> Add condition</button></div>';
        if (s.approver_type === 'user') wireUser();
    }

    function condRows(s) {
        return (s.conditions || []).map((c, i) => {
            const f = D.fields.map((x) => '<option' + (c.field === x ? ' selected' : '') + ' value="' + esc(x) + '">' + esc(x.replace(/_/g, ' ')) + '</option>').join('');
            const o = Object.entries(D.operators).map(([k, v]) => '<option value="' + k + '"' + (c.op === k ? ' selected' : '') + '>' + v + '</option>').join('');
            return '<div class="dz-cond" data-ci="' + i + '"><button type="button" class="dz-icon-btn" data-rmcond="' + i + '" aria-label="Remove condition"><i class="bx bx-x"></i></button>' +
                '<select class="ap-select full" data-c="field" aria-label="Field"><option value="">Choose a field…</option>' + f + '</select>' +
                '<select class="ap-select" data-c="op" aria-label="Operator">' + o + '</select>' +
                (['filled', 'empty'].includes(c.op) ? '<span></span>' : '<input class="ap-input" data-c="value" value="' + esc(c.value ?? '') + '" placeholder="Value" aria-label="Value">') + '</div>';
        }).join('') || '<p class="ap-hint" style="margin:0">This step always applies.</p>';
    }

    const stepPane = $('#pane-step');
    stepPane.addEventListener('input', (e) => onField(e, false));
    stepPane.addEventListener('change', (e) => onField(e, true));
    function onField(e, commit) {
        const t = e.target, s = steps[sel]; if (!s) return;
        if (t.dataset.c) {
            const c = s.conditions[+t.closest('.dz-cond').dataset.ci]; c[t.dataset.c] = t.value; mark(); renderChain();
            if (commit && t.dataset.c === 'op') $('#f-conds').innerHTML = condRows(s);
            return;
        }
        const k = t.dataset.k; if (!k) return;
        let v = t.type === 'checkbox' ? t.checked : t.value;
        if (t.dataset.num !== undefined) v = v === '' ? (t.dataset.nullable !== undefined ? null : 0) : +v;
        if (k === 'approver_type' && !t.checked) return;
        s[k] = v; mark(); renderChain();
        if (commit && ['approver_type', 'role_id'].includes(k)) renderStepForm();
    }
    stepPane.addEventListener('click', (e) => {
        if (e.target.closest('#f-addcond')) { steps[sel].conditions.push({ field: '', op: 'eq', value: '' }); mark(); $('#f-conds').innerHTML = condRows(steps[sel]); toast(UMSC_T('Condition added.')); }
        const rm = e.target.closest('[data-rmcond]'); if (rm) { steps[sel].conditions.splice(+rm.dataset.rmcond, 1); mark(); renderChain(); $('#f-conds').innerHTML = condRows(steps[sel]); toast(UMSC_T('Condition removed.')); }
    });
    function wireUser() {
        const inp = $('#f-user'), res = $('#f-user-res'); let t;
        const go = async () => { const r = await fetch(U.users + '?q=' + encodeURIComponent(inp.value), { headers: { Accept: 'application/json' } }); const rows = await r.json(); res.hidden = !rows.length; res.innerHTML = rows.map((u) => '<button type="button" data-id="' + u.id + '" data-name="' + esc(u.name) + '">' + esc(u.name) + '<span>' + esc(u.role || '') + '</span></button>').join(''); };
        inp.addEventListener('input', () => { clearTimeout(t); t = setTimeout(go, 220); }); inp.addEventListener('focus', go);
        res.addEventListener('click', (e) => { const b = e.target.closest('button[data-id]'); if (!b) return; const s = steps[sel]; s.user_id = +b.dataset.id; s.user_name = b.dataset.name; inp.value = b.dataset.name; res.hidden = true; mark(); renderChain(); });
    }

    /* ---------------- rules ---------------- */
    function renderRules() {
        const tg = (k, t, d) => '<div class="dz-toggle"><label class="dz-switch"><input type="checkbox" data-s="' + k + '"' + (settings[k] ? ' checked' : '') + ' aria-label="' + t + '"><i></i></label><div><b>' + t + '</b><span>' + d + '</span></div></div>';
        $('#pane-rules').innerHTML =
            tg('auto_skip_lower_levels', 'Skip levels the lodging officer already outranks', 'If a District Khadhi lodges a record, the County Sheikh step is skipped. The last step is never skipped.') +
            tg('separation_of_duties', 'One signature per person', 'Nobody may sign two steps of the same case (recommended).') +
            tg('allow_self_approval', 'Allow approving a record you lodged', 'Normally OFF. Leave it off to keep the lodger and the approver apart.') +
            tg('allow_requester_cancel', 'Lodger may cancel while open', 'The officer who lodged it can withdraw it with a reason.') +
            '<div class="ap-field"><label>When a case is sent back and resubmitted</label><div style="display:grid;gap:8px">' +
            '<label class="ap-radio"><input type="radio" name="rs" data-s="resubmit_mode" value="resume"' + (settings.resubmit_mode === 'resume' ? ' checked' : '') + '><span><b>Resume</b><br><small class="ap-muted">Go straight back to the step that sent it back.</small></span></label>' +
            '<label class="ap-radio"><input type="radio" name="rs" data-s="resubmit_mode" value="restart"' + (settings.resubmit_mode === 'restart' ? ' checked' : '') + '><span><b>Restart</b><br><small class="ap-muted">Run the whole chain again from step 1.</small></span></label></div></div>' +
            '<div class="ap-field"><label for="s-sla">Default deadline per step <small>(hours, when a step has none)</small></label><input class="ap-input" id="s-sla" type="number" min="0" data-s="default_sla_hours" value="' + (settings.default_sla_hours ?? 72) + '"></div>';
    }
    $('#pane-rules').addEventListener('change', (e) => {
        const k = e.target.dataset.s; if (!k) return;
        settings[k] = e.target.type === 'checkbox' ? e.target.checked : (e.target.type === 'number' ? +e.target.value : e.target.value); mark();
    });

    /* ---------------- simulator ---------------- */
    function renderSim() {
        const opt = (a, ph) => '<option value="">' + ph + '</option>' + a.map((x) => '<option>' + esc(x) + '</option>').join('');
        $('#pane-sim').innerHTML =
            '<p class="ap-hint" style="margin:0">Try the chain exactly as it is in the editor (even unsaved) to see who would have to approve a case. Nothing is saved.</p>' +
            '<div class="ap-field"><label for="m-role">Lodged by</label><select class="ap-select" id="m-role"><option value="">Imaam (default)</option>' + roles.map((r) => '<option value="' + r.id + '">' + esc(r.name) + '</option>').join('') + '</select></div>' +
            '<div class="ap-field"><label for="m-county">County</label><select class="ap-select" id="m-county">' + opt(D.places.counties, 'Any / unknown') + '</select></div>' +
            '<div class="ap-field"><label for="m-district">District</label><select class="ap-select" id="m-district">' + opt(D.places.districts, 'Any / unknown') + '</select></div>' +
            '<div class="ap-field"><label for="m-region">Region</label><select class="ap-select" id="m-region">' + opt(D.places.regions, 'Any / unknown') + '</select></div>' +
            (D.fields.length ? '<div class="dz-row2"><div class="ap-field"><label for="m-f">Field <small>(for conditions)</small></label><select class="ap-select" id="m-f"><option value="">None</option>' + D.fields.map((f) => '<option>' + esc(f) + '</option>').join('') + '</select></div><div class="ap-field"><label for="m-v">Value</label><input class="ap-input" id="m-v"></div></div>' : '') +
            '<button type="button" class="ap-btn ap-btn--ok" id="m-run"><i class="bx bx-play"></i> Show the chain</button><div class="dz-sim" id="m-out" aria-live="polite"></div>';
    }
    $('#pane-sim').addEventListener('click', async (e) => {
        if (!e.target.closest('#m-run')) return;
        const f = $('#m-f')?.value, body = { steps, settings, officer_county: $('#m-county').value, officer_district: $('#m-district').value, officer_region: $('#m-region').value, submitter_role_id: $('#m-role').value || (roles.find((r) => r.slug === 'imaam')?.id ?? null), fields: f ? { [f]: $('#m-v').value } : {} };
        const out = $('#m-out'); out.innerHTML = '<p class="ap-hint">Working…</p>';
        const { ok, data } = await call(U.simulate, body);
        if (!ok) { out.innerHTML = '<p class="ap-err">' + esc(data.message || 'Could not simulate.') + '</p>'; return; }
        out.innerHTML = data.rows.map((r) => {
            const skip = r.status === 'skipped';
            const people = skip ? esc(r.skip_reason || 'Skipped') : (r.people.length ? r.people.map((p) => esc(p.name) + ' <span style="opacity:.7">(' + esc(p.where || p.role || '') + ')</span>').join(', ') : 'Nobody can act yet. ' + (r.scope.includes('unresolved') ? 'The record has no ' + esc(r.scope.split(':')[0].toLowerCase()) + ' recorded.' : UMSC_T('No active officer holds this role here.')));
            return '<div class="dz-sim__step ' + (skip ? 'is-skip' : '') + '"><div class="dz-sim__name"><span class="dz-num" style="width:24px;height:24px;font-size:.72rem">' + r.position + '</span>' + esc(r.name) + (skip ? ' <span class="ap-chip ap-chip--idle">skipped</span>' : '') + '</div><div class="dz-sim__who ' + (!skip && !r.people.length ? 'is-none' : '') + '">' + people + '</div></div>';
        }).join('');
    });

    /* ---------------- history ---------------- */
    function renderHistory() {
        $('#pane-hist').innerHTML = D.history.length ? '<div class="dz-hist">' + D.history.map((h) =>
            '<div class="dz-hist__item ' + (h.status === 'published' ? 'is-live' : '') + '"><div class="dz-hist__head">Version ' + h.version + (h.status === 'published' ? ' <span class="ap-chip ap-chip--ok">Live</span>' : '') + '</div>' +
            '<div class="dz-hist__sub">' + esc(h.at || '') + (h.by ? ' · ' + esc(h.by) : '') + (h.note ? ' · “' + esc(h.note) + '”' : '') + '</div>' +
            (h.changes.length ? '<ul>' + h.changes.map((c) => '<li class="' + c.type + '">' + (c.type === 'added' ? '+ ' : c.type === 'removed' ? '− ' : '~ ') + esc(c.text) + '</li>').join('') + '</ul>' : '<div class="dz-hist__sub">First version</div>') + '</div>').join('') + '</div>'
            : '<p class="ap-muted ap-small">No published versions yet.</p>';
    }

    /* ---------------- tabs ---------------- */
    function tab(name) { $$('.dz-tabs button').forEach((b) => b.classList.toggle('is-on', b.dataset.pane === name)); $$('.dz-pane').forEach((p) => { p.hidden = p.id !== 'pane-' + name; }); }
    $('.dz-tabs').addEventListener('click', (e) => { const b = e.target.closest('button[data-pane]'); if (b) tab(b.dataset.pane); });

    /* ---------------- save / publish / discard ---------------- */
    async function save(quiet) {
        errors = []; warnings = [];
        const { ok, data } = await call(U.save, { steps, settings });
        if (!ok) { errors = data.errors || [data.message]; renderNotes(); toast(errors[0], true); return false; }
        warnings = data.warnings || []; dirty = false; isDraft = true; S.version = data.version; renderNotes(); renderState();
        if (!quiet) toast('Draft saved.');
        return true;
    }
    $('#dz-save').addEventListener('click', () => save());
    $('#dz-discard').addEventListener('click', async () => {
        const sure = await UMSC.confirm({ title: UMSC_T('Discard this draft?'), text: UMSC_T('Your unpublished changes are lost and the live version stays as it is.'), confirmText: UMSC_T('Discard draft'), danger: true });
        if (!sure) return;
        const { ok, data } = await call(U.discard); if (ok) { dirty = false; try { sessionStorage.setItem('ap-toast', 'Draft discarded.'); } catch (e) {} location.reload(); } else toast((data && data.message) || 'Could not discard the draft.', true);
    });

    const dlg = $('#dz-publish-dlg');
    $$('[data-x]', dlg).forEach((b) => b.addEventListener('click', () => dlg.close()));
    $('#dz-publish').addEventListener('click', async () => {
        if (dirty && !(await save(true))) return;
        $('#pub-count').textContent = S.in_flight; $('#pub-reroute-wrap').style.display = S.in_flight ? '' : 'none';
        $('#pub-err').hidden = true; dlg.showModal(); $('#pub-note').focus();
    });
    $('form', dlg).addEventListener('submit', async (e) => {
        e.preventDefault(); const go = $('#pub-go'); go.disabled = true; go.textContent = 'Publishing…';
        const { ok, data } = await call(U.publish, { note: $('#pub-note').value, reroute: $('#pub-reroute').checked });
        if (ok && data.success) { dirty = false; try { sessionStorage.setItem('ap-toast', data.message); } catch (x) {} location.reload(); }
        else { $('#pub-err').textContent = data.message || 'Could not publish.'; $('#pub-err').hidden = false; toast($('#pub-err').textContent, true); go.disabled = false; go.textContent = UMSC_T('Publish now'); }
    });

    document.addEventListener('keydown', (e) => { if ((e.ctrlKey || e.metaKey) && e.key === 's') { e.preventDefault(); if (dirty) save(); } });

    renderState(); renderChain(); renderStepForm(); renderRules(); renderSim(); renderHistory();
}());
