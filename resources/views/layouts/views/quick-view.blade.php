{{-- Shared "eye icon" quick-view modal. Include ONCE per page, after the table.
     It is self-contained: no extra CSS or JS files, so it works on any list page.

     Usage from a module partial (see divorce-actions-modals / inheritance-actions-modals):

         UmscQV.open({
             url:     '/divorce/12/details',        // JSON endpoint
             title:   'Divorce application',
             record:  '/records/divorce/12',        // optional "Open full record" link
             edit:    '/divorce/12/edit',           // optional "Edit" link
             build:   (data, h) => [ section, section, ... ]
         });

     A section is  { title, icon, rows: [[label, value, {wide, html}]] }   (label/value grid)
                   { title, icon, table: { head: [...], rows: [[...]] } }  (small table)
                   { title, icon, html: '<p>...</p>' }                     (free HTML, already escaped)
                   { people: [ { title, icon, photo, rows } ] }            (side-by-side cards)
     The helper `h` offers esc, dash, date, datetime, money, yn, label, badge. --}}

<style>
    #qvModal .modal-content { border: 0; border-radius: 18px; overflow: hidden; }
    #qvModal .qv-head { background: linear-gradient(135deg, #00580f, #0b7a2a); color: #fff; padding: 1.1rem 1.5rem; display: flex; gap: 1rem; align-items: flex-start; }
    #qvModal .qv-head h5 { color: #fff; margin: 0; font-weight: 700; }
    #qvModal .qv-head small { opacity: .85; display: block; margin-top: .15rem; letter-spacing: .02em; }
    #qvModal .qv-pill { display: inline-block; border-radius: 999px; padding: .2rem .8rem; font-size: .75rem; font-weight: 700; background: rgba(255, 255, 255, .18); border: 1px solid rgba(255, 255, 255, .35); color: #fff; white-space: nowrap; }
    #qvModal .qv-body { background: #f6f8f7; padding: 1.25rem 1.5rem; }
    #qvModal .qv-card { background: #fff; border: 1px solid #e5ebe7; border-radius: 14px; padding: 1rem 1.15rem; margin-bottom: 1rem; }
    #qvModal .qv-card:last-child { margin-bottom: 0; }
    #qvModal .qv-title { display: flex; align-items: center; gap: .5rem; font-size: .8rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: #00580f; margin: 0 0 .75rem; padding-bottom: .55rem; border-bottom: 1px solid #edf2ef; }
    #qvModal .qv-title i { font-size: 1.1rem; }
    #qvModal .qv-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(210px, 1fr)); gap: .75rem 1.25rem; }
    #qvModal .qv-item.wide { grid-column: 1 / -1; }
    #qvModal .qv-item label { display: block; font-size: .7rem; font-weight: 600; color: #7b8a82; text-transform: uppercase; letter-spacing: .04em; margin-bottom: .1rem; }
    #qvModal .qv-item .v { color: #1f2d27; font-weight: 500; word-break: break-word; white-space: pre-line; }
    #qvModal .qv-item .v.empty { color: #aab5af; font-weight: 400; }
    #qvModal .qv-people { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 1rem; margin-bottom: 1rem; }
    #qvModal .qv-people .qv-card { margin-bottom: 0; }
    #qvModal .qv-photo { width: 84px; height: 104px; object-fit: cover; border-radius: 10px; border: 1px solid #e5ebe7; float: right; margin: 0 0 .5rem .75rem; }
    #qvModal table.qv-table { width: 100%; font-size: .85rem; }
    #qvModal .qv-table th { font-size: .7rem; text-transform: uppercase; letter-spacing: .04em; color: #7b8a82; font-weight: 600; padding: .35rem .5rem; border-bottom: 1px solid #edf2ef; white-space: nowrap; }
    #qvModal .qv-table td { padding: .45rem .5rem; border-bottom: 1px solid #f2f5f3; vertical-align: top; }
    #qvModal .qv-table tr:last-child td { border-bottom: 0; }
    #qvModal .qv-table .num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
    #qvModal .qv-alert { border-radius: 10px; padding: .6rem .85rem; font-size: .85rem; margin-bottom: .5rem; border: 1px solid; }
    #qvModal .qv-alert.info { background: #eef6ff; border-color: #cfe3fb; color: #1c4f8f; }
    #qvModal .qv-alert.warning { background: #fff8e8; border-color: #f6e0a8; color: #8a5a00; }
    #qvModal .qv-alert.danger { background: #fff0f0; border-color: #f3c6c6; color: #9b1c1c; }
    #qvModal .qv-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: .75rem; margin-bottom: 1rem; }
    #qvModal .qv-stat { background: #fff; border: 1px solid #e5ebe7; border-radius: 14px; padding: .75rem 1rem; }
    #qvModal .qv-stat small { display: block; color: #7b8a82; font-size: .7rem; text-transform: uppercase; letter-spacing: .04em; font-weight: 600; }
    #qvModal .qv-stat b { font-size: 1.15rem; color: #00580f; }
    #qvModal .qv-state { text-align: center; padding: 3rem 1rem; color: #6b7b73; }
    #qvModal .badge-soft { display: inline-block; border-radius: 999px; padding: .1rem .6rem; font-size: .72rem; font-weight: 700; }
    #qvModal .badge-soft.ok { background: #e3f5ea; color: #0b7a2a; }
    #qvModal .badge-soft.no { background: #fdeaea; color: #b42318; }
    #qvModal .badge-soft.mute { background: #eef1ef; color: #55655c; }
    #qvModal .qv-doc { display: inline-flex; align-items: center; gap: .4rem; border: 1px solid #d9e4dd; border-radius: 10px; padding: .35rem .7rem; margin: 0 .4rem .4rem 0; text-decoration: none; color: #136a3b; font-size: .85rem; background: #fff; }
    #qvModal .qv-doc:hover { background: #f1f8f3; }
    @media print { #qvModal .modal-footer, #qvModal .btn-close { display: none; } }
</style>

<div class="modal fade" id="qvModal" tabindex="-1" aria-labelledby="qvTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content shadow-lg">
            <div class="qv-head">
                <div class="flex-grow-1">
                    <h5 id="qvTitle">Details</h5>
                    <small id="qvSub"></small>
                </div>
                <span class="qv-pill" id="qvStatus" hidden></span>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body qv-body" id="qvBody"></div>
            <div class="modal-footer bg-light">
                <a href="#" class="btn btn-outline-success me-auto" id="qvRecord" hidden><i class="bx bx-folder-open me-1"></i>Open full record</a>
                <a href="#" class="btn btn-outline-primary" id="qvEdit" hidden><i class="bx bx-edit-alt me-1"></i>Edit</a>
                <button type="button" class="btn btn-secondary px-4" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
    (function () {
        const el = id => document.getElementById(id);
        let token = 0;

        const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const blank = v => v === null || v === undefined || String(v).trim() === '';
        const dash = v => blank(v) ? '<span class="v empty">Not recorded</span>' : esc(v);

        const h = {
            esc,
            blank,
            dash,
            date(v) {
                if (blank(v)) return '';
                const d = new Date(String(v).length === 10 ? v + 'T00:00:00' : v);
                return isNaN(d) ? String(v) : d.toLocaleDateString('en-GB', { day: 'numeric', month: 'long', year: 'numeric' });
            },
            datetime(v) {
                if (blank(v)) return '';
                const d = new Date(v);
                return isNaN(d) ? String(v) : d.toLocaleString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
            },
            money(v) {
                if (blank(v)) return '';
                const n = Number(v);
                return isNaN(n) ? String(v) : 'UGX ' + n.toLocaleString('en-US', { maximumFractionDigits: 2 });
            },
            num(v) { return Number(v || 0).toLocaleString('en-US', { maximumFractionDigits: 2 }); },
            label(map, v) {
                if (blank(v)) return '';
                if (map && !Array.isArray(map) && Object.prototype.hasOwnProperty.call(map, v)) return map[v];
                return String(v).replace(/_/g, ' ').replace(/^./, c => c.toUpperCase());
            },
            yn(v) {
                if (blank(v)) return '';
                const yes = ['yes', 'y', '1', 'true'].includes(String(v).toLowerCase());
                return yes ? 'Yes' : 'No';
            },
            join(...parts) { return parts.filter(p => !blank(p)).join(', '); },
            words(...parts) { return parts.filter(p => !blank(p)).join(' '); },
            badge(text, kind) { return '<span class="badge-soft ' + (kind || 'mute') + '">' + esc(text) + '</span>'; },
        };

        function row(r) {
            const [label, value, opt] = r;
            const o = opt || {};
            const inner = o.html ? (blank(value) ? '<span class="v empty">Not recorded</span>' : value) : dash(value);
            return '<div class="qv-item' + (o.wide ? ' wide' : '') + '"><label>' + esc(label) + '</label><div class="v">' + inner + '</div></div>';
        }

        function title(s) {
            return '<h6 class="qv-title"><i class="bx ' + esc(s.icon || 'bx-detail') + '"></i>' + esc(s.title) + '</h6>';
        }

        function card(s) {
            let body = '';
            if (s.rows) body = '<div class="qv-grid">' + s.rows.filter(Boolean).map(row).join('') + '</div>';
            else if (s.table) body = table(s.table);
            else if (s.html) body = s.html;
            return '<div class="qv-card">' + (s.title ? title(s) : '') + body + '</div>';
        }

        function table(t) {
            if (!t.rows.length) return '<div class="text-muted small">' + esc(t.empty || 'Nothing recorded.') + '</div>';
            const right = new Set(t.right || []);
            const head = t.head.map((c, i) => '<th' + (right.has(i) ? ' class="num"' : '') + '>' + esc(c) + '</th>').join('');
            const body = t.rows.map(r => '<tr>' + r.map((c, i) => '<td' + (right.has(i) ? ' class="num"' : '') + '>' + (c && c.__html !== undefined ? c.__html : dash(c)) + '</td>').join('') + '</tr>').join('');
            return '<div class="table-responsive"><table class="qv-table"><thead><tr>' + head + '</tr></thead><tbody>' + body + '</tbody></table></div>';
        }

        function render(sections) {
            return sections.filter(Boolean).map(s => {
                if (s.people) {
                    return '<div class="qv-people">' + s.people.map(p =>
                        '<div class="qv-card">' + title(p) + (p.photo ? '<img class="qv-photo" alt="" src="' + esc(p.photo) + '" onerror="this.remove()">' : '') +
                        '<div class="qv-grid" style="grid-template-columns:1fr 1fr">' + p.rows.filter(Boolean).map(row).join('') + '</div></div>').join('') + '</div>';
                }
                if (s.raw) return s.raw;
                return card(s);
            }).join('');
        }

        function setLink(id, href) {
            const a = el(id);
            if (href) { a.href = href; a.hidden = false; } else { a.hidden = true; }
        }

        async function open(cfg) {
            const my = ++token;
            el('qvTitle').textContent = cfg.title || 'Details';
            el('qvSub').textContent = '';
            el('qvStatus').hidden = true;
            setLink('qvRecord', cfg.record);
            setLink('qvEdit', cfg.edit);
            el('qvBody').innerHTML = '<div class="qv-state"><div class="spinner-border text-success mb-3" role="status"></div><div>Loading the full record...</div></div>';
            bootstrap.Modal.getOrCreateInstance(el('qvModal')).show();

            try {
                const res = await fetch(cfg.url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
                if (my !== token) return;
                if (!res.ok) {
                    throw new Error(res.status === 403 ? 'You do not have access to this record.'
                        : res.status === 404 ? 'This record could not be found. It may have been deleted.'
                        : 'The record could not be loaded (error ' + res.status + ').');
                }
                const data = await res.json();
                if (my !== token) return;

                const meta = cfg.meta ? cfg.meta(data, h) : {};
                if (meta.sub) el('qvSub').textContent = meta.sub;
                if (meta.status) { el('qvStatus').textContent = meta.status; el('qvStatus').hidden = false; }
                el('qvBody').innerHTML = render(cfg.build(data, h));
            } catch (err) {
                if (my !== token) return;
                el('qvBody').innerHTML = '<div class="qv-state"><i class="bx bx-error-circle fs-1 text-danger"></i><p class="mt-2 mb-3">' + esc(err.message || 'Something went wrong.') + '</p>' +
                    '<button type="button" class="btn btn-sm btn-outline-success" id="qvRetry">Try again</button></div>';
                el('qvRetry').addEventListener('click', () => open(cfg));
            }
        }

        window.UmscQV = { open, h };
    })();
</script>
