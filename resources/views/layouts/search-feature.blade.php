{{--
    Smart Search: find any application across every service by reference, name or keyword.
    Drop-in (@include('layouts.search-feature')); posts to /smart-search, which already limits results
    to the officer's own jurisdiction. Styles: public/css/umsc-smart-search.css (everything scoped under .ss).
    Element ids smartSearch / searchScope / searchResults / searchSuggestions are kept because a few pages
    read them.
--}}
@php($ssv = @filemtime(public_path('css/umsc-smart-search.css')))
<link rel="stylesheet" href="{{ asset('css/umsc-smart-search.css') }}?v={{ $ssv }}">

<section class="ss" id="ss" aria-label="Smart Search">
    <header class="ss-head">
        <span class="ss-head-ico"><i class="bx bx-search-alt-2" aria-hidden="true"></i></span>
        <div class="ss-head-tx">
            <h3>Smart Search</h3>
            <p>Find any application by reference, name or keyword. Results are limited to the records you are allowed to see.</p>
        </div>
    </header>

    <form class="ss-form" id="ssForm" role="search" autocomplete="off">
        <div class="ss-field">
            <i class="bx bx-search" aria-hidden="true"></i>
            <input type="search" id="smartSearch" name="keyword" maxlength="120" aria-label="Search applications"
                placeholder="Application ID, name or keyword (e.g. NK-2026-0042 or Ssebuliba)">
            <button type="button" class="ss-clear" id="ssClear" aria-label="Clear" hidden><i class="bx bx-x"></i></button>
            <button type="submit" class="ss-go" id="smartSearchBtn"><span>Search</span><i class="bx bx-right-arrow-alt" aria-hidden="true"></i></button>
        </div>

        <div class="ss-tools">
            <input type="hidden" id="searchScope" value="">
            <div class="ss-chips" role="group" aria-label="Search in">
                <button type="button" class="ss-chip is-on" data-scope=""><i class="bx bx-layer"></i>All services</button>
                <button type="button" class="ss-chip" data-scope="nikah" style="--c:#136a3b"><i class="bx bx-heart"></i>Nikah</button>
                <button type="button" class="ss-chip" data-scope="divorce" style="--c:#a8870a"><i class="bx bx-unlink"></i>Divorce</button>
                <button type="button" class="ss-chip" data-scope="inheritance" style="--c:#2f7fa3"><i class="bx bx-pie-chart-alt"></i>Inheritance</button>
                <button type="button" class="ss-chip" data-scope="guardianship" style="--c:#8a5a9e"><i class="bx bx-shield-quarter"></i>Guardianship</button>
                <button type="button" class="ss-chip" data-scope="convert" style="--c:#d9722b"><i class="bx bx-user-plus"></i>Converts</button>
                <button type="button" class="ss-chip" data-scope="consultancy" style="--c:#5d6b62"><i class="bx bx-conversation"></i>Consultation</button>
            </div>
            <button type="button" class="ss-filter" id="ssFilterBtn" aria-expanded="false" aria-controls="ssDates">
                <i class="bx bx-slider-alt"></i>Date range<span class="ss-dot" id="ssDot" hidden></span>
            </button>
        </div>

        <div class="ss-dates" id="ssDates" hidden>
            <label>From <input type="date" id="dateFrom"></label>
            <label>To <input type="date" id="dateTo"></label>
            <button type="button" class="ss-link" id="ssDatesReset">Reset dates</button>
        </div>
    </form>

    {{-- kept for pages that still look this element up; never shown --}}
    <div id="searchSuggestions" hidden></div>

    <div class="ss-out" id="searchResults" aria-live="polite"></div>
</section>

