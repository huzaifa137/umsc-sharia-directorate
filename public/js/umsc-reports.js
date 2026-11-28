/* UMSC reports: filter form niceties. Everything still works as a plain GET form without this file. */
(function () {
    'use strict';

    var form = document.getElementById('filterForm');
    if (!form) return;

    var from = form.querySelector('[name="date_from"]');
    var to = form.querySelector('[name="date_to"]');

    function iso(d) {
        var m = String(d.getMonth() + 1).padStart(2, '0'), day = String(d.getDate()).padStart(2, '0');
        return d.getFullYear() + '-' + m + '-' + day;
    }

    // dropdowns apply straight away; typed search waits for Enter / Apply
    Array.prototype.filter.call(form.elements, function (el) { return el.tagName === 'SELECT'; }).forEach(function (s) {
        s.addEventListener('change', function () { form.submit(); });
    });

    // keep the two dates consistent while the officer picks them
    function link() {
        if (from.value && to.value && to.value < from.value) {
            to.setCustomValidity('The "To" date must be on or after the "From" date.');
        } else {
            to.setCustomValidity('');
        }
        if (from.value) to.min = from.value; else to.removeAttribute('min');
    }
    from.addEventListener('change', link);
    to.addEventListener('change', link);
    link();

    // one-click ranges
    document.querySelectorAll('[data-range]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var now = new Date(), start = new Date(now), kind = btn.getAttribute('data-range');
            if (kind === '7d') start.setDate(now.getDate() - 6);
            else if (kind === '30d') start.setDate(now.getDate() - 29);
            else if (kind === 'month') start = new Date(now.getFullYear(), now.getMonth(), 1);
            else if (kind === 'year') start = new Date(now.getFullYear(), 0, 1);
            from.value = iso(start);
            to.value = iso(now);
            form.submit();
        });
    });

    // exports are plain links; show that something is happening
    document.querySelectorAll('[data-export]').forEach(function (a) {
        a.addEventListener('click', function () {
            a.classList.add('is-busy');
            a.setAttribute('aria-busy', 'true');
            setTimeout(function () { a.classList.remove('is-busy'); a.removeAttribute('aria-busy'); }, 4000);
        });
    });
})();
