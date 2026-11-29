window.UMSC_T = window.UMSC_T || function (s) { return s; };
/* UMSC activity log: expandable detail rows and filter niceties (the page works as plain HTML without this). */
(function () {
    'use strict';

    var table = document.getElementById('al-table');
    if (!table) return;

    function setOpen(btn, open) {
        var row = document.getElementById(btn.getAttribute('aria-controls'));
        if (!row) return;
        row.hidden = !open;
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        btn.setAttribute('aria-label', open ? UMSC_T('Hide details') : UMSC_T('Show details'));
        btn.closest('tr').classList.toggle('is-open', open);
    }

    table.addEventListener('click', function (e) {
        var btn = e.target.closest('.al-toggle');
        if (btn) setOpen(btn, btn.getAttribute('aria-expanded') !== 'true');
    });

    var all = document.getElementById('al-toggle-all');
    if (all) {
        all.addEventListener('click', function () {
            var buttons = table.querySelectorAll('.al-toggle');
            var open = all.getAttribute('data-open') !== '1';
            buttons.forEach(function (b) { setOpen(b, open); });
            all.setAttribute('data-open', open ? '1' : '0');
            all.querySelector('span').textContent = open ? UMSC_T('Collapse all') : UMSC_T('Expand all');
        });
    }

    var form = document.getElementById('al-form');
    if (form) {
        form.querySelectorAll('select').forEach(function (s) {
            s.addEventListener('change', function () { form.submit(); });
        });
        var from = form.querySelector('[name="date_from"]'), to = form.querySelector('[name="date_to"]');
        function link() {
            if (from.value) to.min = from.value; else to.removeAttribute('min');
            to.setCustomValidity(from.value && to.value && to.value < from.value ? UMSC_T('The "To" date must be on or after the "From" date.') : '');
        }
        from.addEventListener('change', link); to.addEventListener('change', link); link();
    }
})();
