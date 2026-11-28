{{--
    Shared service dashboard (Nikah, Divorce, Inheritance, Guardianship, Converts, Consultancy).
    Needs $dash = App\Services\ModuleDashboardData::build($module, request('period')).
    A module view can add its own section below the analytics with:
        @push('md-extra') ... @endpush      (before the @include)
    Uses the same .ud design system as the main dashboard.
--}}
@php
    $d = $dash;
    $v = fn (string $f) => @filemtime(public_path($f));
    $pct = $d['completion'] ?? 0;
@endphp

<link rel="stylesheet" href="{{ asset('css/umsc-dashboard.css') }}?v={{ $v('css/umsc-dashboard.css') }}">
<link rel="stylesheet" href="{{ asset('css/umsc-iteb-dashboard.css') }}?v={{ $v('css/umsc-iteb-dashboard.css') }}">
<link rel="stylesheet" href="{{ asset('css/umsc-module-dashboard.css') }}?v={{ $v('css/umsc-module-dashboard.css') }}">

<div class="ud ud-module" id="md" data-apex="{{ asset('js/vendor/apexcharts.min.js') }}" style="--mod: {{ $d['color'] }}">

    {{-- ============ MASTHEAD ============ --}}
    <section class="ud-mast" aria-label="{{ $d['label'] }}">
        <div>
            <div class="ud-date" id="md-date">&nbsp;</div>
            <h1 class="ud-title"><i class="bx {{ $d['icon'] }} md-title-ico" aria-hidden="true"></i>{{ $d['label'] }}</h1>
            <p class="ud-lede">{{ $d['lede'] }}</p>
            <div class="ud-who">
                <span><i class="bx bx-id-card" aria-hidden="true"></i>{{ $d['who']['role'] }}</span>
                <span><i class="bx bx-shield-quarter" aria-hidden="true"></i>{{ $d['who']['scope'] }}</span>
            </div>
        </div>
        <div class="ud-focus" aria-live="polite">
            <div class="{{ $d['waiting'] ? 'is-warn' : '' }}">
                <div class="fv">{{ number_format($d['waiting']) }}</div>
                <div class="fl">Awaiting decision</div>
            </div>
            <div class="{{ $d['overdue'] ? 'is-bad' : '' }}">
                <div class="fv">{{ number_format($d['overdue']) }}</div>
                <div class="fl">Overdue</div>
            </div>
            <div>
                <div class="ud-ring">
                    <svg viewBox="0 0 36 36" aria-hidden="true">
                        <circle class="bg" cx="18" cy="18" r="15.9155" />
                        <circle class="fg" cx="18" cy="18" r="15.9155" style="stroke-dasharray: {{ (int) $pct }} 100" />
                    </svg>
                    <b>{{ $d['completion'] === null ? '—' : $d['completion'] . '%' }}</b>
                </div>
                <div class="fl">{{ $d['kpis'][2]['label'] ?? 'Completed' }}</div>
            </div>
        </div>
    </section>

    {{-- ============ CONTROL STRIP ============ --}}
    <section class="ud-strip" aria-label="Dashboard controls">
        <div class="md-actions">
            <a href="{{ $d['links']['create'] }}" class="md-btn md-btn--primary"><i class="bx bx-plus" aria-hidden="true"></i>{{ $d['module'] === 'convert' ? 'Register convert' : 'New application' }}</a>
            <a href="{{ $d['links']['all'] }}" class="md-btn"><i class="bx bx-list-ul" aria-hidden="true"></i>All records</a>
            <a href="{{ $d['links']['reports'] }}" class="md-btn"><i class="bx bx-bar-chart-alt-2" aria-hidden="true"></i>Reports</a>
        </div>
        <div class="ud-tools">
            <div class="ud-range" role="group" aria-label="Period">
                @foreach ($d['periods'] as $key => $text)
                    <a href="{{ request()->fullUrlWithQuery(['period' => $key]) }}"
                        class="{{ $d['period'] === (string) $key ? 'is-on' : '' }}"
                        @if ($d['period'] === (string) $key) aria-current="true" @endif>{{ $text }}</a>
                @endforeach
            </div>
            <a href="{{ request()->fullUrl() }}" class="ud-icon-btn" title="Refresh" aria-label="Refresh"><i class="bx bx-refresh" aria-hidden="true"></i></a>
            <button type="button" class="ud-icon-btn" id="md-print" title="Print" aria-label="Print"><i class="bx bx-printer" aria-hidden="true"></i></button>
        </div>
    </section>

    <div class="ud-main">
        {{-- ============ NOTICE ============ --}}
        <section class="ud-notices" aria-label="Needs attention">
            @if ($d['overdue'] > 0)
                <a class="ud-notice t-red" href="{{ $d['links']['pending'] }}">
                    <span class="ic"><i class="bx bx-alarm-exclamation" aria-hidden="true"></i></span>
                    <span class="tx">{{ number_format($d['overdue']) }} record{{ $d['overdue'] === 1 ? ' has' : 's have' }} been waiting {{ \App\Services\ModuleDashboardData::OVERDUE_DAYS }}+ days for a decision.</span>
                    <span class="ud-go">Review &rarr;</span>
                </a>
            @elseif ($d['waiting'] > 0)
                <a class="ud-notice t-amber" href="{{ $d['links']['pending'] }}">
                    <span class="ic"><i class="bx bx-time-five" aria-hidden="true"></i></span>
                    <span class="tx">{{ number_format($d['waiting']) }} record{{ $d['waiting'] === 1 ? ' is' : 's are' }} waiting for action.</span>
                    <span class="ud-go">Review &rarr;</span>
                </a>
            @else
                <div class="ud-notice t-green">
                    <span class="ic"><i class="bx bx-check-circle" aria-hidden="true"></i></span>
                    <span class="tx">Everything is up to date. Nothing needs your attention right now.</span>
                </div>
            @endif
        </section>

        {{-- ============ ACTION REQUIRED ============ --}}
        @include('components.ui.action-required', ['only' => $d['module']])

        {{-- ============ KEY FIGURES ============ --}}
        <section class="ud-band" aria-label="Key figures">
            @foreach ($d['kpis'] as $i => $k)
                @php
                    $has = isset($k['value']) && $k['value'] !== null;
                    $dec = $k['decimals'] ?? 0;
                    $tag = !empty($k['url']) ? 'a' : 'div';
                @endphp
                <{{ $tag }} @if (!empty($k['url'])) href="{{ $k['url'] }}" @endif
                    class="ud-metric t-{{ $k['tone'] }}{{ !empty($k['pulse']) ? ' is-pulse' : '' }}" style="--i: {{ $i }}">
                    <div class="lb"><i class="bx {{ $k['icon'] }}" aria-hidden="true"></i><span>{{ $k['label'] }}</span></div>
                    <div class="vl">
                        <span class="num"><span class="count" data-to="{{ $has ? $k['value'] : '' }}" data-decimals="{{ $dec }}">{{ $has ? number_format($k['value'], $dec) : '—' }}</span>@if ($has && !empty($k['suffix']))<small>{{ $k['suffix'] }}</small>@endif</span>
                        @if (!empty($k['delta']))
                            <span class="delta {{ $k['delta']['direction'] }}" title="vs last month"><i class="bx {{ $k['delta']['direction'] === 'up' ? 'bx-up-arrow-alt' : ($k['delta']['direction'] === 'down' ? 'bx-down-arrow-alt' : 'bx-minus') }}" aria-hidden="true"></i>{{ $k['delta']['percent'] === null ? 'New' : $k['delta']['percent'] . '%' }}</span>
                        @endif
                    </div>
                    <div class="sb">{{ $k['sub'] ?? '' }}</div>
                    @if (isset($k['progress']) && $k['progress'] !== null)
                        <div class="meter"><i data-w="{{ $k['progress'] }}"></i></div>
                    @endif
                    @if (!empty($k['spark']) && array_sum($k['spark']) > 0)
                        <div class="spark" id="spark-{{ $k['key'] }}" data-tone="{{ $k['tone'] }}" data-spark="{{ json_encode($k['spark']) }}"></div>
                    @endif
                </{{ $tag }}>
            @endforeach
        </section>

        {{-- ============ REGISTRATIONS & STATUS ============ --}}
        <h2 class="ud-heading"><i class="bx bx-line-chart" aria-hidden="true"></i><span>Registrations &amp; status</span></h2>
        <div class="ud-grid">
            <div class="ud-panel ud-c8">
                <div class="ud-panel__head">
                    <div>
                        <h3 class="ud-panel__title">Registration activity</h3>
                        <p class="ud-panel__sub">New records and completed decisions</p>
                    </div>
                    <div class="ud-toggle" id="md-trange" role="group" aria-label="Time range">
                        <button type="button" data-value="daily">30 days</button>
                        <button type="button" data-value="monthly" class="is-on">12 months</button>
                    </div>
                </div>
                <div class="ud-panel__body"><div class="ud-chart" data-chart="trend" data-label="Registration activity"></div></div>
            </div>

            <div class="ud-panel ud-c4">
                <div class="ud-panel__head">
                    <div>
                        <h3 class="ud-panel__title">Where records stand</h3>
                        <p class="ud-panel__sub">{{ $d['kpis'][0]['sub'] }}</p>
                    </div>
                </div>
                <div class="ud-panel__body"><div class="ud-chart" data-chart="status" data-label="Where records stand"></div></div>
                <div class="ud-panel__foot">
                    <span>Completion <strong>{{ $d['completion'] === null ? '—' : $d['completion'] . '%' }}</strong></span>
                    <span>Approval rate <strong>{{ $d['approval'] === null ? '—' : $d['approval'] . '%' }}</strong></span>
                </div>
            </div>
        </div>

        {{-- ============ MODULE INSIGHTS ============ --}}
        @if (count($d['insights']))
            <h2 class="ud-heading"><i class="bx bx-pie-chart-alt-2" aria-hidden="true"></i><span>{{ $d['label'] }} insights</span></h2>
            <div class="ud-grid">
                @foreach ($d['insights'] as $panel)
                    <div class="ud-panel ud-c{{ $panel['span'] }}">
                        <div class="ud-panel__head">
                            <div>
                                <h3 class="ud-panel__title">{{ $panel['title'] }}</h3>
                                @if (!empty($panel['sub']))<p class="ud-panel__sub">{{ $panel['sub'] }}</p>@endif
                            </div>
                        </div>
                        <div class="ud-panel__body"><div class="ud-chart" data-chart="{{ $panel['id'] }}" data-label="{{ $panel['title'] }}"></div></div>
                    </div>
                @endforeach
            </div>
        @endif

        {{-- ============ WORK QUEUE ============ --}}
        <h2 class="ud-heading"><i class="bx bx-task" aria-hidden="true"></i><span>Work queue</span></h2>
        <div class="ud-grid">
            <div class="ud-panel ud-c7">
                <div class="ud-panel__head">
                    <div>
                        <h3 class="ud-panel__title">Waiting for your decision</h3>
                        <p class="ud-panel__sub">Oldest first</p>
                    </div>
                    @if ($d['waiting'] > count($d['pending_rows']))
                        <a class="ud-go" href="{{ $d['links']['pending'] }}">View all {{ number_format($d['waiting']) }} &rarr;</a>
                    @endif
                </div>
                <div class="ud-panel__body ud-scroll">
                    @if (count($d['pending_rows']))
                        <table class="ud-table">
                            <thead>
                                <tr><th>Reference</th><th>Record</th><th>Area</th><th>Waiting</th><th class="end"><span class="visually-hidden">Action</span></th></tr>
                            </thead>
                            <tbody>
                                @foreach ($d['pending_rows'] as $row)
                                    <tr>
                                        <td class="ud-mono">{{ $row['ref'] }}</td>
                                        <td><span class="ud-rec">{{ $row['title'] }}</span><span class="md-meta">{{ $row['meta'] }}</span></td>
                                        <td>{{ $row['place'] !== '' ? $row['place'] : '—' }}</td>
                                        <td><span class="ud-age {{ $row['age_tone'] }}">{{ $row['age'] }}</span></td>
                                        <td class="end"><a class="ud-go" href="{{ $row['url'] }}">Review &rarr;</a></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @else
                        <div class="ud-empty"><i class="bx bx-check-circle" aria-hidden="true"></i><div>You are all caught up. Nothing is waiting for your decision.</div></div>
                    @endif
                </div>
            </div>

            <div class="ud-panel ud-c5">
                <div class="ud-panel__head">
                    <div>
                        <h3 class="ud-panel__title">How long records have waited</h3>
                        <p class="ud-panel__sub">Current pending queue, by age</p>
                    </div>
                </div>
                <div class="ud-panel__body"><div class="ud-chart" data-chart="aging" data-label="How long records have waited"></div></div>
            </div>
        </div>

        {{-- ============ RECENT ============ --}}
        <h2 class="ud-heading"><i class="bx bx-pulse" aria-hidden="true"></i><span>Recent activity</span></h2>
        <div class="ud-grid">
            <div class="ud-panel ud-c5">
                <div class="ud-panel__head">
                    <div>
                        <h3 class="ud-panel__title">Busiest days</h3>
                        <p class="ud-panel__sub">New records by weekday, last 12 weeks</p>
                    </div>
                </div>
                <div class="ud-panel__body"><div class="ud-chart" data-chart="weekday" data-label="Busiest days"></div></div>
            </div>

            <div class="ud-panel ud-c7">
                <div class="ud-panel__head">
                    <div>
                        <h3 class="ud-panel__title">Latest registrations</h3>
                        <p class="ud-panel__sub">Newest records in your scope</p>
                    </div>
                    <a class="ud-go" href="{{ $d['links']['all'] }}">View all &rarr;</a>
                </div>
                <div class="ud-panel__body ud-scroll">
                    @if (count($d['recent_rows']))
                        <table class="ud-table">
                            <thead>
                                <tr><th>Reference</th><th>Record</th><th>Registered</th><th>Status</th></tr>
                            </thead>
                            <tbody>
                                @foreach ($d['recent_rows'] as $row)
                                    <tr>
                                        <td class="ud-mono">{{ $row['ref'] }}</td>
                                        <td><a class="ud-rec md-link" href="{{ $row['url'] }}">{{ $row['title'] }}</a><span class="md-meta">{{ $row['meta'] }}</span></td>
                                        <td class="md-nowrap">{{ $row['date'] }}</td>
                                        <td><x-ui.status-badge :status="$row['status']" /></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @else
                        <div class="ud-empty"><i class="bx bx-folder-open" aria-hidden="true"></i><div>No records yet. Registered {{ strtolower($d['label']) }} will appear here.</div></div>
                    @endif
                </div>
            </div>
        </div>

        {{-- Module-specific sections (full application tables, case cards, ...) --}}
        @stack('md-extra')
    </div>
</div>

<script type="application/json" id="md-data">{!! json_encode(['charts' => $d['charts']], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
<script src="{{ asset('js/umsc-module-dashboard.js') }}?v={{ $v('js/umsc-module-dashboard.js') }}" defer></script>
