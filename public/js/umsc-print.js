/* UMSC print reports
   Turns whatever page the officer is on into a clean, professional report when they print (any Print button,
   Ctrl/Cmd+P, or the browser menu). Nothing on the page is screenshotted: the headings, figures, tables, lists and
   charts are READ from the page, then laid out in a letterhead, KPI tiles, aligned tables and chart images by
   public/css/umsc-print.css. The live page is never changed.

   How it works
     beforeprint  -> build #umsc-print-sheet from #main-content, add body.umsc-printing, pick portrait/landscape
     afterprint   -> remove both again
   Opt-outs: put data-print="native" on <body> or any wrapper to keep the browser's normal printing; mark any element
   data-print-skip to leave it out of the report; data-print-only for things that should only appear on paper.
   Pages that print themselves (certificates, the Nikah preview dialog) are left alone. */
(function () {
    'use strict';

    var SHEET = 'umsc-print-sheet', PAGE_STYLE = 'umsc-print-page';

    /* ---------- what never belongs on paper ---------- */
    var SKIP = [
        'script', 'style', 'noscript', 'template', 'button', 'input', 'select', 'textarea', 'iframe', 'nav', 'audio', 'video',
        '.dropdown-menu', '.modal', '.modal-backdrop', '.no-print', '[data-print-skip]', '.visually-hidden', '.sr-only', '.s-skip',
        '.layout-menu', '.layout-navbar', '.content-footer', '.layout-overlay', '.drag-target', '.bn', '.bn-sheet', '.bn-backdrop',
        '.s-pal', '.swal2-container', '.ud-toast', '.ap-toasts', '.ud-busy', '.umsc-btt', '.umsc-loader', '.umsc-topbar', '.np', '.umsc-dv',
        '.dataTables_filter', '.dataTables_length', '.dataTables_paginate', '.pagination', '.ud-export', '.ud-strip', '.ud-tools', '.ud-hero__photo',
        '.ud-hero__shade', '.md-actions', '.rg-actions', '.rg-tools', '.rg-toggle', '.ud-toggle', '.ud-range', '.rg-period', '.ud-panel__tools',
        '.ud-go', '.rg-desk__cta', '.rg-hero__art', '.apexcharts-toolbar', '.apexcharts-tooltip', '.apexcharts-menu', '.rec-index', '.ml-hero-actions',
        '.ml-crumbs', '[class*="crumb"]', '.nav-tabs', '.nav-pills', '.ml-bar', '.ml-global', '.spark', '.ud-live', '.ar-cta', '.ud-tabs',
        '.ml-btn', '.rg-btn', '.md-btn', '.btn', '[class*="-btn"]', '[role="button"]', '[data-bs-toggle]', '[data-bs-dismiss]', '.rec-link',
        '.select2-container', '#' + SHEET, '[data-d-hide]'
    ].join(',');

    function skip(el) {
        if (el.nodeType !== 1) return false;
        if (el.matches(SKIP)) return true;
        if (el.hasAttribute('hidden') || el.classList.contains('d-none')) return true;
        if (el.getAttribute('aria-hidden') === 'true' && !(el.textContent || '').trim()) return true;
        return false;
    }
    function shown(el) {   // takes part in layout (not display:none / collapsed tab / closed panel)
        if (el.namespaceURI === 'http://www.w3.org/2000/svg') return true;
        return !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length);
    }
    var BLOCK = /^(div|p|li|ul|ol|dl|dt|dd|tr|section|article|header|footer|aside|h[1-6]|table|br|figure|form|fieldset)$/;
    var NUM = /^[-+▲▼↑↓]?\s*\d[\d.,\s]*\s*(%|[a-zA-Z]{0,3})?$/;
    var DASH = /^[—–-]$/;

    /* ---------- text ---------- */
    function clean(s) { return String(s || '').replace(/\s+/g, ' ').trim(); }

    // Walks an element's visible text. Returns tokens; BLOCK boundaries become '\u0001' so cells can be joined sensibly.
    function walkText(node, out) {
        if (node.nodeType === 3) { var t = clean(node.nodeValue); if (t) out.push(t); return; }
        if (node.nodeType !== 1 || skip(node) || !shown(node)) return;
        var tag = node.tagName.toLowerCase();
        if (tag === 'svg' || tag === 'canvas') return;
        if (node.matches('.count[data-to]') && node.getAttribute('data-to') !== '') {
            var dec = parseInt(node.getAttribute('data-decimals'), 10) || 0, v = parseFloat(node.getAttribute('data-to'));
            if (!isNaN(v)) { out.push(v.toLocaleString('en-US', { minimumFractionDigits: dec, maximumFractionDigits: dec })); return; }
        }
        var blk = BLOCK.test(tag) || (typeof node.className === 'string' && /(^|[\s_-])(tag|badge|pill|chip|status)(\s|$|_)/.test(node.className));
        if (blk) out.push('\u0001');
        for (var c = node.firstChild; c; c = c.nextSibling) walkText(c, out);
        if (blk) out.push('\u0001');
    }
    function joinTok(a) {   // no space before , . ; : ! ? % ) and none after (
        return a.reduce(function (acc, t) { return acc + (acc && !/^[,.;:!?%)]/.test(t) && !/\($/.test(acc) ? ' ' : '') + t; }, '');
    }
    function tokens(el) { var o = []; walkText(el, o); return o.filter(function (t) { return t !== '\u0001'; }); }
    function flat(el, sep) {
        var o = []; walkText(el, o);
        var segs = [], cur = [];
        o.forEach(function (t) { if (t === '\u0001') { if (cur.length) { segs.push(joinTok(cur)); cur = []; } } else cur.push(t); });
        if (cur.length) segs.push(joinTok(cur));
        return clean(segs.join(sep || ' · '));
    }
    function isNum(s) { return NUM.test(s) && !DASH.test(s); }

    /* ---------- blocks ---------- */
    var out, pageTitle, sawTitle;

    function push(b) { out.push(b); }
    function lastIs(type) { return out.length && out[out.length - 1].type === type; }

    function headingLevel(el) {
        var m = /^h([1-6])$/.exec(el.tagName.toLowerCase());
        if (m) return Math.min(+m[1], 3);
        var c = el.className || '';
        if (/(^|\s)(ud-title|rg-title|ml-title|md-title)/.test(c)) return 1;
        if (/heading/.test(c)) return 2;
        return 3;
    }
    function isTitle(el) {
        if (/^h[1-6]$/.test(el.tagName.toLowerCase())) return true;
        return typeof el.className === 'string' && /(^|\s)[a-z]+(-[a-z]+)*(-|__)(title|heading)(\s|$)/.test(el.className) && !el.querySelector('div,p,ul,table');
    }

    function tableBlock(t) {
        var rowsEls = [].slice.call(t.rows).filter(function (r) { return shown(r) && !skip(r); });
        if (!rowsEls.length) return null;
        var headRow = null;
        if (t.tHead && t.tHead.rows.length) headRow = t.tHead.rows[t.tHead.rows.length - 1];
        else if (rowsEls[0].querySelector('th') && !rowsEls[0].querySelector('td')) headRow = rowsEls[0];
        var body = rowsEls.filter(function (r) { return r !== headRow && !(t.tHead && t.tHead.contains(r)); });
        var cols = 0, grid = [], notes = [];
        body.forEach(function (r) {
            var cells = [].slice.call(r.cells).filter(function (c) { return !skip(c); });
            if (cells.length === 1 && (cells[0].colSpan || 1) > 1) { notes.push(flat(cells[0])); return; }   // "No records" / group rows
            var row = cells.map(function (c) {
                return { t: flat(c), chk: !!c.querySelector('input[type=checkbox],input[type=radio]'), acts: !!c.querySelector('button,.btn,[class*="-btn"],.dropdown') && !flat(c).replace(/\b(view|edit|delete|open|print|more|actions?)\b/gi, '').trim() };
            });
            cols = Math.max(cols, row.length); grid.push(row);
        });
        var head = headRow ? [].slice.call(headRow.cells).filter(function (c) { return !skip(c); }).map(function (c) { return flat(c); }) : [];
        cols = Math.max(cols, head.length);
        if (!grid.length) { return notes.length ? { type: 'note', text: notes.join(' ') } : null; }
        var keep = [];
        for (var i = 0; i < cols; i++) {
            var cells = grid.map(function (r) { return r[i]; }).filter(Boolean);
            var empty = cells.every(function (c) { return !c.t || DASH.test(c.t); });
            var chk = cells.some(function (c) { return c.chk; });
            var acts = cells.length && cells.every(function (c) { return !c.t || c.acts; });
            var h = (head[i] || '').toLowerCase();
            keep[i] = !(chk || acts || (empty && !head[i]) || /^(actions?|options?|select|manage)$/.test(h) && cells.every(function (c) { return !c.t || c.acts || c.t.length < 12; }));
        }
        var idx = keep.map(function (k, i) { return k ? i : -1; }).filter(function (i) { return i >= 0; });
        if (!idx.length) return null;
        var rows = grid.map(function (r) { return idx.map(function (i) { return r[i] ? r[i].t : ''; }); });
        var info = t.closest('.dataTables_wrapper');
        info = info && info.querySelector('.dataTables_info');
        var foot = t.tFoot ? [].slice.call(t.tFoot.rows).map(function (r) { return idx.map(function (i) { return r.cells[i] ? flat(r.cells[i]) : ''; }); }) : [];
        return {
            type: 'table', head: head.length ? idx.map(function (i) { return head[i] || ''; }) : null, rows: rows, foot: foot,
            num: idx.map(function (c, k) { var vals = rows.map(function (r) { return r[k]; }).filter(function (v) { return v && !DASH.test(v); }); return vals.length > 0 && vals.every(function (v) { return /^[-+]?\d[\d,.\s]*%?$/.test(v); }); }),
            nw: idx.map(function (c, k) { return rows.every(function (r) { return (r[k] || '').length <= 14; }); }),
            note: info ? clean(info.textContent) : (notes.length ? notes.join(' ') : '')
        };
    }

    // Reads the numbers straight out of the rendered chart (ApexCharts writes each value onto its shapes), so no
    // access to the chart object is needed and it works for every dashboard chart.
    function chartData(host) {
        try {
            var svg = host.querySelector('svg.apexcharts-svg');
            if (!svg || svg.querySelector('.apexcharts-heatmap-rect,.apexcharts-treemap-rect')) return null;
            var pies = [].slice.call(svg.querySelectorAll('.apexcharts-pie-area,.apexcharts-radialbar-area')).filter(function (n) { return n.getAttribute('data:value') !== null; });
            if (pies.length) {
                var radial = !!svg.querySelector('.apexcharts-radialbar-area');
                var rows = pies.map(function (n, i) {
                    var g = n.closest('[seriesName]');
                    return [g ? g.getAttribute('seriesName') : ('#' + (i + 1)), fmt(parseFloat(n.getAttribute('data:value')))];
                });
                return rows.length > 14 ? null : { head: ['', radial ? 'Value (%)' : 'Value'], rows: rows };
            }
            var pts = [].slice.call(svg.querySelectorAll('[val][j]'));
            if (!pts.length) return null;
            var sers = {}, order = [];
            pts.forEach(function (n) {
                var g = n.closest('[data\\:realIndex]');
                var k = g ? g.getAttribute('data:realIndex') : (n.getAttribute('index') || '0');
                var j = parseInt(n.getAttribute('j'), 10);
                if (!sers[k]) { sers[k] = { pts: {}, name: '' }; order.push(k); }
                if (sers[k].pts[j] === undefined) sers[k].pts[j] = n.getAttribute('val');
            });
            order.sort(function (a, b) { return a - b; });
            order.forEach(function (k) {
                var named = svg.querySelector('.apexcharts-series[data\\:realIndex="' + k + '"][seriesName]');
                sers[k].name = named ? named.getAttribute('seriesName') : '';
            });
            var cats = [].slice.call(svg.querySelectorAll('.apexcharts-xaxis-texts-g text')).map(function (t) { var ts = t.querySelector('tspan'); return clean(ts ? ts.textContent : t.textContent); });
            var n = Math.max.apply(null, order.map(function (k) { return Math.max.apply(null, Object.keys(sers[k].pts).map(Number)) + 1; }));
            if (!n || n > 14 || order.length > 6 || n * order.length > 90) return null;
            var out = [];
            for (var i = 0; i < n; i++) {
                out.push([cats[i] || String(i + 1)].concat(order.map(function (k) { var v = sers[k].pts[i]; return v === undefined ? '—' : fmt(parseFloat(v)); })));
            }
            return { head: [''].concat(order.map(function (k, x) { return sers[k].name || ('Series ' + (x + 1)); })), rows: out };
        } catch (e) { return null; }
    }
    function fmt(v) { return (v === null || v === undefined || v === '') ? '—' : (typeof v === 'number' ? (+v.toFixed(2)).toLocaleString('en-US') : String(v)); }

    function chartBlock(host) {
        var svg = host.querySelector('svg.apexcharts-svg') || host.querySelector('svg:not(.apexcharts-legend-marker)');
        var cv = !svg && host.querySelector('canvas');
        var node = svg || cv;
        if (!node || !shown(node) || node.getBoundingClientRect().height < 70) return null;
        var html = '';
        if (svg) {
            var c = svg.cloneNode(true), w = parseFloat(svg.getAttribute('width')) || svg.getBoundingClientRect().width, h = parseFloat(svg.getAttribute('height')) || svg.getBoundingClientRect().height;
            [].slice.call(c.querySelectorAll('foreignObject,.apexcharts-toolbar,.apexcharts-tooltip,.apexcharts-xcrosshairs,.apexcharts-ycrosshairs,.apexcharts-yaxis-annotations,.apexcharts-xaxis-annotations')).forEach(function (n) { n.remove(); });
            if (!c.getAttribute('viewBox')) c.setAttribute('viewBox', '0 0 ' + Math.round(w) + ' ' + Math.round(h));
            c.removeAttribute('width'); c.removeAttribute('height'); c.removeAttribute('style'); c.setAttribute('preserveAspectRatio', 'xMidYMid meet');
            html = c.outerHTML;
        } else {
            try { html = '<img alt="" src="' + cv.toDataURL('image/png') + '">'; } catch (e) { return null; }
        }
        var legend = [].slice.call(host.querySelectorAll('.apexcharts-legend-series')).filter(shown).map(function (s) {
            var m = s.querySelector('.apexcharts-legend-marker');
            return { c: (m && getComputedStyle(m).backgroundColor) || '#136a3b', t: clean(s.textContent) };
        });
        return { type: 'chart', html: html, legend: legend, data: chartData(host), ratio: h && w ? Math.max(.25, Math.min(.9, h / w)) : .45 };
    }

    function tilesOf(el, kids) {
        return kids.map(function (k) {
            var tk = tokens(k);
            if (!tk.length) return null;
            var vi = -1;
            for (var i = 0; i < tk.length; i++) { if (isNum(tk[i]) || (tk[i] === '—' && tk.length > 1)) { vi = i; break; } }
            var value = '', unit = '', label = '', notes = [];
            if (vi >= 0) {
                value = tk[vi];
                var rest = tk.filter(function (_, i) { return i !== vi; });
                if (tk[vi + 1] && tk[vi + 1].length <= 3 && !isNum(tk[vi + 1])) { unit = tk[vi + 1]; rest = rest.filter(function (t) { return t !== unit; }); }
                label = rest.shift() || '';
                notes = rest;
            } else {   // label / value pair, e.g. <dt>Reference</dt><dd>NK-0001</dd>
                label = tk[0]; value = tk.length > 1 ? tk[1] : ''; notes = tk.slice(2);
                if (tk.length === 1) { label = ''; value = tk[0]; }
            }
            return { label: label, value: value, unit: unit, notes: notes, solo: tk.length === 1 };
        }).filter(Boolean);
    }
    function sig(k) { return (typeof k.className === 'string' ? k.className.split(/\s+/)[0] : '') + '|' + k.tagName; }
    function tileGroup(el) {
        var kids = [].slice.call(el.children).filter(function (k) { return !skip(k) && shown(k); });
        if (kids.length < 2 || kids.length > 30) return null;
        var tag = el.tagName.toLowerCase();
        if (tag === 'ul' || tag === 'ol' || tag === 'tbody' || tag === 'tr') return null;
        var s = sig(kids[0]);
        for (var i = 0; i < kids.length; i++) {
            var k = kids[i];
            if (sig(k) !== s) return null;
            if (k.querySelector('table,svg:not(.bx),canvas,ul,ol,h1,h2,h3,h4,p,.apexcharts-canvas')) return null;
            var t = tokens(k);
            if (!t.length || t.length > 9 || t.join(' ').length > 170) return null;
        }
        return kids;
    }

    function kvBlock(dl) {
        var pairs = [];
        function add(dt, dd) { if (dt && dd) { var l = flat(dt), v = flat(dd); if (l) pairs.push([l, v || '—']); } }
        [].slice.call(dl.children).forEach(function (c) {
            if (skip(c) || !shown(c)) return;
            if (c.tagName === 'DIV') add(c.querySelector('dt'), c.querySelector('dd'));
        });
        if (!pairs.length) { var dts = dl.querySelectorAll(':scope > dt'); [].forEach.call(dts, function (dt) { add(dt, dt.nextElementSibling); }); }
        return pairs.length ? { type: 'kv', pairs: pairs } : null;
    }

    function listBlock(ul) {
        var items = [].slice.call(ul.children).filter(function (li) { return !skip(li) && shown(li); }).map(function (li) { return tokens(li); }).filter(function (t) { return t.length; });
        if (!items.length) return null;
        var n = items[0].length;
        var same = n >= 2 && n <= 6 && items.every(function (t) { return t.length === n; });
        return same ? { type: 'grid', rows: items } : { type: 'list', items: items.map(function (t) { return { main: t[0], meta: t.slice(1).join(' · ') }; }) };
    }

    function walk(el) {
        if (el.nodeType !== 1 || skip(el) || !shown(el)) return;
        var tag = el.tagName.toLowerCase();

        if (isTitle(el)) {
            var text = flat(el, ' ');
            if (!text) return;
            var lvl = headingLevel(el);
            if (lvl === 1 && !sawTitle) { sawTitle = true; pageTitle = text; return; }
            push({ type: 'h', level: lvl === 1 ? 2 : lvl, text: text });
            return;
        }
        if (tag === 'table') { var tb = tableBlock(el); if (tb) push(tb); return; }
        if (tag === 'dl') { var kv = kvBlock(el); if (kv) push(kv); else [].forEach.call(el.children, walk); return; }
        if (tag === 'ul' || tag === 'ol') { var lb = listBlock(el); if (lb) push(lb); return; }

        if (el.matches('.ud-chart, .apexcharts-canvas, [id^="chart-"], canvas')) {
            var cb = chartBlock(el); if (cb) { push(cb); return; }
            if (tag === 'canvas') return;
        }

        var tg = tileGroup(el);
        if (tg) { var tl = tilesOf(el, tg); if (tl.length) { push({ type: 'tiles', items: tl, chips: tl.every(function (t) { return t.solo; }) }); return; } }

        // a leaf block of text (paragraph, caption, note)
        if (!el.querySelector('div,section,article,p,ul,ol,table,dl,h1,h2,h3,h4,h5,h6,svg,canvas,form,header,footer,aside')) {
            var s = flat(el);
            if (s && !(lastIs('p') && out[out.length - 1].text === s)) push({ type: 'p', text: s, sub: /(sub|lede|muted|hint|note|date)/.test(el.className || '') });
            return;
        }
        [].forEach.call(el.children, walk);
        // direct text next to child blocks (rare): keep it
        var direct = [].filter.call(el.childNodes, function (n) { return n.nodeType === 3 && clean(n.nodeValue).length > 1; }).map(function (n) { return clean(n.nodeValue); }).join(' ');
        if (direct && el.children.length) push({ type: 'p', text: direct, sub: false });
    }

    /* ---------- report chrome ---------- */
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
    function q(sel) { return document.querySelector(sel); }

    function context() {
        var nameEl = q('.s-user .s-user-meta strong') || q('.s-menu-head strong');
        var roleEl = q('.s-user .s-user-meta span') || q('.s-menu-head span');
        var meta = [];
        var now = new Date();
        meta.push(['Printed on', now.toLocaleDateString('en-GB', { day: 'numeric', month: 'long', year: 'numeric' }) + ', ' + now.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' })]);
        if (nameEl) meta.push(['Printed by', clean(nameEl.textContent) + (roleEl ? ' (' + clean(roleEl.textContent) + ')' : '')]);
        var view = [];
        [].slice.call(document.querySelectorAll('#main-content .ud-range .is-on, #main-content .rg-period .is-on, #main-content #md-trange .is-on, #main-content .ud-tabs .is-on')).forEach(function (b) {
            var t = clean(b.textContent); if (t && view.indexOf(t) < 0) view.push(t);
        });
        if (view.length) meta.push(['View', view.join(' · ')]);
        var f = [];
        [].slice.call(document.querySelectorAll('#main-content select, #main-content input[type=text], #main-content input[type=search], #main-content input[type=date]')).forEach(function (i) {
            if (i.closest('.modal,table,.dataTables_wrapper,.select2-container') || !shown(i)) return;
            var v = i.tagName === 'SELECT' ? (i.value ? clean(i.options[i.selectedIndex].text) : '') : clean(i.value);
            if (!v) return;
            var lab = i.id && q('label[for="' + i.id + '"]');
            var name = clean(lab ? lab.textContent : (i.getAttribute('aria-label') || i.getAttribute('placeholder') || i.name || '')).replace(/[:*]$/, '');
            f.push(name ? name + ': ' + v : v);
        });
        if (f.length) meta.push(['Filters', f.slice(0, 8).join(' · ')]);
        var logo = q('.s-brand-badge img');
        return { meta: meta, logo: logo ? logo.getAttribute('src') : '' };
    }

    function render(blocks, title, ctx) {
        var h = '';
        h += '<header class="pt-head"><div class="pt-brand">' + (ctx.logo ? '<img src="' + esc(ctx.logo) + '" alt="">' : '') +
            '<div><strong>Directorate of Sharia</strong><span>Uganda Muslim Supreme Council</span></div></div>' +
            '<div class="pt-doc"><span>Official report</span><b>' + esc(new Date().toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' })) + '</b></div></header>';
        h += '<div class="pt-rule"></div><h1 class="pt-title">' + esc(title) + '</h1>';
        h += '<dl class="pt-meta">' + ctx.meta.map(function (m) { return '<div><dt>' + esc(m[0]) + '</dt><dd>' + esc(m[1]) + '</dd></div>'; }).join('') + '</dl>';
        h += '<main class="pt-body">';
        blocks.forEach(function (b) { h += blockHtml(b); });
        h += '</main>';
        return h;
    }

    function tableHtml(t, cls) {
        var h = '<div class="pt-tablewrap ' + (cls || '') + ' pt-cols-' + Math.min(t.rows[0] ? t.rows[0].length : 0, 12) + '"><table class="pt-table">';
        if (t.head) h += '<thead><tr>' + t.head.map(function (c, i) { return '<th' + (t.num[i] ? ' class="num"' : '') + '>' + esc(c) + '</th>'; }).join('') + '</tr></thead>';
        h += '<tbody>' + t.rows.map(function (r) { return '<tr>' + r.map(function (c, i) { return '<td class="' + (t.num[i] ? 'num ' : '') + (t.nw[i] ? 'nw' : '') + '">' + esc(c) + '</td>'; }).join('') + '</tr>'; }).join('') + '</tbody>';
        if (t.foot && t.foot.length) h += '<tfoot>' + t.foot.map(function (r) { return '<tr>' + r.map(function (c, i) { return '<td class="' + (t.num[i] ? 'num' : '') + '">' + esc(c) + '</td>'; }).join('') + '</tr>'; }).join('') + '</tfoot>';
        return h + '</table>' + (t.note ? '<p class="pt-tnote">' + esc(t.note) + '</p>' : '') + '</div>';
    }

    function blockHtml(b) {
        switch (b.type) {
            case 'h': return '<h' + (b.level + 1) + ' class="pt-h pt-h' + b.level + '">' + esc(b.text) + '</h' + (b.level + 1) + '>';
            case 'p': return '<p class="pt-p' + (b.sub ? ' pt-sub' : '') + '">' + esc(b.text) + '</p>';
            case 'note': return '<p class="pt-empty">' + esc(b.text) + '</p>';
            case 'table': return tableHtml(b);
            case 'tiles':
                if (b.chips) return '<div class="pt-chips">' + b.items.map(function (t) { return '<span>' + esc(t.value) + '</span>'; }).join('') + '</div>';
                return '<div class="pt-tiles pt-n' + Math.min(b.items.length, 4) + '">' + b.items.map(function (t) {
                    return '<div class="pt-tile"><span class="pt-tl">' + esc(t.label) + '</span><b class="pt-tv">' + esc(t.value) + (t.unit ? '<small>' + esc(t.unit) + '</small>' : '') + '</b>' +
                        (t.notes.length ? '<span class="pt-tn">' + esc(t.notes.join(' · ')) + '</span>' : '') + '</div>';
                }).join('') + '</div>';
            case 'kv':
                var wide = b.pairs.some(function (p) { return p[1].length > 70; });
                return '<dl class="pt-kv' + (wide ? ' pt-kv1' : '') + '">' + b.pairs.map(function (p) { return '<div><dt>' + esc(p[0]) + '</dt><dd>' + esc(p[1]) + '</dd></div>'; }).join('') + '</dl>';
            case 'grid':
                return '<div class="pt-tablewrap"><table class="pt-table pt-plain"><tbody>' + b.rows.map(function (r) {
                    return '<tr>' + r.map(function (c, i) { return '<td class="' + (isNum(c) ? 'num' : '') + (i === 0 ? ' pt-first' : '') + '">' + esc(c) + '</td>'; }).join('') + '</tr>';
                }).join('') + '</tbody></table></div>';
            case 'list':
                return '<ul class="pt-list">' + b.items.map(function (i) { return '<li><span>' + esc(i.main) + '</span>' + (i.meta ? '<em>' + esc(i.meta) + '</em>' : '') + '</li>'; }).join('') + '</ul>';
            case 'chart':
                return '<figure class="pt-chart" style="--r:' + b.ratio + '">' + b.html +
                    (b.legend.length ? '<figcaption>' + b.legend.map(function (l) { return '<span><i style="background:' + esc(l.c) + '"></i>' + esc(l.t) + '</span>'; }).join('') + '</figcaption>' : '') +
                    (b.data ? tableHtml({ head: b.data.head, rows: b.data.rows, foot: [], num: b.data.head.map(function (_, i) { return i > 0; }), nw: b.data.head.map(function () { return false; }), note: '' }, 'pt-mini') : '') +
                    '</figure>';
        }
        return '';
    }

    /* ---------- build / teardown ---------- */
    function nativeWanted() {
        if (document.body.closest('[data-print="native"]') || q('[data-print="native"]')) return true;
        var np = q('.np:not([hidden])');   // Nikah preview dialog prints itself
        return !!np;
    }

    function build() {
        teardown();
        if (nativeWanted()) return false;
        var root = q('#main-content') || q('.content-wrapper');
        if (!root) return false;

        out = []; sawTitle = false; pageTitle = '';
        walk(root);

        // collapse repeated/empty headings and drop headings that lead nothing
        var blocks = out.filter(function (b, i) {
            if (b.type !== 'h') return true;
            var nx = out[i + 1];
            return nx && nx.type !== 'h' || (nx && nx.type === 'h' && nx.level > b.level);
        });
        var real = blocks.filter(function (b) { return /table|tiles|chart|kv|grid|list/.test(b.type); }).length;
        if (!real) return false;   // forms, empty pages: keep the browser's own print

        var title = pageTitle || clean((document.title || '').replace(/\s*[-|].*$/, '')) || 'Report';
        if (/^(welcome|good\s+(morning|afternoon|evening)|hello|assalam)/i.test(title)) title = 'Dashboard overview';
        var forced = q('[data-print-title]'); if (forced) title = forced.getAttribute('data-print-title');
        var el = document.createElement('div');
        el.id = SHEET; el.setAttribute('aria-hidden', 'true');
        el.innerHTML = render(blocks, title, context());
        document.body.appendChild(el);

        var wide = blocks.some(function (b) { return b.type === 'table' && b.rows[0] && b.rows[0].length >= 8; });
        var st = document.createElement('style'); st.id = PAGE_STYLE;
        st.textContent = '@page { size: A4 ' + (wide ? 'landscape' : 'portrait') + '; margin: 14mm 12mm 16mm; @bottom-left { content: "Directorate of Sharia · Uganda Muslim Supreme Council. Confidential: authorised officers only."; font: 7pt Arial, sans-serif; color: #66756c; } }';
        document.head.appendChild(st);
        document.body.classList.add('umsc-printing');
        return true;
    }
    function teardown() {
        document.body.classList.remove('umsc-printing');
        var a = document.getElementById(SHEET); if (a) a.remove();
        var b = document.getElementById(PAGE_STYLE); if (b) b.remove();
    }

    function safeBuild() { try { build(); } catch (e) { teardown(); if (window.console) console.warn('UMSC print: using the standard print layout', e); } }

    window.addEventListener('beforeprint', safeBuild);
    window.addEventListener('afterprint', teardown);
    // Safari / older engines only fire the media query
    if (window.matchMedia) {
        var mq = window.matchMedia('print');
        var h = function (e) { if (e.matches) { if (!document.getElementById(SHEET)) safeBuild(); } else teardown(); };
        if (mq.addEventListener) mq.addEventListener('change', h); else if (mq.addListener) mq.addListener(h);
    }
    window.UMSCPrint = { build: build, teardown: teardown, print: function () { window.print(); } };
})();
