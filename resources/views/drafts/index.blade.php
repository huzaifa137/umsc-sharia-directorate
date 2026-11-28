@extends('layouts.app')

{{--
    "My drafts": same banner, tabs and table card as the recycle bin and the application lists (umsc-module-list.css).
    Drafts live in this browser only (localStorage), so the rows, counters and tabs are drawn by public/js/umsc-drafts-page.js.
    $forms = the services this officer may start an application for (see DraftController).
--}}
@section('content')
    @php
        $v = fn (string $f) => @filemtime(public_path($f));
    @endphp

    <link rel="stylesheet" href="{{ asset('css/umsc-module-list.css') }}?v={{ $v('css/umsc-module-list.css') }}">
    <link rel="stylesheet" href="{{ asset('css/umsc-drafts.css') }}?v={{ $v('css/umsc-drafts.css') }}">

    <div class="container-xxl flex-grow-1 container-p-y">
        <div class="ml dr" id="drafts-root" data-user="{{ auth()->id() }}" data-forms='@json($forms)'>

            {{-- ============ HERO ============ --}}
            <section class="ml-hero" aria-label="My drafts">
                <div class="ml-hero-grid">
                    <div>
                        <nav class="ml-crumbs" aria-label="Breadcrumb">
                            <a href="{{ route('user.dashboard') }}">Dashboard</a><i class="bx bx-chevron-right"></i>
                            <span>My drafts</span>
                        </nav>
                        <h1 class="ml-title"><i class="bx bx-edit-alt ml-title-ico" aria-hidden="true"></i>My drafts</h1>
                        <p class="ml-lede">
                            Unfinished applications you started on this device. Pick one to carry on where you stopped.
                            Drafts are kept for 30 days and are only visible to you, on this browser.
                        </p>
                        <div class="ml-hero-actions">
                            @foreach (collect($forms)->take(1) as $form)
                                <a href="{{ $form['url'] }}" class="ml-btn ml-btn--gold"><i class="bx bx-plus-circle"></i>New {{ $form['title'] }} application</a>
                            @endforeach
                            <a href="{{ route('user.dashboard') }}" class="ml-btn"><i class="bx bx-line-chart"></i>Dashboard</a>
                        </div>
                    </div>

                    <div class="ml-stats">
                        <div class="ml-stat is-on">
                            <i class="bx bx-edit-alt ml-stat-ico t-all"></i>
                            <div><b id="dr-total">0</b><span>Unfinished drafts</span></div>
                        </div>
                        <div class="ml-stat">
                            <i class="bx bx-time-five ml-stat-ico t-amber"></i>
                            <div><b id="dr-expiring">0</b><span>Expiring within 5 days</span></div>
                        </div>
                    </div>
                </div>
            </section>

            {{-- ============ FORM SWITCH ============ --}}
            <div class="ml-bar">
                <nav class="ml-tabs" id="drafts-tabs" aria-label="Choose a form"></nav>
            </div>

            {{-- ============ TABLE ============ --}}
            <section class="ml-card">
                <div class="ml-card-head">
                    <b id="dr-card-title">All drafts</b>
                    <span id="dr-card-count"></span>
                </div>

                <div class="ml-scroll">
                    <table class="ml-table">
                        <thead>
                            <tr>
                                <th>Draft</th>
                                <th>Progress</th>
                                <th>Last saved</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody id="drafts-body"></tbody>
                    </table>
                </div>

                <div id="drafts-empty" class="ml-empty" hidden>
                    <span class="ml-empty-ico"><i class="bx bx-folder-open"></i></span>
                    <h5 id="dr-empty-title">No unfinished drafts</h5>
                    <p id="dr-empty-text">When you leave an application half-way, it is saved here automatically so you can finish it later.</p>
                </div>
            </section>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/umsc-form-kit.js') }}?v={{ @filemtime(public_path('js/umsc-form-kit.js')) }}"></script>
    <script src="{{ asset('js/umsc-drafts-page.js') }}?v={{ @filemtime(public_path('js/umsc-drafts-page.js')) }}"></script>
@endpush
