@extends('layouts.app')

{{--
    One report page for every service (nikah, divorce, inheritance, guardianship, convert), driven by ReportDefinitions.
    Same banner, tabs and table card as the application lists (umsc-module-list.css + umsc-reports.css).
    $filters = status|q|district|date_from|date_to|sort|per_page   $statusCounts = [status => n] ignoring the status filter
    $trend = last six months   $switcher = reports the officer may open   $exportQuery = query string for the export links
--}}
@section('content')
    @php
        $v = fn (string $f) => @filemtime(public_path($f));
        $hasFilters = $filters['status'] !== '' || $filters['q'] !== '' || $filters['district'] !== '' || $filters['date_from'] !== '' || $filters['date_to'] !== '';
        $allCount = array_sum($statusCounts);
        $base = fn (array $extra = []) => route('reports.index', array_merge(
            array_filter(\Illuminate\Support\Arr::except($filters, ['per_page', 'sort', 'status']) + ['sort' => $filters['sort'] === 'oldest' ? 'oldest' : null, 'per_page' => $filters['per_page'] !== 15 ? $filters['per_page'] : null], fn ($x) => $x !== null && $x !== ''),
            ['module' => $module],
            $extra
        ));
        $tone = function (string $status): string {
            return match (strtolower($status)) {
                'submitted', 'pending' => 'submitted',
                'approved', 'accomplished', 'active' => 'approved',
                'rejected' => 'rejected',
                default => 'other',
            };
        };
        $pill = ['submitted' => 's-pending', 'approved' => 's-done', 'rejected' => 's-rejected', 'other' => 's-other'];
        $max = max(1, max($trend));
        $lastMonth = array_key_last($trend);
        $matching = number_format($totalCount) . ' ' . \Illuminate\Support\Str::plural('record', $totalCount);
    @endphp

    <link rel="stylesheet" href="{{ asset('css/umsc-module-list.css') }}?v={{ $v('css/umsc-module-list.css') }}">
    <link rel="stylesheet" href="{{ asset('css/umsc-reports.css') }}?v={{ $v('css/umsc-reports.css') }}">

    <div class="container-xxl flex-grow-1 container-p-y">
        <div class="ml rp" style="--mod: {{ $meta['color'] }}">

            {{-- ============ HERO ============ --}}
            <section class="ml-hero" aria-label="{{ $definition['title'] }}">
                <div class="ml-hero-grid">
                    <div>
                        <nav class="ml-crumbs" aria-label="Breadcrumb">
                            <a href="{{ route('user.dashboard') }}">Dashboard</a><i class="bx bx-chevron-right"></i>
                            <a href="{{ route('reports.hub') }}">Reports</a><i class="bx bx-chevron-right"></i>
                            <span>{{ $moduleLabel }}</span>
                        </nav>
                        <h1 class="ml-title"><i class="bx {{ $meta['icon'] }} ml-title-ico" aria-hidden="true"></i>{{ $definition['title'] }}</h1>
                        <p class="ml-lede">
                            Filter the records below, then export exactly what you see. Exports carry the same filters, your jurisdiction,
                            and are recorded in the activity log.
                        </p>
                        <div class="ml-hero-actions">
                            <a id="exportPdfBtn" data-export class="ml-btn ml-btn--gold" href="{{ url('reports/' . $module . '/export/pdf') }}{{ $exportQuery ? '?' . $exportQuery : '' }}"><i class="bx bxs-file-pdf"></i>PDF report</a>
                            <a id="exportXlsxBtn" data-export class="ml-btn" href="{{ url('reports/' . $module . '/export/xlsx') }}{{ $exportQuery ? '?' . $exportQuery : '' }}"><i class="bx bxs-file-export"></i>Excel</a>
                            <a id="exportCsvBtn" data-export class="ml-btn" href="{{ url('reports/' . $module . '/export/csv') }}{{ $exportQuery ? '?' . $exportQuery : '' }}"><i class="bx bx-spreadsheet"></i>CSV</a>
                            <a href="{{ url($meta['dashboard']) }}" class="ml-btn"><i class="bx bx-arrow-back rtl-flip"></i>{{ $moduleLabel }} dashboard</a>
                        </div>
                    </div>

                    <div class="ml-stats">
                        <div class="ml-stat is-on">
                            <i class="bx bx-filter-alt ml-stat-ico t-all"></i>
                            <div><b>{{ number_format($totalCount) }}</b><span>{{ $hasFilters ? 'Matching filters' : 'Total records' }}</span></div>
                        </div>
                        <div class="ml-stat">
                            <i class="bx bx-layer ml-stat-ico t-all"></i>
                            <div><b>{{ number_format($allCount) }}</b><span>{{ $hasFilters ? 'In range, any status' : 'All statuses' }}</span></div>
                        </div>
                        @php $awaiting = ($statusCounts['submitted'] ?? 0) + ($statusCounts['pending'] ?? 0); @endphp
                        <div class="ml-stat">
                            <i class="bx bx-time-five ml-stat-ico t-amber"></i>
                            <div><b>{{ number_format($awaiting) }}</b><span>Awaiting a decision</span></div>
                        </div>
                        <div class="ml-stat">
                            <i class="bx bx-calendar-plus ml-stat-ico t-green"></i>
                            <div><b>{{ number_format((int) end($trend)) }}</b><span>Received this month</span></div>
                        </div>
                    </div>
                </div>
            </section>

            {{-- ============ REPORT SWITCH ============ --}}
            @if (count($switcher) > 1)
                <div class="ml-bar">
                    <nav class="ml-tabs" aria-label="Choose a report">
                        @foreach ($switcher as $t)
                            <a href="{{ route('reports.index', $t['slug']) }}" class="ml-tab {{ $t['slug'] === $module ? 'is-on' : '' }}" @if ($t['slug'] === $module) aria-current="page" @endif>
                                <i class="bx {{ $t['icon'] }}"></i>{{ $t['label'] }}
                            </a>
                        @endforeach
                    </nav>
                </div>
            @endif

            {{-- ============ FILTERS ============ --}}
            <section class="rp-panel rp-filters" aria-label="Filters">
                <form id="filterForm" method="GET" action="{{ route('reports.index', $module) }}" role="search">
                    @if ($filters['status'] !== '')<input type="hidden" name="status" value="{{ $filters['status'] }}">@endif

                    <div class="rp-field {{ $errors->has('q') ? 'is-invalid' : '' }}">
                        <label for="rp-q">Search</label>
                        <input id="rp-q" type="search" name="q" value="{{ $filters['q'] }}" maxlength="80" autocomplete="off" placeholder="Application ID or name">
                    </div>
                    <div class="rp-field">
                        <label for="rp-district">District</label>
                        <select id="rp-district" name="district">
                            <option value="">All districts</option>
                            @foreach ($districts as $d)<option value="{{ $d }}" @selected($filters['district'] === $d)>{{ $d }}</option>@endforeach
                        </select>
                    </div>
                    <div class="rp-field {{ $errors->has('date_from') ? 'is-invalid' : '' }}">
                        <label for="rp-from">From</label>
                        <input id="rp-from" type="date" name="date_from" value="{{ $filters['date_from'] }}">
                    </div>
                    <div class="rp-field {{ $errors->has('date_to') ? 'is-invalid' : '' }}">
                        <label for="rp-to">To</label>
                        <input id="rp-to" type="date" name="date_to" value="{{ $filters['date_to'] }}">
                    </div>
                    <div class="rp-actions">
                        <button type="submit" class="rp-apply"><i class="bx bx-filter-alt"></i>Apply</button>
                        @if ($hasFilters)<a class="rp-clear" href="{{ route('reports.index', $module) }}"><i class="bx bx-x"></i>Clear</a>@endif
                    </div>
                </form>

                <div class="rp-ranges">
                    <span>Quick range:</span>
                    <button type="button" class="rp-range" data-range="7d">Last 7 days</button>
                    <button type="button" class="rp-range" data-range="30d">Last 30 days</button>
                    <button type="button" class="rp-range" data-range="month">This month</button>
                    <button type="button" class="rp-range" data-range="year">This year</button>
                </div>

                @if ($errors->any())
                    <ul class="rp-errors" role="alert">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
                @endif
            </section>

            {{-- ============ INSIGHTS ============ --}}
            <div class="rp-insights">
                <section class="rp-panel" aria-label="Applications per month">
                    <h3>Applications per month <small>last six months{{ $filters['status'] || $filters['q'] || $filters['district'] ? ', same filters' : '' }}</small></h3>
                    <div class="rp-bars" role="img" aria-label="Applications per month">
                        @foreach ($trend as $ym => $n)
                            <div class="rp-bar {{ $ym === $lastMonth ? 'is-now' : '' }}" title="{{ \Illuminate\Support\Carbon::createFromFormat('Y-m', $ym)->format('F Y') }}: {{ number_format($n) }}">
                                <i style="height: {{ max(4, round($n / $max * 100)) }}%"></i>
                                <span>{{ \Illuminate\Support\Carbon::createFromFormat('Y-m', $ym)->format('M') }}</span>
                            </div>
                        @endforeach
                    </div>
                </section>

                <section class="rp-panel" aria-label="Status breakdown">
                    <h3>Status breakdown <small>{{ number_format($allCount) }} {{ \Illuminate\Support\Str::plural('record', $allCount) }}</small></h3>
                    @if ($allCount > 0)
                        <div class="rp-split" role="img" aria-label="Share of records by status">
                            @foreach ($statusCounts as $status => $n)
                                <i class="t-{{ $tone((string) $status) }}" style="width: {{ $n / $allCount * 100 }}%; background: var(--c)" title="{{ $definition['statusOptions'][$status] ?? ucfirst((string) $status) }}: {{ number_format($n) }}"></i>
                            @endforeach
                        </div>
                        <ul class="rp-legend">
                            @foreach ($statusCounts as $status => $n)
                                <li class="t-{{ $tone((string) $status) }}">
                                    {{ $definition['statusOptions'][$status] ?? ucfirst((string) $status) }}
                                    <b>{{ number_format($n) }} <small>({{ round($n / $allCount * 100) }}%)</small></b>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p class="rp-note mb-0">Nothing to break down for these filters.</p>
                    @endif
                </section>
            </div>

            {{-- ============ STATUS TABS ============ --}}
            <div class="ml-bar">
                <nav class="ml-tabs" aria-label="Filter by status">
                    <a href="{{ $base() }}" class="ml-tab {{ $filters['status'] === '' ? 'is-on' : '' }}" @if ($filters['status'] === '') aria-current="page" @endif>All <span class="n">{{ number_format($allCount) }}</span></a>
                    @foreach ($definition['statusOptions'] as $value => $label)
                        <a href="{{ $base(['status' => $value]) }}" class="ml-tab {{ $filters['status'] === $value ? 'is-on' : '' }}" @if ($filters['status'] === $value) aria-current="page" @endif>{{ $label }} <span class="n">{{ number_format($statusCounts[$value] ?? 0) }}</span></a>
                    @endforeach
                </nav>
            </div>

            {{-- ============ TABLE ============ --}}
            <section class="ml-card">
                <div class="ml-card-head">
                    <b>{{ $definition['title'] }}</b>
                    <span class="d-inline-flex flex-wrap align-items-center gap-3">
                        <span>{{ $matching }}@if ($filters['q'] !== '') matching <mark>{{ $filters['q'] }}</mark>@endif</span>
                        <label class="rp-perpage mb-0">Sort
                            <select name="sort" form="filterForm" aria-label="Sort order">
                                <option value="newest" @selected($filters['sort'] === 'newest')>Newest first</option>
                                <option value="oldest" @selected($filters['sort'] === 'oldest')>Oldest first</option>
                            </select>
                        </label>
                        <label class="rp-perpage mb-0">Rows
                            <select name="per_page" form="filterForm" aria-label="Rows per page">
                                @foreach (\App\Http\Requests\ReportFilterRequest::PER_PAGE_OPTIONS as $n)<option value="{{ $n }}" @selected($filters['per_page'] === $n)>{{ $n }}</option>@endforeach
                            </select>
                        </label>
                    </span>
                </div>

                <div class="ml-scroll">
                    <table class="ml-table">
                        <thead>
                            <tr>@foreach ($definition['columns'] as $col)<th>{{ $col['label'] }}</th>@endforeach</tr>
                        </thead>
                        <tbody>
                            @forelse ($rows as $row)
                                <tr>
                                    @foreach ($definition['columns'] as $col)
                                        @php $val = $row[$col['key']] ?? '-'; @endphp
                                        <td>
                                            @if ($col['key'] === 'status' && $val !== '-' && $val !== '')
                                                <span class="ml-pill {{ $pill[$tone((string) $val)] }}">{{ $val }}</span>
                                            @elseif ($col['key'] === 'application_id')
                                                <span class="rp-id">{{ $val }}</span>
                                            @elseif ($col['key'] === 'estate_value')
                                                <span class="rp-num d-block">{{ $val }}</span>
                                            @else
                                                {{ $val !== '' ? $val : '-' }}
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ count($definition['columns']) }}" style="padding:0">
                                        <div class="ml-empty">
                                            <span class="ml-empty-ico"><i class="bx {{ $hasFilters ? 'bx-search-alt' : 'bx-folder-open' }}"></i></span>
                                            <h5>{{ $hasFilters ? 'No records match these filters' : 'No ' . strtolower($moduleLabel) . ' records yet' }}</h5>
                                            <p>{{ $hasFilters ? 'Widen the date range, pick another district or clear the search.' : 'Records you are permitted to see will appear here as applications are received.' }}</p>
                                            @if ($hasFilters)<a class="ml-btn" href="{{ route('reports.index', $module) }}"><i class="bx bx-x"></i>Clear filters</a>@endif
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if ($records->total() > 0)
                    <div class="ml-foot">
                        <small>Showing {{ number_format($records->firstItem()) }}&ndash;{{ number_format($records->lastItem()) }} of {{ number_format($records->total()) }}. Exports include every matching record (up to 3,000 per file).</small>
                        @if ($records->hasPages()){{ $records->links('pagination::bootstrap-5') }}@endif
                    </div>
                @endif
            </section>
        </div>
    </div>

    <script src="{{ asset('js/umsc-reports.js') }}?v={{ $v('js/umsc-reports.js') }}" defer></script>
@endsection
