window.UMSC_T = window.UMSC_T || function (s) { return s; };
/* UMSC global loader.
   API   UMSCLoader.show(message, sub, {delay})  -> token      UMSCLoader.hide(token)   UMSCLoader.hideAll()
         UMSCLoader.wrap(promise, message)       -> promise   (shows while the promise is pending)
   Auto  - page navigation (internal links)        - native form submits (+ double-submit guard)
         - jQuery $.ajax / fetch that write data (POST, PUT, PATCH, DELETE)
         - file downloads (exports, PDFs): links with data-download, data-dash-export or an /export/ URL are fetched
           in the background, saved as a file, and the overlay is removed the moment the file arrives (or fails).
           A browser cannot tell the page that a download finished, so these must never be treated as page changes.
   Opt out  data-no-loader on a link/form, `loader: false` in $.ajax / fetch options, or header X-No-Loader. */
(function () {
    'use strict';
    if (window.UMSCLoader) return;

    var MAX_MS = 120000;            // failsafe: never trap the user behind the overlay
    var NAV_MAX_MS = 15000;         // failsafe for link clicks: a real page change replaces the page long before this
    var DL_MAX_MS = 90000;          // longest we wait for a generated file before giving up
    var nativeFetch = window.fetch ? window.fetch.bind(window) : null;
    var active = {}, seq = 0, el, msgEl, subEl, bar, timers = {}, barTimer, barW = 0;

    function build() {
        if (el) return;
        el = document.createElement('div');
        el.className = 'umsc-loader';
        el.setAttribute('role', 'alertdialog'); el.setAttribute('aria-modal', 'true');
        el.setAttribute('aria-live', 'assertive'); el.setAttribute('aria-label', 'Please wait');
        el.innerHTML =
            '<div class="umsc-loader__card">' +
            '<div class="umsc-loader__ring" aria-hidden="true"><span class="umsc-loader__dot"></span></div>' +
            '<p class="umsc-loader__msg"></p><p class="umsc-loader__sub"></p>' +
            '<div class="umsc-loader__bar" aria-hidden="true"></div></div>';
        msgEl = el.querySelector('.umsc-loader__msg'); subEl = el.querySelector('.umsc-loader__sub');
        document.body.appendChild(el);
        bar = document.createElement('div'); bar.className = 'umsc-topbar'; document.body.appendChild(bar);
        // swallow clicks and keys while the overlay is up
        el.addEventListener('keydown', function (e) { e.preventDefault(); });
    }

    function ids() { return Object.keys(active); }

    function render() {
        build();
        var list = ids();
        if (!list.length) {
            el.classList.remove('is-on'); document.body.classList.remove('umsc-loading');
            document.body.removeAttribute('aria-busy');
            return;
        }
        var top = active[list[list.length - 1]];
        msgEl.textContent = top.msg; subEl.textContent = top.sub || '';
        if (!el.classList.contains('is-on')) {
            el.classList.add('is-on'); document.body.classList.add('umsc-loading');
            document.body.setAttribute('aria-busy', 'true');
            try { if (document.activeElement && document.activeElement !== document.body) document.activeElement.blur(); } catch (e) {}
        }
    }

    function show(msg, sub, opts) {
        var id = 'l' + (++seq), delay = (opts && opts.delay) || 0;
        active[id] = { msg: msg || 'Please wait...', sub: sub || '' };
        var arm = function () { render(); };
        if (delay) {                                    // fast actions never flash the overlay
            var held = active[id]; delete active[id];
            timers[id] = setTimeout(function () { active[id] = held; delete timers[id]; arm(); }, delay);
        } else arm();
        setTimeout(function () { hide(id); }, MAX_MS);
        return id;
    }

    function hide(id) {
        if (id == null) return;
        if (timers[id]) { clearTimeout(timers[id]); delete timers[id]; }
        if (active[id]) { delete active[id]; render(); }
    }

    function hideAll() {
        Object.keys(timers).forEach(function (k) { clearTimeout(timers[k]); });
        timers = {}; active = {}; if (el) render(); topbar(false, true);
    }

    function wrap(p, msg, sub) {
        var t = show(msg, sub);
        var end = function () { hide(t); };
        return Promise.resolve(p).then(function (v) { end(); return v; }, function (e) { end(); throw e; });
    }

    /* ---------- top progress bar ---------- */
    function topbar(on, reset) {
        build(); clearInterval(barTimer);
        if (!on) { bar.style.width = reset ? '0' : '100%'; bar.classList.remove('is-on'); barW = 0; return; }
        barW = 8; bar.style.width = barW + '%'; bar.classList.add('is-on');
        barTimer = setInterval(function () { barW += (92 - barW) * 0.12; bar.style.width = barW + '%'; }, 120);
    }

    /* ---------- page navigation ---------- */
    function isInternalNav(a, e) {
        if (!a || a.hasAttribute('data-no-loader') || a.hasAttribute('download')) return false;
        var href = a.getAttribute('href');
        if (!href || href.charAt(0) === '#' || /^(javascript|mailto|tel|blob|data):/i.test(href)) return false;
        if (a.target && a.target !== '_self') return false;
        if (a.hasAttribute('data-bs-toggle') || a.hasAttribute('data-toggle') || a.getAttribute('role') === 'button') return false;
        if (e.defaultPrevented || e.button > 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return false;
        var u; try { u = new URL(a.href, location.href); } catch (x) { return false; }
        if (u.origin !== location.origin) return false;
        if (u.pathname === location.pathname && u.search === location.search && u.hash) return false;
        return true;
    }

    document.addEventListener('click', function (e) {
        var a = e.target.closest && e.target.closest('a[href]');
        if (!a) return;
        // let any handler that cancels the click (confirm dialogs) win before we show anything
        setTimeout(function () {
            if (!isInternalNav(a, e)) return;
            topbar(true);                                   // instant feedback, no blocking overlay
            var tok = show('Loading...', '', { delay: 1500 });   // overlay only when the page is really slow
            // If the click turned out to be a file download the page never unloads, so nothing else would clear this.
            setTimeout(function () { hide(tok); topbar(false, true); }, NAV_MAX_MS);
        }, 0);
    }, false);

    /* ---------- file downloads ---------- */
    function isDownloadLink(a) {
        if (!a || a.hasAttribute('data-no-loader')) return false;
        if (a.hasAttribute('data-download') || a.hasAttribute('data-dash-export')) return true;
        var href = a.getAttribute('href') || '';
        return /\/export(\/|$|\?)/i.test(href.split('#')[0]);
    }

    function fileNameFrom(cd, url) {
        var m = /filename\*\s*=\s*UTF-8''([^;]+)/i.exec(cd || '');
        if (m) { try { return decodeURIComponent(m[1].replace(/["']/g, '')); } catch (e) { /* fall through */ } }
        m = /filename\s*=\s*"?([^";]+)"?/i.exec(cd || '');
        if (m) return m[1].trim();
        try { var last = new URL(url, location.href).pathname.split('/').pop(); return last || 'download'; } catch (e) { return 'download'; }
    }

    function saveBlob(blob, name) {
        var href = URL.createObjectURL(blob), a = document.createElement('a');
        a.href = href; a.download = name; a.style.display = 'none';
        document.body.appendChild(a); a.click();
        setTimeout(function () { URL.revokeObjectURL(href); if (a.parentNode) a.parentNode.removeChild(a); }, 4000);
    }

    function downloadFailed(reason) {
        var text = reason === 'session'
            ? UMSC_T('Your session may have expired. Please refresh the page, sign in again and retry.')
            : UMSC_T('The file could not be created. Please try again in a moment.');
        if (window.Swal && typeof window.Swal.fire === 'function') window.Swal.fire({ icon: 'error', title: UMSC_T('Export failed'), text: text });
        else window.alert(text);
    }

    function download(url, msg) {
        var token = show(msg || 'Preparing your file...', 'Your download starts automatically.');
        var ctrl = window.AbortController ? new AbortController() : null;
        var timer = setTimeout(function () { if (ctrl) ctrl.abort(); }, DL_MAX_MS);
        return nativeFetch(url, { credentials: 'same-origin', signal: ctrl ? ctrl.signal : undefined,
                headers: { 'X-No-Loader': '1', 'X-Requested-With': 'XMLHttpRequest', 'Accept': '*/*' } })
            .then(function (r) {
                if (!r.ok) { var e = new Error('HTTP ' + r.status); e.reason = (r.status === 401 || r.status === 419) ? 'session' : 'server'; throw e; }
                var cd = r.headers.get('Content-Disposition') || '', ct = r.headers.get('Content-Type') || '';
                // an expired session redirects to the login page, which arrives as HTML rather than a file
                if (/text\/html/i.test(ct) && !/attachment/i.test(cd)) { var h = new Error('Not a file'); h.reason = 'session'; throw h; }
                return r.blob().then(function (b) { return { blob: b, name: fileNameFrom(cd, url) }; });
            })
            .then(function (f) { saveBlob(f.blob, f.name); })
            .catch(function (err) { if (window.console) console.error(err); downloadFailed(err && err.reason); })
            .then(function () { clearTimeout(timer); hide(token); });
    }

    // Capture phase + preventDefault: the page-change handler above then ignores the click (defaultPrevented).
    // No stopPropagation, so menus and other handlers still see the click and close themselves.
    document.addEventListener('click', function (e) {
        var a = e.target.closest && e.target.closest('a[href]');
        if (!a || !isDownloadLink(a)) return;
        if (e.defaultPrevented || e.button > 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        var u; try { u = new URL(a.href, location.href); } catch (x) { return; }
        if (u.origin !== location.origin || !nativeFetch || !window.Blob || !window.URL || !URL.createObjectURL) return;   // old browser: normal link
        e.preventDefault();
        download(a.href, a.getAttribute('data-loader'));
    }, true);

    /* ---------- native form submit + double-submit guard ---------- */
    document.addEventListener('submit', function (e) {
        var f = e.target;
        if (!f || f.tagName !== 'FORM' || f.hasAttribute('data-no-loader')) return;
        if (f.dataset.umscSubmitting === '1') { e.preventDefault(); e.stopImmediatePropagation(); return; }   // second click
        setTimeout(function () {
            if (e.defaultPrevented) return;                          // validation/AJAX handlers took over
            if ((f.method || 'get').toLowerCase() === 'get' && !f.hasAttribute('data-loader')) { topbar(true); show('Loading...', '', { delay: 1500 }); return; }
            f.dataset.umscSubmitting = '1';
            Array.prototype.forEach.call(f.querySelectorAll('button[type=submit], input[type=submit], button:not([type])'), function (b) {
                b.classList.add('umsc-is-busy');
            });
            show(f.getAttribute('data-loader') || 'Saving, please wait...', 'Do not close or refresh this page.');
        }, 0);
    }, false);

    /* ---------- AJAX: jQuery + fetch (writes only) ---------- */
    function isWrite(m) { return /^(POST|PUT|PATCH|DELETE)$/i.test(m || 'GET'); }

    function hookjQuery() {
        var $ = window.jQuery;
        if (!$ || $._umscLoader) return;
        $._umscLoader = true;
        $(document).ajaxSend(function (ev, xhr, s) {
            if (s.loader === false || s.global === false || !isWrite(s.type || s.method)) return;
            xhr._umscToken = show(s.loaderMessage || 'Working, please wait...', '', { delay: 200 });
        });
        $(document).ajaxComplete(function (ev, xhr) { if (xhr && xhr._umscToken) { hide(xhr._umscToken); xhr._umscToken = null; } });
    }

    if (window.fetch) {
        window.fetch = function (input, init) {
            init = init || {};
            var method = init.method || (input && input.method) || 'GET';
            var headers = init.headers || {};
            var skip = init.loader === false || (headers['X-No-Loader'] != null) ||
                (typeof Headers !== 'undefined' && headers instanceof Headers && headers.has('X-No-Loader'));
            var url = typeof input === 'string' ? input : (input && input.url) || '';
            var same = !/^https?:\/\//i.test(url) || url.indexOf(location.origin) === 0;
            if (skip || !same || !isWrite(method)) return nativeFetch(input, init);
            var t = show('Working, please wait...', '', { delay: 200 });
            return nativeFetch(input, init).then(function (r) { hide(t); return r; }, function (err) { hide(t); throw err; });
        };
    }

    // back/forward cache and tab restore must never resurrect a stuck overlay
    window.addEventListener('pageshow', function (e) {
        if (e.persisted) { hideAll(); Array.prototype.forEach.call(document.querySelectorAll('form'), function (f) { delete f.dataset.umscSubmitting; }); Array.prototype.forEach.call(document.querySelectorAll('.umsc-is-busy'), function (b) { b.classList.remove('umsc-is-busy'); }); }
    });
    window.addEventListener('pagehide', function () { topbar(false, true); });

    window.UMSCLoader = { show: show, hide: hide, hideAll: hideAll, wrap: wrap, download: download };

    function ready() { build(); hookjQuery(); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready); else ready();
    hookjQuery();
})();
