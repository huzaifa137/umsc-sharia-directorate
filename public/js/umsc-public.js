(function () {
    'use strict';

    var header = document.querySelector('.u-header');
    function onScroll() { if (header) header.classList.toggle('is-scrolled', window.scrollY > 6); }
    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();

    var burger = document.getElementById('uBurger');
    var nav = document.getElementById('uNav');
    if (burger && nav) {
        burger.addEventListener('click', function () {
            var open = nav.classList.toggle('is-open');
            burger.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
        nav.addEventListener('click', function (e) {
            if (e.target.closest('a')) { nav.classList.remove('is-open'); burger.setAttribute('aria-expanded', 'false'); }
        });
    }

    // Highlight the nav link of the section currently in view
    var links = [].slice.call(document.querySelectorAll('.u-nav a[href*="#"]'));
    var map = links.map(function (a) {
        var id = a.getAttribute('href').split('#')[1];
        return { a: a, el: id ? document.getElementById(id) : null };
    }).filter(function (x) { return x.el; });
    if ('IntersectionObserver' in window && map.length) {
        var spy = new IntersectionObserver(function (entries) {
            entries.forEach(function (en) {
                if (!en.isIntersecting) return;
                map.forEach(function (x) { x.a.classList.toggle('is-active', x.el === en.target); });
            });
        }, { rootMargin: '-40% 0px -55% 0px' });
        map.forEach(function (x) { spy.observe(x.el); });
    }

    // Back to top: appears after scrolling, ring shows how far down the page you are.
    (function () {
        if (document.body.classList.contains('is-embed') || /[?&]embed=1/.test(window.location.search) || document.querySelector('.umsc-btt')) return;
        var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'umsc-btt';
        b.setAttribute('aria-label', 'Back to top');
        b.title = 'Back to top';
        b.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 15 7-7 7 7"/></svg>';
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
            var main = document.getElementById('main');
            if (main) setTimeout(function () { main.focus({ preventScroll: true }); }, reduce ? 0 : 450);
        });
        update();
    })();
})();
