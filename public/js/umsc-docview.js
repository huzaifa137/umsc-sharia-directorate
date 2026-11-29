window.UMSC_T = window.UMSC_T || function (s) { return s; };
/* UMSC in-page document viewer.
   Certificates, print pages and uploaded files (PDF / images) open in a full-screen panel on top of the
   current page instead of a new browser tab, so the officer never leaves the system.

   Markup   <a href="..." data-docview data-docview-title="Certificate">          system page (certificate, print view)
            <a href="/storage/..." data-docview="file" data-docview-title="...">   uploaded file (PDF, image)
   Script   UMSCDocView.open(url, { title, file: true|false, print: true|false })     UMSCDocView.close()

   System pages are loaded with ?embed=1&view=1, which hides the app chrome (see layouts/app.blade.php).
   Needs nothing but the browser; uses UMSCLoader.download for the Download button when it is available. */
(function () {
    'use strict';
    if (window.UMSCDocView) return;

    var root, frame, titleEl, loadEl, btnPrint, btnDl, btnClose, lastFocus = null, cur = null, canFrameDownload = false;

    function build() {
        if (root) return;
        root = document.createElement('div');
        root.className = 'umsc-dv';
        root.hidden = true;
        root.setAttribute('role', 'dialog');
        root.setAttribute('aria-modal', 'true');
        root.setAttribute('aria-labelledby', 'umscDvTitle');
        root.innerHTML =
            '<div class="umsc-dv__bar">' +
                '<div class="umsc-dv__title"><i class="bx bx-file" aria-hidden="true"></i><span id="umscDvTitle">Document</span></div>' +
                '<div class="umsc-dv__actions">' +
                    '<button type="button" class="umsc-dv__btn" data-dv="print"><i class="bx bx-printer" aria-hidden="true"></i><span>Print</span></button>' +
                    '<button type="button" class="umsc-dv__btn umsc-dv__btn--primary" data-dv="download"><i class="bx bx-download" aria-hidden="true"></i><span>Download</span></button>' +
                    '<button type="button" class="umsc-dv__btn umsc-dv__btn--icon" data-dv="close" aria-label="Close"><i class="bx bx-x" aria-hidden="true"></i></button>' +
                '</div>' +
            '</div>' +
            '<div class="umsc-dv__stage">' +
                '<div class="umsc-dv__load" role="status" aria-live="polite"><span class="umsc-dv__spin" aria-hidden="true"></span><b>Preparing document…</b></div>' +
                '<iframe class="umsc-dv__frame" title="Document preview"></iframe>' +
            '</div>';
        document.body.appendChild(root);

        frame = root.querySelector('iframe');
        titleEl = root.querySelector('#umscDvTitle');
        loadEl = root.querySelector('.umsc-dv__load');
        btnPrint = root.querySelector('[data-dv="print"]');
        btnDl = root.querySelector('[data-dv="download"]');
        btnClose = root.querySelector('[data-dv="close"]');

        btnClose.addEventListener('click', close);
        btnPrint.addEventListener('click', print);
        btnDl.addEventListener('click', download);
        frame.addEventListener('load', onLoad);

        // keep keyboard focus inside the panel while it is open
        root.addEventListener('keydown', function (e) {
            if (e.key !== 'Tab') return;
            var items = [btnPrint, btnDl, btnClose].filter(function (b) { return !b.hidden && !b.disabled; });
            if (!items.length) return;
            var first = items[0], last = items[items.length - 1];
            if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
            else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
        });
    }

    function embedUrl(url) {
        var u = new URL(url, location.href);
        u.searchParams.set('embed', '1');
        u.searchParams.set('view', '1');
        return u.pathname + u.search + u.hash;
    }

    function onLoad() {
        if (!cur || frame.getAttribute('src') === 'about:blank') return;
        loadEl.hidden = true;
        var doc = null;
        try { doc = frame.contentDocument; } catch (e) { doc = null; }
        canFrameDownload = !!(doc && doc.getElementById('certDownload'));
        if (!cur.title && doc && doc.title) titleEl.textContent = doc.title.split('|')[0].trim();
        refreshButtons();
    }

    function refreshButtons() {
        btnPrint.hidden = cur && cur.print === false;
        // a certificate builds its own PDF; an uploaded file is saved as it is
        btnDl.hidden = !(canFrameDownload || (cur && cur.file));
        btnDl.querySelector('span').textContent = canFrameDownload ? UMSC_T('Download PDF') : 'Download';
    }

    function open(url, opts) {
        if (!url) return;
        build();
        opts = opts || {};
        cur = { url: url, title: opts.title || '', file: !!opts.file, print: opts.print };
        canFrameDownload = false;

        titleEl.textContent = cur.title || 'Document';
        loadEl.hidden = false;
        refreshButtons();
        if (!lastFocus) lastFocus = document.activeElement;

        root.hidden = false;
        document.documentElement.classList.add('umsc-dv-open');
        frame.setAttribute('src', cur.file ? url : embedUrl(url));
        setTimeout(function () { btnClose.focus(); }, 30);
    }

    function close() {
        if (!root || root.hidden) return;
        root.hidden = true;
        document.documentElement.classList.remove('umsc-dv-open');
        frame.setAttribute('src', 'about:blank');      // stop any PDF build and free the memory
        cur = null;
        if (lastFocus && lastFocus.focus) { try { lastFocus.focus(); } catch (e) { /* element gone */ } }
        lastFocus = null;
    }

    function print() {
        try { frame.contentWindow.focus(); frame.contentWindow.print(); }
        catch (e) { notify('info', 'Use the Download button, then print the saved file.'); }
    }

    function download() {
        if (!cur) return;
        if (canFrameDownload) {
            try { frame.contentDocument.getElementById('certDownload').click(); return; } catch (e) { /* fall through */ }
        }
        if (cur.file) {
            if (window.UMSCLoader && window.UMSCLoader.download) window.UMSCLoader.download(cur.url, 'Preparing your file...');
            else window.location.href = cur.url;
        }
    }

    function notify(type, msg) {
        if (window.UMSC && window.UMSC.toast) window.UMSC.toast(type, msg); else window.alert(msg);
    }

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && root && !root.hidden && !document.querySelector('.swal2-container')) { e.preventDefault(); close(); }
    });

    // Delegated, capture phase: also works for links added later (modals, JS-built tables).
    document.addEventListener('click', function (e) {
        var a = e.target.closest && e.target.closest('[data-docview]');
        if (!a || e.button > 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        var url = a.getAttribute('data-docview-url') || a.getAttribute('href');
        if (!url || url === '#') return;
        e.preventDefault();
        open(url, {
            title: a.getAttribute('data-docview-title') || a.getAttribute('title') || '',
            file: a.getAttribute('data-docview') === 'file'
        });
    }, true);

    window.UMSCDocView = { open: open, close: close };
})();
