window.UMSC_T = window.UMSC_T || function (s) { return s; };
/* ==========================================================================
   UMSC Directorate of Sharia: registry dashboards (Nikah, Divorce, Inheritance).
   Shared by layouts/views/registry-dashboard.blade.php. Draws every chart from the JSON built by
   App\Services\ModuleDashboardData, with the same panel-header Export menu (SVG / PNG / CSV) as the
   main dashboard. The module's accent colour and export file prefix come from data-accent,
   data-accent2 and data-prefix on #md.
   Same ApexCharts plumbing as public/js/umsc-dashboard.js: waits for the theme's bundled
   ApexCharts, falls back to the pinned local build, and shows the reason inside the panel if a
   chart cannot be drawn.
   ========================================================================== */
(function () {
    'use strict';

    var root = document.getElementById('md');
    var dataEl = document.getElementById('md-data');
    if (!root || !dataEl) { return; }

    var DATA;
    try { DATA = JSON.parse(dataEl.textContent); } catch (e) { return; }
    var CH = DATA.charts || {};

    var ACC = root.getAttribute('data-accent') || '#136a3b', ACC2 = root.getAttribute('data-accent2') || '#c9a227';
    var PREFIX = root.getAttribute('data-prefix') || 'registry';
    var C = { green: ACC, gold: ACC2, amber: '#E0A526', red: '#D64545', slate: '#94A3B8', axis: '#66756c', grid: '#eef2ee', ink: '#10231a' };
    var PAL = [ACC, '#c9a227', '#0e7c86', '#8a5a9e', '#d9722b', '#5d6b62', '#bd3560', '#2f7fa3'];
    /* One chart height everywhere, so cards in the same grid row line up exactly. */
    var H = 300;
    var TONE = { green: '#136a3b', amber: '#a97500', teal: '#0e7c86', indigo: '#4650c4', gold: '#8f7000', slate: '#55657a', rose: '#bd3560', purple: '#6c4bb0', red: '#b93030', blue: '#2a5fa8' };
    var REDUCED = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var RTL = (document.documentElement.getAttribute('dir') || '').toLowerCase() === 'rtl';
    var APEX_FALLBACK = root.getAttribute('data-apex') || '';
    var charts = {};

    function $(sel, scope) { return (scope || root).querySelector(sel); }
    function $$(sel, scope) { return Array.prototype.slice.call((scope || root).querySelectorAll(sel)); }
    function esc(v) { return String(v === null || v === undefined ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); }
    function num(n, d) { if (n === null || n === undefined || isNaN(n)) { return '—'; } return Number(n).toLocaleString('en-US', { minimumFractionDigits: d || 0, maximumFractionDigits: d || 0 }); }
    function sum(a) { return (a || []).reduce(function (x, y) { return x + (Number(y) || 0); }, 0); }
    function money(v) {
        v = Number(v) || 0;
        if (v >= 1e9) { return 'UGX ' + (v / 1e9).toFixed(2).replace(/\.?0+$/, '') + 'B'; }
        if (v >= 1e6) { return 'UGX ' + (v / 1e6).toFixed(1).replace(/\.0$/, '') + 'M'; }
        return 'UGX ' + num(v);
    }
    function mixHex(h1, h2, f) {
        function p(h) { return [1, 3, 5].map(function (i) { return parseInt(h.slice(i, i + 2), 16); }); }
        var a = p(h1), b = p(h2);
        return '#' + a.map(function (v, i) { return Math.round(v + (b[i] - v) * f).toString(16).padStart(2, '0'); }).join('');
    }
    function ramp(n) {
        var stops = ['#136a3b', '#6DB36B', '#E0C247', '#EE9A3A', '#D64545'];
        if (n <= 1) { return [stops[0]]; }
        var out = [];
        for (var i = 0; i < n; i++) { var f = (i / (n - 1)) * (stops.length - 1), a = Math.floor(f), b = Math.min(stops.length - 1, a + 1); out.push(mixHex(stops[a], stops[b], f - a)); }
        return out;
    }

    /* ------------------------------------------------------------------
       ApexCharts plumbing (same approach as the main dashboard)
       ------------------------------------------------------------------ */
    var bundledWait = null, fallbackState = 'idle', fallbackWaiters = [];
    function whenApex(cb) {
        if (window.ApexCharts) { return cb(null); }
        if (!bundledWait) {
            bundledWait = new Promise(function (resolve) {
                var tries = 0, iv = setInterval(function () {
                    if (window.ApexCharts) { clearInterval(iv); return resolve(true); }
                    if (++tries >= 30) { clearInterval(iv); resolve(false); }
                }, 100);
            });
        }
        bundledWait.then(function (ok) {
            if (ok) { return cb(null); }
            loadFallback(function (ok2) { cb(ok2 ? null : new Error('ApexCharts did not load')); });
        });
    }
    function loadFallback(cb) {
        if (fallbackState === 'ready') { return cb(true); }
        if (fallbackState === 'failed' || !APEX_FALLBACK) { return cb(false); }
        fallbackWaiters.push(cb);
        if (fallbackState === 'loading') { return; }
        fallbackState = 'loading';
        var done = function (ok) { fallbackState = ok ? 'ready' : 'failed'; fallbackWaiters.splice(0).forEach(function (f) { f(ok); }); };
        var sc = document.createElement('script');
        sc.src = APEX_FALLBACK; sc.async = true;
        sc.onload = function () { done(!!window.ApexCharts); };
        sc.onerror = function () { done(false); };
        document.head.appendChild(sc);
    }
    function destroy(k) { var c = charts[k]; if (c) { try { c.destroy(); } catch (e) { } delete charts[k]; } }
    function empty(key, el, icon, msg, detail) {
        destroy(key);
        if (el) { el.innerHTML = '<div class="ud-empty"><i class="bx ' + icon + '"></i><div>' + esc(msg) + '</div>' + (detail ? '<code>' + esc(detail) + '</code>' : '') + '</div>'; el.removeAttribute('role'); }
    }
    function mount(key, el, options, label) {
        if (!el) { return; }
        destroy(key); el.innerHTML = '';
        var token = (el.__tok = (el.__tok || 0) + 1);
        function attempt(retried) {
            if (token !== el.__tok || !document.body.contains(el)) { return; }
            function fail(e) {
                if (token !== el.__tok) { return; }
                if (!retried && fallbackState !== 'ready') {
                    return loadFallback(function (ok) { if (ok) { destroy(key); el.innerHTML = ''; attempt(true); } else { empty(key, el, 'bx-error-circle', 'This chart could not be drawn.', e && e.message); } });
                }
                if (window.console) { console.error('[module dashboard] chart "' + key + '" failed:', e); }
                empty(key, el, 'bx-error-circle', 'This chart could not be drawn.', e && e.message ? e.message : String(e));
            }
            try {
                if (label) { el.setAttribute('role', 'img'); el.setAttribute('aria-label', label); }
                if (key === 'trend') {
                    var nm = exportName(key);
                    options.chart = options.chart || {};
                    options.chart.toolbar = { show: false, export: { csv: { filename: nm }, svg: { filename: nm }, png: { filename: nm } } };
                }
                var ch = new window.ApexCharts(el, options);
                charts[key] = ch;
                var p = ch.render();
                if (p && typeof p.catch === 'function') { p.catch(fail); }
            } catch (e) { fail(e); }
        }
        whenApex(function (err) { if (err) { return empty(key, el, 'bx-error-circle', 'This chart could not be drawn.', err.message); } attempt(false); });
    }
    function base(type, height, extra) {
        var c = { type: type, height: height, fontFamily: 'inherit', foreColor: C.axis, toolbar: { show: false }, animations: { enabled: !REDUCED, speed: 600 } };
        Object.keys(extra || {}).forEach(function (k) { c[k] = extra[k]; });
        return c;
    }
    // The built-in chart menu (three lines inside the chart) is off: exports live in the panel header (data-export), like /users/dashboard.
    var DL = { show: false };
    function exportName(key) { return 'umsc-' + PREFIX + '-' + (key === 'trend' ? 'activity' : key) + '-' + new Date().toISOString().slice(0, 10); }
    var GRID = { borderColor: C.grid, strokeDashArray: 4, padding: { left: 6, right: 6 } };
    function axisY(extra) {
        return Object.assign({ min: 0, forceNiceScale: true, opposite: RTL, labels: { formatter: function (v) { return num(Math.round(v)); }, style: { colors: C.axis } } }, extra || {});
    }
    var X_CLEAN = { axisBorder: { show: false }, axisTicks: { show: false } };

    /* ------------------------------------------------------------------
       Chart builders: spec -> ApexCharts options
       ------------------------------------------------------------------ */
    var trendMode = 'monthly';
    function trendOptions(spec) {
        var daily = trendMode === 'daily', src = daily ? spec.daily : spec.monthly, labels = src.labels;
        var series = [{ name: 'Registered', data: src.registered }, { name: 'Completed', data: src.completed }];
        var common = {
            series: series, colors: [C.green, C.gold], dataLabels: { enabled: false },
            xaxis: Object.assign({ categories: labels, labels: { rotate: 0, style: { colors: C.axis, fontSize: '11px' }, formatter: function (v) { return daily ? (labels.indexOf(v) % 4 === 0 ? v : '') : v; } } }, X_CLEAN),
            yaxis: axisY(), grid: GRID, legend: { position: 'top', horizontalAlign: RTL ? 'left' : 'right' }, tooltip: { shared: true, intersect: false }
        };
        if (daily) {
            return Object.assign({ chart: base('bar', 340, { toolbar: DL }), plotOptions: { bar: { columnWidth: '72%', borderRadius: 3 } } }, common);
        }
        return Object.assign({ chart: base('area', 340, { toolbar: DL }), stroke: { curve: 'smooth', width: 3 }, markers: { size: 0, hover: { size: 5 } },
            fill: { type: 'gradient', gradient: { shadeIntensity: 1, opacityFrom: .32, opacityTo: .02, stops: [0, 95, 100] } } }, common);
    }

    function donutOptions(spec) {
        var vals = spec.values || [], tot = spec.total !== undefined ? spec.total : sum(vals), fmt = spec.money ? money : num;
        var pal = spec.colors || PAL.slice(0, Math.max(vals.length, 1));
        return {
            chart: base('donut', H), series: vals, labels: spec.labels, colors: pal,
            stroke: { width: 3, colors: ['#fff'] }, dataLabels: { enabled: false }, legend: { position: 'bottom', fontSize: '12.5px' },
            plotOptions: { pie: { expandOnClick: false, donut: { size: '70%', labels: { show: true,
                value: { show: true, fontSize: spec.money ? '18px' : '26px', fontWeight: 800, color: C.ink, formatter: function (v) { return fmt(v); } },
                total: { show: true, showAlways: true, label: spec.totalLabel || 'Total', fontSize: '12px', color: C.axis, formatter: function () { return fmt(sum(vals) || tot); } } } } } },
            tooltip: { y: { formatter: function (v) { return fmt(v); } } }
        };
    }

    function hbarOptions(spec) {
        var n = (spec.labels || []).length;
        return {
            chart: base('bar', Math.max(H, n * 40 + 60)), series: [{ name: spec.name || 'Records', data: spec.values }], colors: [C.green],
            plotOptions: { bar: { horizontal: true, barHeight: '58%', borderRadius: 4 } }, dataLabels: { enabled: true, style: { fontSize: '11px' }, formatter: function (v) { return num(v); } },
            xaxis: Object.assign({ categories: spec.labels, labels: { formatter: function (v) { return num(Math.round(v)); }, style: { colors: C.axis } } }, X_CLEAN),
            yaxis: { opposite: RTL, labels: { maxWidth: 150, style: { colors: C.axis, fontSize: '12px' } } }, grid: GRID, legend: { show: false },
            tooltip: { y: { formatter: function (v) { return num(v); } } }
        };
    }

    function columnOptions(spec) {
        return {
            chart: base('bar', H), series: [{ name: spec.name || 'Records', data: spec.values }], colors: [C.green],
            plotOptions: { bar: { columnWidth: '52%', borderRadius: 6 } }, dataLabels: { enabled: true, offsetY: -18, style: { fontSize: '11.5px', colors: [C.ink] }, formatter: function (v) { return v ? num(v) : ''; } },
            xaxis: Object.assign({ categories: spec.labels, labels: { style: { colors: C.axis, fontSize: '11.5px' } } }, X_CLEAN),
            yaxis: axisY(), grid: GRID, legend: { show: false }, tooltip: { y: { formatter: function (v) { return num(v); } } }
        };
    }

    function groupcolOptions(spec) {
        return {
            chart: base('bar', H), series: spec.series, colors: spec.colors || [C.green, C.gold],
            plotOptions: { bar: { columnWidth: '62%', borderRadius: 4 } }, dataLabels: { enabled: false },
            xaxis: Object.assign({ categories: spec.labels, labels: { style: { colors: C.axis, fontSize: '11.5px' } } }, X_CLEAN),
            yaxis: axisY(), grid: GRID, legend: { position: 'top', horizontalAlign: RTL ? 'left' : 'right' }, tooltip: { shared: true, intersect: false }
        };
    }

    function radarOptions(spec) {
        var names = [];
        for (var i = 0; i < 7; i++) { names.push(new Date(2024, 0, 1 + i).toLocaleDateString('en', { weekday: 'short' })); }   // 1 Jan 2024 was a Monday
        return {
            chart: base('radar', H), series: [{ name: spec.name || 'Records', data: spec.values }], labels: names, colors: [C.green],
            stroke: { width: 2.5 }, fill: { opacity: .22 }, markers: { size: 4, strokeWidth: 0 }, dataLabels: { enabled: false },
            xaxis: { categories: names, labels: { style: { colors: names.map(function () { return C.axis; }), fontSize: '12px', fontWeight: 600 } } },
            yaxis: { show: false }, legend: { show: false }, tooltip: { y: { formatter: function (v) { return num(v); } } },
            plotOptions: { radar: { size: 105, polygons: { strokeColors: '#e6ece7', connectorColors: '#e6ece7', fill: { colors: ['#ffffff', '#f6f9f6'] } } } }
        };
    }

    function agingOptions(spec) {
        var od = spec.overdueDays || 14;
        return {
            chart: base('bar', H), series: [{ name: 'Records', data: spec.values }], colors: ramp(4),
            plotOptions: { bar: { columnWidth: '55%', distributed: true, borderRadius: 6 } }, dataLabels: { enabled: true, style: { fontSize: '12px' } },
            xaxis: Object.assign({ categories: ['0–3', '4–7', '8–' + (od - 1), od + '+'], title: { text: 'days waiting', style: { color: C.axis, fontWeight: 600 } } }, X_CLEAN),
            yaxis: axisY(), grid: GRID, legend: { show: false }
        };
    }

    var BUILD = { donut: donutOptions, hbar: hbarOptions, column: columnOptions, groupcol: groupcolOptions, radar: radarOptions, aging: agingOptions, trend: trendOptions };
    var EMPTY_ICON = { donut: 'bx-pie-chart-alt', hbar: 'bx-bar-chart-alt-2', column: 'bx-bar-chart-alt-2', groupcol: 'bx-bar-chart-alt-2', radar: 'bx-calendar', aging: 'bx-check-circle', trend: 'bx-line-chart' };

    function hasData(spec) {
        switch (spec.kind) {
            case 'trend': return sum(spec.monthly.registered) + sum(spec.monthly.completed) + sum(spec.daily.registered) > 0;
            case 'groupcol': return (spec.series || []).some(function (s) { return sum(s.data) > 0; });
            case 'aging': return sum(spec.values) > 0;
            default: return sum(spec.values) > 0;
        }
    }

    function draw(id) {
        var spec = CH[id], el = $('[data-chart="' + id + '"]');
        if (!spec || !el) { return; }
        if (!hasData(spec)) {
            return empty(id, el, EMPTY_ICON[spec.kind] || 'bx-bar-chart-alt-2', spec.kind === 'aging' ? UMSC_T('The queue is empty.') : UMSC_T('No data for this selection.'));
        }
        var build = BUILD[spec.kind];
        if (!build) { return; }
        mount(id, el, build(spec), el.getAttribute('data-label') || id);
    }

    /* ------------------------------------------------------------------
       KPI cards: count-up, meters, sparklines
       ------------------------------------------------------------------ */
    function animateCounts() {
        $$('.count').forEach(function (el) {
            var raw = el.getAttribute('data-to'); if (raw === '' || raw === null) { return; }
            var to = parseFloat(raw), dec = parseInt(el.getAttribute('data-decimals'), 10) || 0;
            if (isNaN(to) || REDUCED) { return; }
            var t0 = performance.now(), dur = 800;
            (function step(now) { var f = Math.min(1, (now - t0) / dur), e = 1 - Math.pow(1 - f, 3); el.textContent = num(to * e, dec); if (f < 1) { requestAnimationFrame(step); } else { el.textContent = num(to, dec); } })(t0);
        });
        $$('.meter i').forEach(function (b) { setTimeout(function () { b.style.width = b.getAttribute('data-w') + '%'; }, 80); });
    }
    function sparklines() {
        $$('.spark[data-spark]').forEach(function (el) {
            var data; try { data = JSON.parse(el.getAttribute('data-spark')); } catch (e) { return; }
            if (!data || data.length < 2 || sum(data) === 0) { return; }
            var tone = el.getAttribute('data-tone') || 'green';
            mount('spark-' + el.id, el, {
                chart: base('area', 38, { sparkline: { enabled: true } }), series: [{ name: 'Records', data: data }], colors: [TONE[tone] || C.green],
                stroke: { curve: 'smooth', width: 2 }, fill: { type: 'gradient', gradient: { opacityFrom: .3, opacityTo: .02 } },
                tooltip: { fixed: { enabled: false }, x: { show: false }, y: { title: { formatter: function () { return ''; } } }, marker: { show: false } }
            });
        });
    }

    /* ------------------------------------------------------------------
       Hero date line (Gregorian + Hijri), trend range toggle, print
       ------------------------------------------------------------------ */
    function dateLine() {
        var el = $('#md-date'); if (!el) { return; }
        var now = new Date(), greg = now.toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }), hj = '';
        try { hj = new Intl.DateTimeFormat('en-u-ca-islamic-umalqura', { day: 'numeric', month: 'long', year: 'numeric' }).format(now); } catch (e) { }
        el.innerHTML = '<b>' + esc(greg) + '</b>' + (hj ? '<span class="sep"></span><span>' + esc(hj) + '</span>' : '');
    }
    $$('#md-trange button').forEach(function (b) {
        b.addEventListener('click', function () {
            trendMode = b.getAttribute('data-value');
            $$('#md-trange button').forEach(function (x) { x.classList.toggle('is-on', x === b); });
            draw('trend');
        });
    });
    /* chart export menus in the panel headers (same behaviour as the main dashboard) */
    function closeExports(except) { $$('.ud-export__menu').forEach(function (m) { if (m.parentNode !== except) { m.hidden = true; var b = m.parentNode.querySelector('[data-export-toggle]'); if (b) { b.setAttribute('aria-expanded', 'false'); } } }); }
    document.addEventListener('click', function (e) {
        var wrap = e.target.closest ? e.target.closest('.ud-export') : null;
        if (!wrap || !root.contains(wrap)) { return closeExports(null); }
        var tg = e.target.closest('[data-export-toggle]'), item = e.target.closest('[data-export-as]');
        if (tg) {
            var menu = wrap.querySelector('.ud-export__menu'), open = menu.hidden;
            closeExports(wrap); menu.hidden = !open; tg.setAttribute('aria-expanded', open ? 'true' : 'false');
        } else if (item) {
            var key = wrap.getAttribute('data-export'), ch = charts[key], how = item.getAttribute('data-export-as');
            closeExports(null);
            if (!ch || !ch.exports) { return; }
            try {
                if (how === 'svg') { ch.exports.exportToSVG(); }
                else if (how === 'png') { ch.exports.exportToPng(); }
                else { ch.exports.exportToCSV({ series: ch.w.config.series, fileName: exportName(key), columnDelimiter: ',' }); }
            } catch (err) { if (window.console) { console.error(err); } }
        }
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { closeExports(null); } });

    var printBtn = $('#md-print');
    if (printBtn) { printBtn.addEventListener('click', function () { window.print(); }); }

    dateLine();
    animateCounts();
    sparklines();
    Object.keys(CH).forEach(draw);
})();
