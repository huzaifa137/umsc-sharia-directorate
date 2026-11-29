window.UMSC_T = window.UMSC_T || function (s) { return s; };
/* UMSC bulk import: choose a file -> preview (with every problem row listed) -> confirm -> one-time credentials. */
(function () {
    'use strict';

    var root = document.getElementById('bi-root');
    if (!root) return;

    var $ = function (id) { return document.getElementById(id); };
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    var urls = { preview: root.dataset.previewUrl, commit: root.dataset.commitUrl, batch: root.dataset.batchUrl };

    var dropZone = $('bi-drop'), fileInput = $('bi-file'), chosen = $('bi-chosen'), previewBtn = $('bi-preview-btn');
    var result = $('bi-result'), commitBtn = $('bi-commit-btn');
    var token = null, filename = null, creds = [], credsSaved = false, committing = false;

    function esc(v) { var d = document.createElement('div'); d.textContent = v == null ? '' : String(v); return d.innerHTML; }
    function num(n) { return Number(n || 0).toLocaleString(); }
    function type() { var r = document.querySelector('input[name="import_type"]:checked'); return r ? r.value : 'imaam_directory'; }
    function toast(kind, msg) { if (window.UMSC && UMSC.toast) UMSC.toast(kind, msg); else alert(msg); }
    function busy(btn, on, label) { if (window.UMSC && UMSC.busy) UMSC.busy(btn, on, label); else btn.disabled = on; }

    function step(n) {
        document.querySelectorAll('#bi-steps li').forEach(function (li) {
            var s = +li.dataset.step;
            li.classList.toggle('is-current', s === n);
            li.classList.toggle('is-done', s < n);
        });
    }

    function reset() {
        fileInput.value = '';
        chosen.classList.add('d-none');
        previewBtn.disabled = true;
        result.classList.add('d-none');
        token = null; filename = null;
        step(1);
    }

    function json(res) {
        return res.text().then(function (text) {
            var data;
            try { data = JSON.parse(text); } catch (e) { throw new Error('The server returned an unexpected response (HTTP ' + res.status + ').'); }
            if (!res.ok && !data.message) data.message = 'Request failed (HTTP ' + res.status + ').';
            return data;
        });
    }

    /* ---------- choose type / file ---------- */
    document.querySelectorAll('input[name="import_type"]').forEach(function (r) {
        r.addEventListener('change', function () {
            document.querySelectorAll('[data-cols]').forEach(function (el) { el.classList.toggle('d-none', el.dataset.cols !== type()); });
            reset();
        });
    });

    dropZone.addEventListener('click', function () { fileInput.click(); });
    dropZone.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); fileInput.click(); } });
    ['dragenter', 'dragover'].forEach(function (ev) { dropZone.addEventListener(ev, function (e) { e.preventDefault(); dropZone.classList.add('is-over'); }); });
    ['dragleave', 'drop'].forEach(function (ev) { dropZone.addEventListener(ev, function (e) { e.preventDefault(); dropZone.classList.remove('is-over'); }); });
    dropZone.addEventListener('drop', function (e) { if (e.dataTransfer.files.length) { fileInput.files = e.dataTransfer.files; picked(); } });
    fileInput.addEventListener('change', picked);
    $('bi-remove').addEventListener('click', reset);
    $('bi-cancel-btn').addEventListener('click', reset);

    function picked() {
        var file = fileInput.files[0];
        if (!file) return;
        if (!/\.xlsx?$/i.test(file.name)) { toast('error', UMSC_T('Upload an Excel file (.xlsx or .xls).')); reset(); return; }
        if (file.size > 10 * 1024 * 1024) { toast('error', UMSC_T('That file is larger than 10 MB.')); reset(); return; }
        $('bi-chosen-name').textContent = file.name + ' (' + Math.max(1, Math.round(file.size / 1024)) + ' KB)';
        chosen.classList.remove('d-none');
        previewBtn.disabled = false;
        result.classList.add('d-none');
        step(1);
    }

    /* ---------- preview ---------- */
    function tile(n, label, bad) { return '<div class="bi-tile' + (bad && n ? ' is-bad' : '') + '"><b>' + esc(num(n)) + '</b><span>' + esc(label) + '</span></div>'; }

    previewBtn.addEventListener('click', function () {
        var file = fileInput.files[0];
        if (!file) return;
        busy(previewBtn, true, 'Reading file…');

        var fd = new FormData();
        fd.append('file', file);
        fd.append('import_type', type());

        fetch(urls.preview, { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }, body: fd })
            .then(json)
            .then(function (data) {
                busy(previewBtn, false);
                if (!data.status) {
                    var first = data.errors ? Object.keys(data.errors).map(function (k) { return data.errors[k][0]; })[0] : null;
                    toast('error', first || data.message || 'Unable to read this file.');
                    return;
                }
                token = data.token; filename = data.original_filename;
                draw(data);
                result.classList.remove('d-none');
                step(2);
                result.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            })
            .catch(function (err) { busy(previewBtn, false); toast('error', err.message || 'Unable to read this file.'); });
    });

    function draw(data) {
        var s = data.summary || {}, rows = data.preview || [], isImaam = data.import_type === 'imaam_directory';
        var valid = isImaam ? (s.mosques_found || 0) : (s.accounts_to_create || 0);

        $('bi-tiles').innerHTML = isImaam
            ? tile(s.total_rows, 'Rows') + tile(s.mosques_found, 'Mosques') + tile(s.with_imaam, 'With Imaam') + tile(s.errors, 'Issues', true)
            : tile(s.total_rows, 'Rows') + tile(s.accounts_to_create, 'Accounts to create') + tile(s.errors, 'Issues', true);

        var box = $('bi-issues'), total = data.issues_total || 0;
        if (total) {
            box.innerHTML = '<b><i class="bx bx-error-circle"></i>' + esc(num(total)) + (total === 1 ? ' row has a problem' : ' rows have problems') + '</b><ul>' +
                (data.issues || []).map(function (i) { return '<li><strong>Row ' + esc(i.row_number) + '</strong>' + esc(i.message) + '</li>'; }).join('') +
                (total > (data.issues || []).length ? '<li class="bi-muted">…and ' + esc(num(total - data.issues.length)) + ' more</li>' : '') + '</ul>';
            box.classList.remove('d-none');
        } else {
            box.classList.add('d-none');
        }

        var note = $('bi-skip-note');
        if (total && valid) { note.textContent = 'Rows with problems are skipped. The other ' + num(valid) + ' will be imported.'; note.classList.remove('d-none'); }
        else if (!valid) { note.textContent = UMSC_T('There is nothing valid to import in this file. Correct the rows above and upload it again.'); note.classList.remove('d-none'); }
        else { note.classList.add('d-none'); }
        commitBtn.disabled = !valid;

        if (isImaam) {
            $('bi-head').innerHTML = '<th>Row</th><th>District / county</th><th>Mosque</th><th>Imaam</th>';
            $('bi-body').innerHTML = rows.map(function (r) {
                if (r.type === 'error') return '<tr><td class="bi-num">' + esc(r.row_number) + '</td><td colspan="3" style="color:#b42318">' + esc(r.message) + '</td></tr>';
                return '<tr><td class="bi-num">' + esc(r.row_number) + '</td><td>' + esc(r.district) + ' / ' + esc(r.county) + '</td><td>' + esc(r.mosque) + '</td><td>' + (r.imaam ? esc(r.imaam) : '<span class="bi-muted">—</span>') + '</td></tr>';
            }).join('');
        } else {
            $('bi-head').innerHTML = '<th>Row</th><th>Region</th><th>District</th><th>Name</th><th>Contact</th>';
            $('bi-body').innerHTML = rows.map(function (r) {
                if (r.type === 'error') return '<tr><td class="bi-num">' + esc(r.row_number) + '</td><td colspan="4" style="color:#b42318">' + esc(r.message) + '</td></tr>';
                return '<tr><td class="bi-num">' + esc(r.row_number) + '</td><td>' + esc(r.region) + '</td><td>' + esc(r.district || 'N/A') + '</td><td>' + esc(r.full_name) + '</td><td>' + (r.contact ? esc(r.contact) : '<span class="bi-muted">—</span>') + '</td></tr>';
            }).join('');
        }
    }

    /* ---------- commit ---------- */
    commitBtn.addEventListener('click', function () {
        if (!token || committing) return;
        var ask = (window.UMSC && UMSC.confirm)
            ? UMSC.confirm({ title: UMSC_T('Import these records?'), text: UMSC_T('This creates the accounts and records shown in the preview. It cannot be undone in one step.'), confirmText: UMSC_T('Import now') })
            : Promise.resolve(confirm(UMSC_T('Import these records?')));

        ask.then(function (ok) {
            if (!ok) return;
            committing = true; step(3); busy(commitBtn, true, 'Importing…');

            fetch(urls.commit, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify({ token: token, original_filename: filename, import_type: type() })
            }).then(json).then(function (data) {
                committing = false; busy(commitBtn, false);
                if (!data.status) { step(2); toast('error', data.message || 'Import failed.'); return; }
                token = null;
                creds = data.credentials || [];
                if (creds.length) { showCredentials(); }
                else {
                    toast('success', 'Import complete: ' + data.created + ' created, ' + data.duplicates + ' skipped, ' + data.errors + ' errors.');
                    setTimeout(function () { location.reload(); }, 1400);
                }
            }).catch(function (err) { committing = false; busy(commitBtn, false); step(2); toast('error', err.message || 'Import failed.'); });
        });
    });

    window.addEventListener('beforeunload', function (e) {
        if (committing || (creds.length && !credsSaved)) { e.preventDefault(); e.returnValue = ''; }
    });

    /* ---------- one-time credentials ---------- */
    function showCredentials() {
        credsSaved = false;
        $('bi-cred-body').innerHTML = creds.map(function (c) {
            return '<tr><td>' + esc(c.full_name) + '</td><td>' + esc(c.region) + '</td><td>' + esc(c.district) + '</td><td class="bi-mono">' + esc(c.username) + '</td><td class="bi-mono">' + esc(c.temp_password) + '</td></tr>';
        }).join('');
        bootstrap.Modal.getOrCreateInstance($('bi-cred-modal')).show();
    }

    $('bi-cred-download').addEventListener('click', function () {
        if (!creds.length) return;
        function cell(v) { v = (v == null ? '' : String(v)); if (/^[=+\-@\t\r]/.test(v)) v = "'" + v; return '"' + v.replace(/"/g, '""') + '"'; }
        var csv = '\uFEFFName,Region,District,Username,Temporary Password\n' + creds.map(function (c) {
            return [c.full_name, c.region, c.district, c.username, c.temp_password].map(cell).join(',');
        }).join('\n');
        var a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
        a.download = 'credentials-' + Date.now() + '.csv';
        document.body.appendChild(a); a.click(); a.remove(); URL.revokeObjectURL(a.href);
        credsSaved = true;
    });

    $('bi-cred-done').addEventListener('click', function () {
        function leave() { creds = []; location.reload(); }
        if (credsSaved) { leave(); return; }
        var ask = (window.UMSC && UMSC.confirm)
            ? UMSC.confirm({ title: UMSC_T('Leave without saving?'), text: UMSC_T('The temporary passwords will not be shown again.'), confirmText: UMSC_T('Leave anyway') })
            : Promise.resolve(confirm(UMSC_T('The temporary passwords will not be shown again. Leave anyway?')));
        ask.then(function (ok) { if (ok) leave(); });
    });

    /* ---------- history: rows of one past import ---------- */
    var batchId = null, batchStatus = '', batchPage = 1;
    var pillFor = { created: ['s-done', 'Created'], duplicate: ['s-pending', 'Skipped'], error: ['s-rejected', 'Error'] };

    function loadBatch(reset) {
        if (reset) { batchPage = 1; $('bi-batch-body').innerHTML = '<tr><td colspan="5">Loading…</td></tr>'; }
        var q = '?page=' + batchPage + (batchStatus ? '&status=' + encodeURIComponent(batchStatus) : '');

        fetch(urls.batch + '/' + batchId + q, { headers: { 'Accept': 'application/json' } }).then(json).then(function (d) {
            if (!d.rows) { $('bi-batch-body').innerHTML = '<tr><td colspan="5">' + esc(d.message || 'Could not load these rows.') + '</td></tr>'; return; }
            var b = d.batch;
            $('bi-batch-title').textContent = b.label + ': ' + (b.file || 'workbook');
            $('bi-batch-meta').textContent = b.when + ' by ' + b.by + '. ' + num(b.total) + ' rows: ' + num(b.created) + ' created, ' + num(b.duplicates) + ' skipped, ' + num(b.errors) + ' errors.';
            var html = d.rows.map(function (r) {
                var p = pillFor[r.status] || ['s-other', r.status || '—'];
                return '<tr><td class="bi-mono">' + esc(r.row) + '</td><td><span class="ml-pill ' + p[0] + '">' + esc(p[1]) + '</span></td><td>' + esc(r.name || '—') + '</td><td>' + esc(r.place || '—') + '</td><td>' + esc(r.message || '') + '</td></tr>';
            }).join('') || '<tr><td colspan="5" style="color:#66756c">No rows for this filter.</td></tr>';
            if (reset) $('bi-batch-body').innerHTML = html; else $('bi-batch-body').insertAdjacentHTML('beforeend', html);
            $('bi-batch-more').classList.toggle('d-none', d.page >= d.last_page);
        }).catch(function (err) { $('bi-batch-body').innerHTML = '<tr><td colspan="5">' + esc(err.message) + '</td></tr>'; });
    }

    document.querySelectorAll('.js-batch').forEach(function (btn) {
        btn.addEventListener('click', function () {
            batchId = btn.dataset.id; batchStatus = '';
            document.querySelectorAll('#bi-batch-tabs button').forEach(function (b) { b.classList.toggle('is-on', b.dataset.status === ''); });
            $('bi-batch-title').textContent = UMSC_T('Import rows');
            $('bi-batch-meta').textContent = '';
            $('bi-batch-more').classList.add('d-none');
            bootstrap.Modal.getOrCreateInstance($('bi-batch-modal')).show();
            loadBatch(true);
        });
    });

    $('bi-batch-tabs').addEventListener('click', function (e) {
        var b = e.target.closest('button');
        if (!b) return;
        batchStatus = b.dataset.status;
        document.querySelectorAll('#bi-batch-tabs button').forEach(function (x) { x.classList.toggle('is-on', x === b); });
        loadBatch(true);
    });
    $('bi-batch-more').addEventListener('click', function () { batchPage += 1; loadBatch(false); });
})();
