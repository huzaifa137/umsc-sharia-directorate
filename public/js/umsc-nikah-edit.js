window.UMSC_T = window.UMSC_T || function (s) { return s; };
/* Nikah "Edit" buttons open the full registration wizard, pre-filled, instead of a modal.
   Capture phase on purpose: it runs before the legacy modal handlers and cancels them. */
(function () {
    'use strict';
    document.addEventListener('click', function (e) {
        var btn = e.target.closest && e.target.closest('.edit-application');
        if (!btn || !btn.dataset.id || btn.hasAttribute('data-legacy-edit')) return;
        e.preventDefault(); e.stopPropagation(); e.stopImmediatePropagation();
        if (btn.dataset.opening === '1') return;                         // double-click guard

        var url = '/nikah/' + encodeURIComponent(btn.dataset.id) + '/edit-form';
        var open = function () {
            btn.dataset.opening = '1';
            if (window.UMSCLoader) window.UMSCLoader.show('Opening application...', 'Loading the form with the saved details.');
            window.location.href = url;
        };
        if (window.Swal) {
            window.Swal.fire({
                title: UMSC_T('Edit this application?'),
                text: UMSC_T('The registration form will open with all saved details loaded.'),
                icon: 'question', showCancelButton: true, reverseButtons: true,
                confirmButtonText: UMSC_T('Yes, edit'), confirmButtonColor: '#136a3b', cancelButtonColor: '#66756c'
            }).then(function (r) { if (r.isConfirmed) open(); });
        } else if (window.confirm(UMSC_T('Edit this application?'))) open();
    }, true);
})();
