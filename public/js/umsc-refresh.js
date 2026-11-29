/* UMSC UI refresh: avatar colours by initial, back-to-top button.
   No dependencies. Loaded from layouts/footer.blade.php after umsc-ui.js. */
(function () {
    'use strict';

    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    /* ------------------------------------------------------------------
       1. Avatar colours. The same initial always gets the same colour, so
          "A" is green everywhere and "B" is blue everywhere.
       ------------------------------------------------------------------ */
    var PALETTE = [
        ['#dcfce7', '#166534'], ['#dbeafe', '#1d4ed8'], ['#fef3c7', '#92400e'], ['#fce7f3', '#9d174d'],
        ['#ede9fe', '#5b21b6'], ['#ccfbf1', '#0f766e'], ['#ffedd5', '#c2410c'], ['#e0e7ff', '#3730a3'],
        ['#fee2e2', '#b91c1c'], ['#cffafe', '#0e7490'], ['#ecfccb', '#4d7c0f'], ['#f3e8ff', '#7e22ce']
    ];
    var AVATARS = '.adm-avatar, .al-av:not(.is-system), .ap-avatar, [data-avatar]';

    function colourOf(text) {
        var ch = (text || '').trim().charAt(0).toUpperCase();
        if (!ch) return null;
        var code = ch.charCodeAt(0);
        var idx = (code >= 65 && code <= 90) ? (code - 65) : code;
        return PALETTE[idx % PALETTE.length];
    }

    function paint(el) {
        if (el.dataset.avPainted === '1' || el.querySelector('img')) { el.classList.add('has-photo'); return; }
        var c = colourOf(el.textContent);
        if (!c) return;
        el.style.setProperty('--av-bg', c[0]);
        el.style.setProperty('--av-fg', c[1]);
        el.dataset.avPainted = '1';
    }

    function paintAll(root) {
        (root || document).querySelectorAll(AVATARS).forEach(paint);
    }

    /* ------------------------------------------------------------------
       2. Back to top
       ------------------------------------------------------------------ */
    function initBackToTop() {
        if (/[?&]embed=1/.test(location.search) || document.querySelector('.umsc-btt')) return;

        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'umsc-btt';
        b.setAttribute('aria-label', 'Back to top');
        b.title = 'Back to top';
        b.innerHTML = '<i class="bx bx-chevron-up" aria-hidden="true"></i>';
        document.body.appendChild(b);

        var ticking = false, shown = false;

        function update() {
            ticking = false;
            var y = window.pageYOffset || document.documentElement.scrollTop || 0;
            var max = Math.max(1, (document.documentElement.scrollHeight || 1) - window.innerHeight);
            b.style.setProperty('--p', Math.min(100, Math.round((y / max) * 100)));
            var on = y > 320;
            if (on !== shown) {
                shown = on;
                b.classList.toggle('is-on', on);
                if (on) { b.classList.add('is-bounce'); setTimeout(function () { b.classList.remove('is-bounce'); }, 520); }
            }
        }

        window.addEventListener('scroll', function () {
            if (!ticking) { ticking = true; window.requestAnimationFrame(update); }
        }, { passive: true });
        window.addEventListener('resize', update);

        b.addEventListener('click', function () {
            window.scrollTo({ top: 0, behavior: reduce ? 'auto' : 'smooth' });
            var main = document.getElementById('main-content');
            if (main) setTimeout(function () { main.focus({ preventScroll: true }); }, reduce ? 0 : 450);
        });

        update();
    }

    /* ------------------------------------------------------------------
       3. Boot, and keep avatars painted when tables / chat add rows later
       ------------------------------------------------------------------ */
    function init() {
        paintAll();
        initBackToTop();

        if ('MutationObserver' in window) {
            var queued = false;
            new MutationObserver(function () {
                if (queued) return;
                queued = true;
                window.requestAnimationFrame(function () { queued = false; paintAll(); });
            }).observe(document.body, { childList: true, subtree: true });
        }
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();

    window.UMSC = Object.assign(window.UMSC || {}, { paintAvatars: paintAll });
})();
