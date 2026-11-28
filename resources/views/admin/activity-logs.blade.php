@extends('layouts.app')

{{--
    Activity log (audit trail): same banner, result tabs, filter bar and table card as the application lists
    (umsc-module-list.css + umsc-activity-logs.css). $logs is a paginator of ActivityLog; $stats = today/failed/officers/total/matching;
    $tabCounts = all/success/fail (ignoring the result filter); $actions = distinct action names for the filter.
    Secrets are masked by ActivityLog::changeRows(), never in the view.
--}}
@section('content')
    @php
        $v = fn (string $f) => @filemtime(public_path($f));
        $hasFilters = collect($filters)->filter()->isNotEmpty();
        $tabUrl = fn (string $status) => route('activity-logs.index', array_filter(array_merge($filters, ['status' => $status])));
        $tabs = [['', 'All', $tabCounts['all']], ['success', 'Successful', $tabCounts['success']], ['fail', 'Failed', $tabCounts['fail']]];
    @endphp

    <link rel="stylesheet" href="{{ asset('css/umsc-module-list.css') }}?v={{ $v('css/umsc-module-list.css') }}">
    <link rel="stylesheet" href="{{ asset('css/umsc-activity-logs.css') }}?v={{ $v('css/umsc-activity-logs.css') }}">

    <div class="container-xxl flex-grow-1 container-p-y">
        <div class="ml al" style="--mod: #136a3b">

            {{-- ============ HERO ============ --}}
            <section class="ml-hero" aria-label="Activity log">
                <div class="ml-hero-grid">
                    <div>
                        <nav class="ml-crumbs" aria-label="Breadcrumb">
                            <a href="{{ route('user.dashboard') }}">Dashboard</a><i class="bx bx-chevron-right"></i>
                            <a href="{{ route('users.dashboard') }}">Users</a><i class="bx bx-chevron-right"></i>
                            <span>Activity log</span>
                        </nav>
                        <h1 class="ml-title"><i class="bx bx-history ml-title-ico" aria-hidden="true"></i>Activity log</h1>
                        <p class="ml-lede">
                            A permanent record of sign-ins, changes and decisions made by officers in your scope.
                            Passwords, tokens and ID numbers are always masked.
                        </p>
                        <div class="ml-hero-actions">
                            <a class="ml-btn ml-btn--gold" href="{{ route('activity-logs.export', array_filter($filters)) }}"><i class="bx bx-download"></i>Export CSV</a>
                            <a href="{{ route('users.dashboard') }}" class="ml-btn"><i class="bx bx-group"></i>Users</a>
                        </div>
                    </div>

                    <div class="ml-stats">
                        <a href="{{ route('activity-logs.index') }}" class="ml-stat {{ !$hasFilters ? 'is-on' : '' }}">
                            <i class="bx bx-calendar-event ml-stat-ico t-all"></i>
                            <div><b>{{ number_format($stats['today']) }}</b><span>Events today</span></div>
                        </a>
                        <div class="ml-stat">
                            <i class="bx bx-user-check ml-stat-ico t-green"></i>
                            <div><b>{{ number_format($stats['officers']) }}</b><span>Active officers, 7 days</span></div>
                        </div>
                        <a href="{{ route('activity-logs.index', ['status' => 'fail']) }}" class="ml-stat {{ $filters['status'] === 'fail' ? 'is-on' : '' }}">
                            <i class="bx bx-error-circle ml-stat-ico {{ $stats['failed'] ? 't-red' : 't-all' }}"></i>
                            <div><b>{{ number_format($stats['failed']) }}</b><span>Failed, 7 days</span></div>
                        </a>
                        <div class="ml-stat">
                            <i class="bx bx-layer ml-stat-ico t-all"></i>
                            <div><b>{{ number_format($stats['total']) }}</b><span>Events recorded</span></div>
                        </div>
                    </div>
                </div>
            </section>

            {{-- ============ FILTERS ============ --}}
            <form id="al-form" class="al-filters" method="GET" action="{{ route('activity-logs.index') }}" role="search">
                @if ($filters['status'] !== '')<input type="hidden" name="status" value="{{ $filters['status'] }}">@endif

                <div class="al-field {{ $errors->has('q') ? 'is-invalid' : '' }}">
                    <label for="al-q">Search</label>
                    <input id="al-q" type="search" name="q" value="{{ $filters['q'] }}" maxlength="100" autocomplete="off" placeholder="Officer, action, description or IP address">
                </div>
                <div class="al-field">
                    <label for="al-action">Action</label>
                    <select id="al-action" name="action">
                        <option value="">Any action</option>
                        @foreach ($actions as $a)<option value="{{ $a }}" @selected($filters['action'] === $a)>{{ $a }}</option>@endforeach
                    </select>
                </div>
                <div class="al-field {{ $errors->has('date_from') ? 'is-invalid' : '' }}">
                    <label for="al-from">From</label>
                    <input id="al-from" type="date" name="date_from" value="{{ $filters['date_from'] }}">
                </div>
                <div class="al-field {{ $errors->has('date_to') ? 'is-invalid' : '' }}">
                    <label for="al-to">To</label>
                    <input id="al-to" type="date" name="date_to" value="{{ $filters['date_to'] }}">
                </div>
                <div class="al-btns">
                    <button type="submit" class="al-apply"><i class="bx bx-filter-alt"></i>Apply</button>
                    @if ($hasFilters)<a class="al-clear" href="{{ route('activity-logs.index') }}"><i class="bx bx-x"></i>Clear</a>@endif
                </div>
                @if ($errors->any())
                    <ul class="al-errors" role="alert">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
                @endif
            </form>

            {{-- ============ RESULT TABS ============ --}}
            <div class="ml-bar">
                <nav class="ml-tabs" aria-label="Filter by result">
                    @foreach ($tabs as [$key, $label, $n])
                        <a href="{{ $tabUrl($key) }}" class="ml-tab {{ $filters['status'] === $key ? 'is-on' : '' }}" @if ($filters['status'] === $key) aria-current="page" @endif>{{ $label }} <span class="n">{{ number_format($n) }}</span></a>
                    @endforeach
                </nav>
            </div>

            {{-- ============ TABLE ============ --}}
            <section class="ml-card">
                <div class="ml-card-head">
                    <b>Recorded events</b>
                    <span class="al-tools">
                        <span>
                            {{ number_format($logs->total()) }} {{ \Illuminate\Support\Str::plural('event', $logs->total()) }}
                            @if ($filters['q'] !== '') matching <mark>{{ $filters['q'] }}</mark>@endif
                        </span>
                        @if ($logs->count())
                            <button type="button" class="al-link" id="al-toggle-all" data-open="0"><i class="bx bx-expand-vertical"></i><span>Expand all</span></button>
                        @endif
                    </span>
                </div>

                <div class="ml-scroll">
                    <table class="ml-table" id="al-table">
                        <thead>
                            <tr>
                                <th style="width:1%"><span class="visually-hidden">Details</span></th>
                                <th>When</th>
                                <th>Officer</th>
                                <th>Action</th>
                                <th>What happened</th>
                                <th>Result</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($logs as $log)
                                @php
                                    $changes = $log->changeRows();
                                    $hasMore = $changes || $log->user_agent || $log->ip_address || $log->target_type;
                                    $failed = $log->is_failure;
                                @endphp
                                <tr class="{{ $failed ? 'is-fail' : '' }}">
                                    <td>
                                        @if ($hasMore)
                                            <button type="button" class="al-toggle" aria-expanded="false" aria-controls="log-{{ $log->id }}" aria-label="Show details"><i class="bx bx-chevron-down"></i></button>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="al-time"><b>{{ $log->created_at->format('d M Y') }}</b><small>{{ $log->created_at->format('H:i:s') }}</small></div>
                                    </td>
                                    <td>
                                        <div class="al-who">
                                            <span class="al-av {{ $log->user ? '' : 'is-system' }}" aria-hidden="true">{{ $log->officer_initials }}</span>
                                            <div>
                                                <span class="ml-name">{{ $log->officer_name }}</span>
                                                <span class="ml-sub">{{ $log->user_role ?: '—' }}</span>
                                            </div>
                                        </div>
                                    </td>
                                    <td><span class="al-action" title="{{ $log->action }}">{{ $log->action }}</span></td>
                                    <td class="al-desc">{{ $log->description ?: '—' }}</td>
                                    <td><span class="ml-pill {{ $failed ? 's-rejected' : 's-done' }}">{{ $failed ? 'Failed' : 'Success' }}</span></td>
                                </tr>
                                @if ($hasMore)
                                    <tr class="al-detail" id="log-{{ $log->id }}" hidden>
                                        <td colspan="6">
                                            <dl class="al-kv">
                                                @if ($log->target_type)<div><dt>Target</dt><dd>{{ $log->target_type }}@if ($log->target_id) <span class="al-mono">#{{ $log->target_id }}</span>@endif</dd></div>@endif
                                                @if ($log->ip_address)<div><dt>IP address</dt><dd class="al-mono">{{ $log->ip_address }}</dd></div>@endif
                                                <div><dt>Recorded</dt><dd>{{ $log->created_at->format('d M Y, H:i:s') }}</dd></div>
                                                <div><dt>Event no.</dt><dd class="al-mono">{{ $log->id }}</dd></div>
                                            </dl>
                                            @if ($changes)
                                                <table class="al-diff">
                                                    <thead><tr><th>Field</th><th>Before</th><th>After</th></tr></thead>
                                                    <tbody>
                                                        @foreach ($changes as $c)
                                                            <tr><td>{{ $c['field'] }}</td><td>{{ $c['before'] }}</td><td>{{ $c['after'] }}</td></tr>
                                                        @endforeach
                                                    </tbody>
                                                </table>
                                            @endif
                                            @if ($log->user_agent)<p class="al-ua">{{ $log->user_agent }}</p>@endif
                                        </td>
                                    </tr>
                                @endif
                            @empty
                                <tr>
                                    <td colspan="6" style="padding:0">
                                        <div class="ml-empty">
                                            <span class="ml-empty-ico"><i class="bx {{ $hasFilters ? 'bx-search-alt' : 'bx-history' }}"></i></span>
                                            <h5>{{ $hasFilters ? 'No activity matches these filters' : 'No activity yet' }}</h5>
                                            <p>{{ $hasFilters ? 'Widen the date range, pick another action or clear the search.' : 'Events will appear here as officers use the system.' }}</p>
                                            @if ($hasFilters)<a class="ml-btn" href="{{ route('activity-logs.index') }}"><i class="bx bx-x"></i>Clear filters</a>@endif
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if ($logs->total() > 0)
                    <div class="ml-foot">
                        <small>Showing {{ number_format($logs->firstItem()) }}&ndash;{{ number_format($logs->lastItem()) }} of {{ number_format($logs->total()) }}. CSV export includes up to 5,000 matching events.</small>
                        @if ($logs->hasPages()){{ $logs->links('pagination::bootstrap-5') }}@endif
                    </div>
                @endif
            </section>
        </div>
    </div>

    <script src="{{ asset('js/umsc-activity-logs.js') }}?v={{ $v('js/umsc-activity-logs.js') }}" defer></script>
@endsection
