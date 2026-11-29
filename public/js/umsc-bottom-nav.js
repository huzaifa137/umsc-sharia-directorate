/* UMSC bottom navigation: sheets, mirrored badges, keyboard handling.
   Markup lives in resources/views/layouts/bottom-nav.blade.php. No dependencies. */
(function () {
    'use strict';

    var nav = document.getElementById('umsc-bottom-nav');
    if (!nav) return;

    var root = document.documentElement;
    var backdrop = document.querySelector('.bn-backdrop');
    var openSheet = null, openTrigger = null, lastFocus = null;
    var mq = window.matchMedia('(max-width: 1199.98px)');

    function sheetFor(name) { return document.getElementById('bn-sheet-' + name); }
    function triggers() { return nav.querySelectorAll('[data-bn-open]'); }

    function close(returnFocus) {
        if (!openSheet) return;
        var sheet = openSheet, trig = openTrigger;
        openSheet = openTrigger = null;
        sheet.classList.remove('is-on');
        backdrop.classList.remove('is-on');
        if (trig) trig.setAttribute('aria-expanded', 'false');
        setTimeout(function () { if (!openSheet) { sheet.hidden = true; backdrop.hidden = true; } }, 220);
        if (returnFocus !== false && trig) trig.focus({ preventScroll: true });
    }

    function open(name, trig) {
        var sheet = sheetFor(name);
        if (!sheet) return;
        if (openSheet === sheet) { close(); return; }
        if (openSheet) { var prev = openSheet, pt = openTrigger; prev.classList.remove('is-on'); prev.hidden = true; if (pt) pt.setAttribute('aria-expanded', 'false'); }
        openSheet = sheet; openTrigger = trig; lastFocus = document.activeElement;
        sheet.hidden = false; backdrop.hidden = false;
        sheet.scrollTop = 0;
        // next frame so the transition runs
        requestAnimationFrame(function () { sheet.classList.add('is-on'); backdrop.classList.add('is-on'); });
        trig.setAttribute('aria-expanded', 'true');
        var first = sheet.querySelector('a, button:not(.bn-x)');
        if (first) first.focus({ preventScroll: true });
    }

    nav.addEventListener('click', function (e) {
        var t = e.target.closest('[data-bn-open]');
        if (t) { e.preventDefault(); open(t.getAttribute('data-bn-open'), t); }
    });

    document.addEventListener('click', function (e) {
        if (e.target.closest('[data-bn-close]')) {
            // a link/button inside the sheet that also closes it should not steal focus back
            close(!e.target.closest('.bn-sheet a, .bn-sheet .bn-row, .bn-sheet .bn-btn'));
            return;
        }
        var lo = e.target.closest('[data-bn-logout]');
        if (lo) {
            var real = document.getElementById('logout-btn');   // handled by umsc-app.js (confirmation + POST)
            close(false);
            if (real) real.click();
        }
    });

    document.addEventListener('keydown', function (e) {
        if (!openSheet) return;
        if (e.key === 'Escape') { close(); return; }
        if (e.key === 'Tab') {   // keep focus inside the open sheet and its trigger
            var f = openSheet.querySelectorAll('a[href], button:not([disabled])');
            if (!f.length) return;
            var a = f[0], z = f[f.length - 1];
            if (e.shiftKey && document.activeElement === a) { e.preventDefault(); z.focus(); }
            else if (!e.shiftKey && document.activeElement === z) { e.preventDefault(); a.focus(); }
        }
    });

    // Swipe the sheet down to dismiss
    var startY = null;
    document.addEventListener('touchstart', function (e) {
        var s = e.target.closest('.bn-sheet');
        startY = (s && s.scrollTop <= 0) ? e.touches[0].clientY : null;
    }, { passive: true });
    document.addEventListener('touchend', function (e) {
        if (startY === null || !openSheet) return;
        if (e.changedTouches[0].clientY - startY > 70) close();
        startY = null;
    }, { passive: true });

    // Leaving the small-screen layout (rotate / resize) closes any sheet
    function onBreakpoint() { if (!mq.matches) { close(false); root.classList.remove('bn-kbd'); } }
    if (mq.addEventListener) mq.addEventListener('change', onBreakpoint); else mq.addListener(onBreakpoint);

    // Opening the palette or the sidebar must not leave a sheet behind
    document.addEventListener('click', function (e) {
        if (openSheet && e.target.closest('[data-open-search], .layout-menu-toggle')) close(false);
    }, true);

    /* ---- soft keyboard: hide the bar while a text field is focused so it never floats over the keyboard ---- */
    var TEXTY = 'input:not([type=checkbox]):not([type=radio]):not([type=button]):not([type=submit]):not([type=file]):not([type=range]):not([type=color]), textarea, select, [contenteditable=""], [contenteditable="true"]';
    document.addEventListener('focusin', function (e) {
        if (mq.matches && e.target.matches && e.target.matches(TEXTY) && !e.target.closest('.bn')) root.classList.add('bn-kbd');
    });
    document.addEventListener('focusout', function () {
        setTimeout(function () {
            var a = document.activeElement;
            if (!(a && a.matches && a.matches(TEXTY))) root.classList.remove('bn-kbd');
        }, 60);
    });

    /* ---- mirror live counters the shell already maintains (drafts in localStorage, unread chat) ---- */
    function mirror(srcSel, key) {
        var src = document.querySelector(srcSel), out = document.querySelector('[data-bn-badge="' + key + '"]');
        if (!src || !out) return;
        function sync() {
            var hidden = src.hidden || src.classList.contains('d-none');
            var n = (src.textContent || '').trim();
            out.textContent = n; out.classList.toggle('d-none', hidden || !n);
            updateMore();
        }
        sync();
        new MutationObserver(sync).observe(src, { childList: true, characterData: true, subtree: true, attributes: true, attributeFilter: ['hidden', 'class'] });
    }
    // "More" shows a dot-count when something inside it needs attention (unread chat)
    function updateMore() {
        var b = nav.querySelector('[data-bn-more-badge]');
        if (!b) return;
        var chat = document.querySelector('[data-bn-badge="chat"]');
        var n = chat && !chat.classList.contains('d-none') ? chat.textContent.trim() : '';
        b.textContent = n; b.classList.toggle('d-none', !n);
    }
    mirror('[data-drafts-badge]', 'drafts');
    mirror('#sidebar-chat-badge', 'chat');
})();
