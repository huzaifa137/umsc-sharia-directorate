window.UMSC_T = window.UMSC_T || function (s) { return s; };
/* UMSC certificates (Patch 11): fit-to-screen, QR code, print and PDF.
   The sheet is always built at true A4 size; on screen it is only scaled
   down to fit, and the scale is removed before the PDF is captured. */
(function () {
    'use strict';

    var embedded = false;
    try { embedded = window.self !== window.top; } catch (e) { embedded = true; }
    if (embedded) document.documentElement.classList.add('is-embedded');
    // The in-page viewer (umsc-docview.js) adds view=1: fit the sheet to its width. The hidden bulk-print frame stays at true size.
    var viewer = embedded && /[?&]view=1(&|$)/.test(window.location.search);
    if (viewer) document.documentElement.classList.add('is-viewer');

    var sheet = document.querySelector('.certificate');
    var box = document.querySelector('.cert-box');
    var fit = document.querySelector('.cert-fit');
    if (!sheet || !box || !fit) return;

    function layout() {
        var w = sheet.offsetWidth, h = sheet.offsetHeight;
        var avail = document.documentElement.clientWidth - (viewer ? 24 : embedded ? 0 : 32);
        var s = (embedded && !viewer) ? 1 : Math.min(1, avail / w);
        fit.style.transform = s < 1 ? 'scale(' + s + ')' : '';
        box.style.width = Math.round(w * s) + 'px';
        box.style.height = Math.round(h * s) + 'px';
    }
    layout();
    window.addEventListener('resize', layout);

    // Long content: shrink the body text step by step until it fits the sheet.
    function fitBody() {
        var body = sheet.querySelector('.cert-body');
        if (!body) return;
        var f = 1;
        body.style.setProperty('--fit', f);
        while (body.scrollHeight - body.clientHeight > 1 && f > 0.72) {
            f = Math.round((f - 0.04) * 100) / 100;
            body.style.setProperty('--fit', f);
        }
        if (body.scrollHeight - body.clientHeight > 1) sheet.setAttribute('data-overfull', 'true');
    }
    fitBody();
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(fitBody);


    // Certificate of Nikah (design width 1536): headings and Arabic are fitted to the artwork width, and long names shrink a little instead of overflowing.
    function fitNikah() {
        var scale = sheet.offsetWidth / 1536;
        [].forEach.call(sheet.querySelectorAll('[data-target-width]'), function (el) {
            var holder = el.parentNode;
            el.style.fontSize = '';
            holder.style.fontSize = '';
            var base = parseFloat(window.getComputedStyle(el).fontSize);
            var want = parseFloat(el.getAttribute('data-target-width')) * scale;
            var have = el.offsetWidth;
            if (have > 0 && want > 0) el.style.fontSize = (base * want / have) + 'px';
        });
        [].forEach.call(sheet.querySelectorAll('[data-fit-width]'), function (el) {
            var limit = parseFloat(el.getAttribute('data-fit-width')) * scale;
            el.style.fontSize = '';
            var base = parseFloat(window.getComputedStyle(el).fontSize), f = 1;
            var widest = function () { return Math.max.apply(null, [].map.call(el.children, function (c) { return c.offsetWidth; }).concat([0])); };
            while (widest() > limit && f > 0.55) { f -= 0.03; el.style.fontSize = (base * f) + 'px'; }
        });
    }
    if (sheet.classList.contains('certificate--nikah')) {
        fitNikah();
        if (document.fonts && document.fonts.ready) document.fonts.ready.then(fitNikah);
    }

    // Certificate of Inheritance, Divorce and Guardianship (design-unit artwork; width in data-design-width, default 1536): a long name or value shrinks a little instead of overflowing its place.
    function fitInheritance() {
        var scale = sheet.offsetWidth / (parseFloat(sheet.getAttribute('data-design-width')) || 1536);
        [].forEach.call(sheet.querySelectorAll('[data-fit-width]'), function (el) {
            var limit = parseFloat(el.getAttribute('data-fit-width')) * scale;
            el.style.fontSize = '';
            var base = parseFloat(window.getComputedStyle(el).fontSize), f = 1;
            var widest = function () { return Math.max.apply(null, [].map.call(el.children, function (c) { return c.offsetWidth; }).concat([0])); };
            while (widest() > limit && f > 0.5) { f -= 0.03; el.style.fontSize = (base * f) + 'px'; }
        });
    }
    if (sheet.classList.contains('certificate--inheritance') || sheet.classList.contains('certificate--divorce') || sheet.classList.contains('certificate--guardianship')) {
        fitInheritance();
        if (document.fonts && document.fonts.ready) document.fonts.ready.then(fitInheritance);
    }

    // QR code for the public verification page
    var qr = document.getElementById('qr');
    if (qr && window.QRCode) {
        new window.QRCode(qr, {
            text: qr.getAttribute('data-url'),
            width: 120, height: 120,
            colorDark: '#0d4b1e', colorLight: '#ffffff',
            correctLevel: window.QRCode.CorrectLevel.M
        });
    }

    var back = document.getElementById('certBack');
    if (back) back.addEventListener('click', function () {
        if (window.history.length > 1) window.history.back(); else window.close();
    });

    var printBtn = document.getElementById('certPrint');
    if (printBtn) printBtn.addEventListener('click', function () { window.print(); });

    var dl = document.getElementById('certDownload');
    var loader = document.getElementById('certLoader');
    if (dl) dl.addEventListener('click', function () {
        if (!window.html2pdf) { window.alert(UMSC_T('The PDF tool could not be loaded. Check your connection, or use Print and choose "Save as PDF".')); return; }

        dl.disabled = true;
        if (loader) loader.classList.add('is-on');

        // Capture at full size, then put the on-screen scale back.
        fit.style.transform = '';
        var portrait = sheet.getAttribute('data-orientation') === 'portrait';
        var done = function () {
            layout();
            dl.disabled = false;
            if (loader) loader.classList.remove('is-on');
        };

        var ready = document.fonts && document.fonts.ready ? document.fonts.ready : Promise.resolve();
        ready.then(function () {
            return window.html2pdf().set({
                margin: 0,
                filename: sheet.getAttribute('data-filename') || 'certificate.pdf',
                image: { type: 'jpeg', quality: 1 },
                html2canvas: { scale: 3, useCORS: true, backgroundColor: '#fefdf9', scrollX: 0, scrollY: 0 },
                jsPDF: { unit: 'mm', format: 'a4', orientation: portrait ? 'portrait' : 'landscape' }
            }).from(sheet).save();
        }).then(done).catch(function () {
            done();
            window.alert(UMSC_T('The PDF could not be generated. Use Print and choose "Save as PDF" instead.'));
        });
    });
})();
