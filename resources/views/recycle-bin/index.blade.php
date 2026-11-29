@extends('layouts.app')

{{--
    The one recycle bin. $category / $def say which service is showing; $tabs holds a counter per service the
    officer may open; $rows are the already-prepared rows of the current page (see RecycleBinController).
    Restore and permanent erase call each service's own endpoint: /{category}/{id}/restore and /{category}/{id}/purge.
--}}
@section('content')
    @php
        $v = fn (string $f) => @filemtime(public_path($f));
        $singular = $category . ' application';
    @endphp

    <link rel="stylesheet" href="{{ asset('css/umsc-module-list.css') }}?v={{ $v('css/umsc-module-list.css') }}">
    <link rel="stylesheet" href="{{ asset('css/umsc-recycle-bin.css') }}?v={{ $v('css/umsc-recycle-bin.css') }}">

    <div class="container-xxl flex-grow-1 container-p-y">
        <div class="ml rb" style="--mod: {{ $def['color'] }}">

            {{-- ============ HERO ============ --}}
            <section class="ml-hero" aria-label="Recycle bin">
                <div class="ml-hero-grid">
                    <div>
                        <nav class="ml-crumbs" aria-label="Breadcrumb">
                            <a href="{{ route('user.dashboard') }}">Dashboard</a><i class="bx bx-chevron-right"></i>
                            <span>Recycle bin</span><i class="bx bx-chevron-right"></i>
                            <span>{{ $def['label'] }}</span>
                        </nav>
                        <h1 class="ml-title"><i class="bx bx-trash ml-title-ico" aria-hidden="true"></i>Recycle bin</h1>
                        <p class="ml-lede">
                            Deleted applications wait here for {{ $retentionDays }} days. Restore one to bring it back exactly as it was;
                            after that the record and its photos are erased automatically.
                        </p>
                        <div class="ml-hero-actions">
                            @can_permission($category . '.view')
                                <a href="{{ route($category . '.status.applications', 100) }}" class="ml-btn"><i class="bx bx-layer"></i>All {{ strtolower($def['label']) }} applications</a>
                            @endcan_permission
                            <a href="{{ route('user.dashboard') }}" class="ml-btn"><i class="bx bx-line-chart"></i>Dashboard</a>
                        </div>
                    </div>

                    <div class="ml-stats">
                        <div class="ml-stat is-on">
                            <i class="bx {{ $def['icon'] }} ml-stat-ico t-all"></i>
                            <div><b>{{ number_format($tabs[$category]['count']) }}</b><span>In {{ $def['label'] }} bin</span></div>
                        </div>
                        <div class="ml-stat">
                            <i class="bx bx-trash ml-stat-ico t-red"></i>
                            <div><b>{{ number_format($total) }}</b><span>Across all categories</span></div>
                        </div>
                    </div>
                </div>
            </section>

            {{-- ============ CATEGORY SWITCH + SEARCH ============ --}}
            <div class="ml-bar">
                <nav class="ml-tabs" aria-label="Choose a category">
                    @foreach ($tabs as $key => $tab)
                        <a href="{{ route('recycle-bin', ['category' => $key]) }}"
                            class="ml-tab {{ $category === $key ? 'is-on' : '' }}" @if ($category === $key) aria-current="page" @endif>
                            <i class="bx {{ $tab['icon'] }}" aria-hidden="true"></i>{{ $tab['label'] }}
                            <span class="n">{{ number_format($tab['count']) }}</span>
                        </a>
                    @endforeach
                </nav>

                <form class="ml-search" method="GET" action="{{ route('recycle-bin') }}" role="search">
                    <input type="hidden" name="category" value="{{ $category }}">
                    <i class="bx bx-search-alt-2"></i>
                    <input type="search" name="q" value="{{ $q }}" autocomplete="off" aria-label="Search the recycle bin"
                        placeholder="{{ match ($category) { 'inheritance' => 'Search by reference or name of the deceased', 'guardianship' => 'Search by reference, ward or guardian', 'consultancy' => 'Search by reference, applicant, subject or telephone', default => 'Search by reference or names' } }}">
                    @if ($q !== '')
                        <a class="clear" href="{{ route('recycle-bin', ['category' => $category]) }}" title="Clear search"><i class="bx bx-x"></i></a>
                    @endif
                    <button class="go" type="submit">Search</button>
                </form>
            </div>

            {{-- ============ TABLE ============ --}}
            <section class="ml-card">
                <div class="ml-card-head">
                    <b>Deleted {{ $def['label'] }} applications</b>
                    <span>
                        {{ number_format($applications->total()) }} {{ \Illuminate\Support\Str::plural('record', $applications->total()) }}
                        @if ($q !== '') matching <mark>{{ $q }}</mark> @endif
                    </span>
                </div>

                <div class="ml-scroll">
                    <table class="ml-table">
                        <thead>
                            <tr>
                                <th>Reference</th>
                                <th>{{ $def['subject'] }}</th>
                                <th>Status when deleted</th>
                                <th>Deleted</th>
                                <th>Reason</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($rows as $r)
                                <tr>
                                    <td>
                                        <div class="ml-ref">
                                            <span class="ml-ref-ico"><i class="bx {{ $def['icon'] }}"></i></span>
                                            <div><code>#{{ $r['ref'] }}</code><small>{{ $def['label'] }}</small></div>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="ml-name">{{ $r['subject'] }}</span>
                                        @if ($r['detail'])<span class="ml-sub">{{ $r['detail'] }}</span>@endif
                                    </td>
                                    <td><span class="ml-pill s-other">{{ $r['status'] }}</span></td>
                                    <td>
                                        <div class="ml-when">
                                            <b>{{ $r['deleted_at']->format('j M Y, H:i') }}</b>
                                            @if ($r['by'])<small>by {{ $r['by'] }}</small>@endif
                                            <span class="rb-left {{ $r['days_left'] <= 5 ? 'is-low' : '' }}">
                                                <i class="bx bx-timer"></i>{{ $r['days_left'] }} {{ \Illuminate\Support\Str::plural('day', $r['days_left']) }} left
                                            </span>
                                        </div>
                                    </td>
                                    <td class="rb-reason">{{ $r['reason'] }}</td>
                                    <td>
                                        <div class="ml-acts">
                                            <button type="button" class="rb-btn rb-btn--restore bin-restore" data-id="{{ $r['id'] }}">
                                                <i class="bx bx-undo"></i>Restore
                                            </button>
                                            @if ($canPurge)
                                                <button type="button" class="rb-btn rb-btn--erase bin-purge" data-id="{{ $r['id'] }}" data-ref="{{ $r['ref'] }}">
                                                    <i class="bx bx-trash"></i>Erase now
                                                </button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" style="padding:0">
                                        <div class="ml-empty">
                                            <span class="ml-empty-ico"><i class="bx {{ $q !== '' ? 'bx-search-alt' : 'bx-check-shield' }}"></i></span>
                                            <h5>{{ $q !== '' ? 'No matches found' : 'This bin is empty' }}</h5>
                                            <p>
                                                @if ($q !== '')
                                                    No deleted {{ $singular }} matches &ldquo;{{ $q }}&rdquo;. Check the spelling or try fewer words.
                                                @else
                                                    No {{ $singular }}s are waiting here. Deleted ones will appear for {{ $retentionDays }} days before they are erased.
                                                @endif
                                            </p>
                                            @if ($q !== '')
                                                <a class="ml-btn" href="{{ route('recycle-bin', ['category' => $category]) }}"><i class="bx bx-x"></i>Clear search</a>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if ($applications->total() > 0)
                    <div class="ml-foot">
                        <small>Showing {{ $applications->firstItem() }}&ndash;{{ $applications->lastItem() }} of {{ number_format($applications->total()) }}</small>
                        @if ($applications->hasPages())
                            {{ $applications->links('pagination::bootstrap-5') }}
                        @endif
                    </div>
                @endif
            </section>
        </div>
    </div>

    <script>
        (function () {
            const category = @json($category);
            const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

            async function send(url, method, body) {
                const res = await fetch(url, {
                    method,
                    headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json' },
                    body: body ? JSON.stringify(body) : undefined
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok || data.success === false) {
                    const first = data.errors ? Object.values(data.errors)[0][0] : null;
                    throw new Error(first || data.message || ('Request failed (' + res.status + ')'));
                }
                return data;
            }

            document.addEventListener('click', function (e) {
                const restore = e.target.closest('.bin-restore');
                const purge = e.target.closest('.bin-purge');

                if (restore) {
                    Swal.fire({
                        title: 'Restore this application?',
                        text: 'It returns to the lists, search and certificate checks with the status it had.',
                        icon: 'question',
                        showCancelButton: true,
                        confirmButtonText: 'Restore',
                        confirmButtonColor: '#16a34a',
                        showLoaderOnConfirm: true,
                        preConfirm: () => send(`/${category}/${restore.dataset.id}/restore`, 'POST')
                            .catch(err => Swal.showValidationMessage(err.message))
                    }).then(r => {
                        if (r.isConfirmed) location.reload();
                    });
                }

                if (purge) {
                    const ref = purge.dataset.ref;
                    Swal.fire({
                        title: 'Erase permanently?',
                        html: 'This deletes <b>all information and stored files</b> for this application. It cannot be undone.<br>' +
                              'Only the reference number is kept, so a printed certificate reads as <i>withdrawn</i> when checked.' +
                              '<br><br>Type <b>' + ref + '</b> to confirm.',
                        icon: 'warning',
                        input: 'text',
                        inputPlaceholder: ref,
                        showCancelButton: true,
                        confirmButtonText: 'Next',
                        confirmButtonColor: '#dc2626',
                        inputValidator: v => (v || '').trim().toUpperCase() !== ref.toUpperCase() ? 'The reference does not match.' : undefined
                    }).then(first => {
                        if (!first.isConfirmed) return;

                        Swal.fire({
                            title: 'Reason for erasing',
                            input: 'textarea',
                            inputPlaceholder: 'e.g. Duplicate, entered in error, legal request',
                            inputValidator: v => (!v || v.trim().length < 5) ? 'Please give a reason (at least 5 characters).' : undefined,
                            showCancelButton: true,
                            confirmButtonText: 'Erase permanently',
                            confirmButtonColor: '#dc2626',
                            showLoaderOnConfirm: true,
                            preConfirm: reason => send(`/${category}/${purge.dataset.id}/purge`, 'DELETE', { reason: reason.trim(), confirm: first.value.trim() })
                                .catch(err => Swal.showValidationMessage(err.message))
                        }).then(done => {
                            if (!done.isConfirmed || !done.value) return;
                            Swal.fire({ icon: 'success', title: 'Erased', text: done.value.message, confirmButtonColor: '#16a34a' })
                                .then(() => location.reload());
                        });
                    });
                }
            });
        })();
    </script>
@endsection
