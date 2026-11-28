/* UMSC global loader.
   API   UMSCLoader.show(message, sub, {delay})  -> token      UMSCLoader.hide(token)   UMSCLoader.hideAll()
         UMSCLoader.wrap(promise, message)       -> promise   (shows while the promise is pending)
   Auto  - page navigation (internal links)        - native form submits (+ double-submit guard)
         - jQuery $.ajax / fetch that write data (POST, PUT, PATCH, DELETE)
   Opt out  data-no-loader on a link/form, `loader: false` in $.ajax / fetch options, or header X-No-Loader. */
(function () {
    'use strict';
    if (window.UMSCLoader) return;

    var MAX_MS = 120000;            // failsafe: never trap the user behind the overlay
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
            show('Loading...', '', { delay: 1500 });        // overlay only when the page is really slow
        }, 0);
    }, false);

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
        var nativeFetch = window.fetch.bind(window);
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

    window.UMSCLoader = { show: show, hide: hide, hideAll: hideAll, wrap: wrap };

    function ready() { build(); hookjQuery(); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready); else ready();
    hookjQuery();
})();
