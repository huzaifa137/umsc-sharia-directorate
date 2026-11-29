/* "More actions" menu of the application tables (layouts/views/list-actions.blade.php).
   The list is position:fixed, so a scrolling table wrapper can never clip it. Closes on outside click, Escape,
   scroll and resize; arrow keys move between items. The buttons inside keep their own click handlers. */
(function () {
    'use strict';

    var open = null;

    function close(refocus) {
        if (!open) return;
        open.list.hidden = true;
        open.btn.setAttribute('aria-expanded', 'false');
        if (refocus) open.btn.focus();
        open = null;
    }

    function place(btn, list) {
        list.hidden = false;
        list.style.visibility = 'hidden';
        var r = btn.getBoundingClientRect();
        var w = list.offsetWidth, h = list.offsetHeight;
        var rtl = document.documentElement.dir === 'rtl';
        var left = rtl ? r.left : r.right - w;
        left = Math.max(8, Math.min(left, window.innerWidth - w - 8));
        var top = r.bottom + 6;
        if (top + h > window.innerHeight - 8) top = Math.max(8, r.top - h - 6);
        list.style.left = left + 'px';
        list.style.top = top + 'px';
        list.style.visibility = '';
    }

    function items(list) { return Array.prototype.slice.call(list.querySelectorAll('[role="menuitem"]')); }

    document.addEventListener('click', function (e) {
        var toggle = e.target.closest('[data-ml-toggle]');
        if (toggle) {
            e.preventDefault();
            var list = toggle.parentNode.querySelector('.ml-menu__list');
            if (open && open.list === list) { close(); return; }
            close();
            place(toggle, list);
            toggle.setAttribute('aria-expanded', 'true');
            open = { btn: toggle, list: list };
            var first = items(list)[0];
            if (first) first.focus({ preventScroll: true });
            return;
        }
        if (!open) return;
        if (e.target.closest('.ml-menu__item')) { window.setTimeout(close, 0); } else { close(); }
    });

    document.addEventListener('keydown', function (e) {
        if (!open) return;
        if (e.key === 'Escape') { e.preventDefault(); close(true); return; }
        if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return;
        e.preventDefault();
        var list = items(open.list);
        var i = list.indexOf(document.activeElement);
        i = e.key === 'ArrowDown' ? (i + 1) % list.length : (i - 1 + list.length) % list.length;
        list[i].focus();
    });

    window.addEventListener('scroll', function () { close(); }, true);
    window.addEventListener('resize', function () { close(); });
})();