<script>
    (function () {
        const $ = id => document.getElementById(id);
        const form = $('ssForm'), input = $('smartSearch'), out = $('searchResults'), scope = $('searchScope');
        const dateFrom = $('dateFrom'), dateTo = $('dateTo'), dot = $('ssDot');
        let seq = 0;

        // Where each service's record page lives, and how it is drawn in the results.
        const MODULES = {
            nikah:        { label: 'Nikah',        icon: 'bx-heart',          color: '#136a3b', url: '/nikah/view/' },
            divorce:      { label: 'Divorce',      icon: 'bx-unlink',         color: '#a8870a', url: '/divorce/view/' },
            inheritance:  { label: 'Inheritance',  icon: 'bx-pie-chart-alt',  color: '#2f7fa3', url: '/inheritance/view/' },
            guardianship: { label: 'Guardianship', icon: 'bx-shield-quarter', color: '#8a5a9e', url: '/guardianship/view/' },
            convert:      { label: 'Converts',     icon: 'bx-user-plus',      color: '#d9722b', url: '/records/convert/' },
            consultancy:  { label: 'Consultation', icon: 'bx-conversation',   color: '#5d6b62', url: '/consultancy/' }
        };

        const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

        function pill(status) {
            const k = String(status || '').toLowerCase();
            if (k === 'submitted' || k === 'pending') return ['pending', 'Pending'];
            if (k === 'approved') return ['done', 'Approved'];
            if (k === 'accomplished' || k === 'active') return ['done', 'Completed'];
            if (k === 'rejected' || k === 'cancelled') return ['rejected', k.charAt(0).toUpperCase() + k.slice(1)];
            return ['other', k ? k.charAt(0).toUpperCase() + k.slice(1) : 'Recorded'];
        }

        function fmtDate(d) {
            if (!d) return '';
            const t = new Date(String(d).replace(' ', 'T'));
            return isNaN(t) ? '' : t.toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' });
        }

        function state(kind, title, text) {
            const icon = { idle: 'bx-search-alt', empty: 'bx-folder-open', error: 'bx-error-circle' }[kind];
            out.innerHTML = '<div class="ss-state is-' + kind + '"><span><i class="bx ' + icon + '"></i></span><b>' + esc(title) + '</b><p>' + esc(text) + '</p></div>';
        }

        function loading() {
            out.innerHTML = '<div class="ss-load" role="status"><i class="bx bx-loader-alt bx-spin"></i>Searching…</div>' +
                '<div class="ss-skel"></div><div class="ss-skel"></div><div class="ss-skel"></div>';
        }

        function render(items, keyword) {
            if (!items.length) {
                state('empty', 'No matches found', 'Nothing matches “' + keyword + '” here. Check the spelling, try fewer words, or search in all services.');
                return;
            }
            const rows = items.map(it => {
                const m = MODULES[it.module];
                const [tone, text] = pill(it.status);
                const when = fmtDate(it.application_date);
                const body =
                    '<span class="ss-r-ico" style="--c:' + (m ? m.color : '#5d6b62') + '"><i class="bx ' + (m ? m.icon : 'bx-file') + '"></i></span>' +
                    '<span class="ss-r-main"><code>#' + esc(it.application_id) + '</code><span class="ss-r-title">' + esc(it.title || 'Untitled record') + '</span>' +
                    '<small>' + esc(m ? m.label : it.module) + (when ? ' · ' + esc(when) : '') + '</small></span>' +
                    '<span class="ss-pill is-' + tone + '">' + esc(text) + '</span>' +
                    '<span class="ss-r-go">Open<i class="bx bx-right-arrow-alt"></i></span>';
                return m
                    ? '<a class="ss-r" href="' + m.url + encodeURIComponent(it.reference_id) + '">' + body + '</a>'
                    : '<div class="ss-r is-off" title="This record type has no page yet">' + body + '</div>';
            }).join('');
            const cap = items.length >= 50 ? 'Showing the 50 most recent matches. Narrow the search to see others.' : '';
            out.innerHTML = '<div class="ss-count"><b>' + items.length + '</b> ' + (items.length === 1 ? 'result' : 'results') + (cap ? ' <span>' + esc(cap) + '</span>' : '') + '</div>' +
                '<div class="ss-list">' + rows + '</div>';
        }

        async function run() {
            const keyword = input.value.trim();
            if (!keyword) {
                input.focus();
                state('idle', 'Type something to search', 'Enter a reference number, a name or any keyword from the application.');
                return;
            }
            const mine = ++seq;
            loading();
            try {
                const res = await fetch('/smart-search', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'Content-Type': 'application/x-www-form-urlencoded'
                    },
                    body: new URLSearchParams({ keyword, scope: scope.value, date_from: dateFrom.value, date_to: dateTo.value })
                });
                if (mine !== seq) return;                    // a newer search has started
                if (res.status === 401 || res.status === 419) { state('error', 'Your session has expired', 'Please sign in again to continue searching.'); return; }
                if (!res.ok) throw new Error('HTTP ' + res.status);
                render(await res.json(), keyword);
            } catch (e) {
                if (mine === seq) state('error', 'Search failed', 'We could not complete the search. Check your connection and try again.');
            }
        }

        form.addEventListener('submit', e => { e.preventDefault(); run(); });

        input.addEventListener('input', () => { $('ssClear').hidden = !input.value; });
        $('ssClear').addEventListener('click', () => {
            input.value = ''; $('ssClear').hidden = true; seq++; out.innerHTML = ''; input.focus();
        });

        document.querySelectorAll('#ss .ss-chip').forEach(chip => chip.addEventListener('click', () => {
            document.querySelectorAll('#ss .ss-chip').forEach(c => c.classList.toggle('is-on', c === chip));
            scope.value = chip.dataset.scope || '';
            if (input.value.trim()) run();
        }));

        const filterBtn = $('ssFilterBtn'), dates = $('ssDates');
        const syncDot = () => { dot.hidden = !(dateFrom.value || dateTo.value); };
        filterBtn.addEventListener('click', () => {
            dates.hidden = !dates.hidden;
            filterBtn.setAttribute('aria-expanded', String(!dates.hidden));
            filterBtn.classList.toggle('is-on', !dates.hidden);
        });
        [dateFrom, dateTo].forEach(el => el.addEventListener('change', () => { syncDot(); if (input.value.trim()) run(); }));
        $('ssDatesReset').addEventListener('click', () => { dateFrom.value = ''; dateTo.value = ''; syncDot(); if (input.value.trim()) run(); });
    })();
</script>
