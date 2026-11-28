@extends('layouts.app')

{{--
    Nikah Registry dashboard.
    A bespoke layout (green & gold, "registration journey" + decision desk) so it is instantly
    different from the main /users/dashboard. Data still comes from ModuleDashboardData::build('nikah'),
    so every number is role-scoped exactly as before. Other services keep layouts.views.module-dashboard.
--}}
@section('content')
    @php
        $d = $dash;
        $v = fn (string $f) => @filemtime(public_path($f));
        $k = collect($d['kpis'])->keyBy('key');

        $charts = $d['charts'];

        // Groom's district is not shown on this dashboard.
        $insights = [];
        foreach ($d['insights'] as $panel) {
            if (stripos($panel['title'], 'district') !== false) { unset($charts[$panel['id']]); continue; }
            $insights[] = $panel;
        }

        $status = $charts['status']['values'] ?? [0, 0, 0, 0];
        $cohort = max(1, array_sum($status));
        $done = (int) ($k['done']['value'] ?? 0);
        $rejected = (int) ($k['rejected']['value'] ?? 0);
        $stages = [
            ['label' => 'Registered', 'value' => (int) $d['total'], 'icon' => 'bx-edit-alt', 'tone' => 'teal', 'note' => 'Records in this view', 'url' => $d['links']['all']],
            ['label' => 'Awaiting decision', 'value' => (int) $d['waiting'], 'icon' => 'bx-time-five', 'tone' => 'amber', 'note' => $d['overdue'] ? $d['overdue'] . ' overdue' : 'Nothing overdue', 'url' => $d['links']['pending']],
            ['label' => 'Approved', 'value' => $done, 'icon' => 'bx-badge-check', 'tone' => 'green', 'note' => $d['completion'] === null ? 'No records yet' : $d['completion'] . '% completion', 'url' => $k['done']['url'] ?? $d['links']['all']],
            ['label' => 'Rejected', 'value' => $rejected, 'icon' => 'bx-x-circle', 'tone' => 'red', 'note' => $d['approval'] === null ? 'No decisions yet' : (100 - $d['approval']) . '% of decisions', 'url' => $k['rejected']['url'] ?? $d['links']['all']],
        ];
        $mix = [
            ['Awaiting', $status[0] ?? 0, '#E0A526'],
            ['Approved', $status[1] ?? 0, '#136a3b'],
            ['Rejected', $status[2] ?? 0, '#D64545'],
            ['In progress', $status[3] ?? 0, '#94A3B8'],
        ];
        $initials = function (string $title) {
            $parts = array_map('trim', explode('&', $title));
            return mb_strtoupper(mb_substr($parts[0] ?? '', 0, 1) . mb_substr($parts[1] ?? '', 0, 1));
        };
        $delta = $k['month']['delta'] ?? null;
    @endphp

    <link rel="stylesheet" href="{{ asset('css/umsc-dashboard.css') }}?v={{ $v('css/umsc-dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('css/umsc-nikah-dashboard.css') }}?v={{ $v('css/umsc-nikah-dashboard.css') }}">

    <div class="container-xxl flex-grow-1 container-p-y">
        <div class="ud nk" id="md" data-apex="{{ asset('js/vendor/apexcharts.min.js') }}">

            {{-- ============ HERO ============ --}}
            <section class="nk-hero" aria-label="Nikah registry">
                <svg class="nk-hero__rings" viewBox="0 0 320 200" aria-hidden="true" focusable="false">
                    <circle cx="125" cy="100" r="78" /><circle cx="195" cy="100" r="78" />
                    <circle class="thin" cx="125" cy="100" r="64" /><circle class="thin" cx="195" cy="100" r="64" />
                </svg>

                <div class="nk-hero__main">
                    <div class="nk-eyebrow"><i class="bx bxs-heart" aria-hidden="true"></i><span>Directorate of Sharia <em>·</em> Marriage Registry</span></div>
                    <h1 class="nk-title">Nikah Registry</h1>
                    <p class="nk-lede">{{ $d['lede'] }}</p>
                    <div class="nk-date" id="md-date">&nbsp;</div>
                    <div class="nk-chips">
                        <span><i class="bx bx-id-card" aria-hidden="true"></i>{{ $d['who']['role'] }}</span>
                        <span><i class="bx bx-shield-quarter" aria-hidden="true"></i>{{ $d['who']['scope'] }}</span>
                    </div>
                </div>

                <div class="nk-hero__side">
                    <div class="nk-period" role="group" aria-label="Period">
                        @foreach ($d['periods'] as $key => $text)
                            <a href="{{ request()->fullUrlWithQuery(['period' => $key]) }}" class="{{ $d['period'] === (string) $key ? 'is-on' : '' }}" @if ($d['period'] === (string) $key) aria-current="true" @endif>{{ $text }}</a>
                        @endforeach
                    </div>
                    <div class="nk-actions">
                        <a href="{{ $d['links']['create'] }}" class="nk-btn nk-btn--gold"><i class="bx bx-plus" aria-hidden="true"></i>New registration</a>
                        <a href="{{ $d['links']['all'] }}" class="nk-btn"><i class="bx bx-list-ul" aria-hidden="true"></i>All records</a>
                        <a href="{{ $d['links']['reports'] }}" class="nk-btn"><i class="bx bx-bar-chart-alt-2" aria-hidden="true"></i>Reports</a>
                        <a href="{{ request()->fullUrl() }}" class="nk-btn nk-btn--icon" title="Refresh" aria-label="Refresh"><i class="bx bx-refresh" aria-hidden="true"></i></a>
                        <button type="button" class="nk-btn nk-btn--icon" id="md-print" title="Print" aria-label="Print"><i class="bx bx-printer" aria-hidden="true"></i></button>
                    </div>
                </div>
            </section>

            {{-- ============ REGISTRATION JOURNEY ============ --}}
            <section class="nk-journey" aria-label="Registration journey">
                <ol class="nk-steps">
                    @foreach ($stages as $i => $s)
                        <li class="nk-step t-{{ $s['tone'] }}" style="--i: {{ $i }}">
                            <a href="{{ $s['url'] }}">
                                <span class="nk-step__ico"><i class="bx {{ $s['icon'] }}" aria-hidden="true"></i></span>
                                <span class="nk-step__body">
                                    <span class="nk-step__label">{{ $s['label'] }}</span>
                                    <b class="nk-step__num"><span class="count" data-to="{{ $s['value'] }}" data-decimals="0">{{ number_format($s['value']) }}</span></b>
                                    <span class="nk-step__note">{{ $s['note'] }}</span>
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ol>
                <div class="nk-mix" aria-label="Outcome mix">
                    <div class="nk-mix__bar" role="img" aria-label="Share of records by status">
                        @foreach ($mix as $m)
                            @if ($m[1] > 0)<i style="flex: {{ $m[1] }}; background: {{ $m[2] }}" title="{{ $m[0] }}: {{ number_format($m[1]) }}"></i>@endif
                        @endforeach
                        @if (array_sum($status) === 0)<i style="flex: 1; background: #e4eae6"></i>@endif
                    </div>
                    <ul class="nk-mix__legend">
                        @foreach ($mix as $m)
                            <li><i style="background: {{ $m[2] }}"></i>{{ $m[0] }} <b>{{ number_format($m[1]) }}</b><small>{{ round($m[1] / $cohort * 100) }}%</small></li>
                        @endforeach
                    </ul>
                </div>
            </section>

            @include('components.ui.action-required', ['only' => 'nikah'])

            {{-- ============ FIGURES RIBBON ============ --}}
            <section class="nk-ribbon" aria-label="Key figures">
                <div>
                    <span class="nk-ribbon__lb"><i class="bx bx-calendar-plus" aria-hidden="true"></i>New this month</span>
                    <b class="nk-ribbon__v"><span class="count" data-to="{{ $k['month']['value'] ?? 0 }}" data-decimals="0">{{ number_format($k['month']['value'] ?? 0) }}</span>
                        @if ($delta)<em class="nk-delta {{ $delta['direction'] }}"><i class="bx {{ $delta['direction'] === 'up' ? 'bx-up-arrow-alt' : ($delta['direction'] === 'down' ? 'bx-down-arrow-alt' : 'bx-minus') }}" aria-hidden="true"></i>{{ $delta['percent'] === null ? 'New' : $delta['percent'] . '%' }}</em>@endif</b>
                    <span class="nk-ribbon__sb">{{ $k['month']['sub'] ?? '' }}</span>
                </div>
                <div>
                    <span class="nk-ribbon__lb"><i class="bx bx-timer" aria-hidden="true"></i>Avg. processing time</span>
                    @php($ta = $k['turnaround'] ?? null)
                    <b class="nk-ribbon__v">@if ($ta && $ta['value'] !== null)<span class="count" data-to="{{ $ta['value'] }}" data-decimals="1">{{ number_format($ta['value'], 1) }}</span><small>{{ $ta['suffix'] }}</small>@else — @endif</b>
                    <span class="nk-ribbon__sb">{{ $ta['sub'] ?? '' }}</span>
                </div>
                <div>
                    <span class="nk-ribbon__lb"><i class="bx bx-trending-up" aria-hidden="true"></i>Approval rate</span>
                    <b class="nk-ribbon__v">@if ($d['approval'] !== null)<span class="count" data-to="{{ $d['approval'] }}" data-decimals="0">{{ $d['approval'] }}</span><small>%</small>@else — @endif</b>
                    <span class="nk-ribbon__sb">Of decided records</span>
                </div>
                <div>
                    <span class="nk-ribbon__lb"><i class="bx bx-hourglass" aria-hidden="true"></i>Longest wait</span>
                    <b class="nk-ribbon__v">@if ($d['oldest'] !== null)<span class="count" data-to="{{ $d['oldest'] }}" data-decimals="0">{{ $d['oldest'] }}</span><small>{{ $d['oldest'] == 1 ? 'day' : 'days' }}</small>@else — @endif</b>
                    <span class="nk-ribbon__sb">{{ $d['waiting'] ? 'In the queue right now' : 'Queue is empty' }}</span>
                </div>
            </section>

            <div class="nk-layout">
                {{-- ================= MAIN COLUMN ================= --}}
                <div class="nk-col">
                    <article class="nk-card">
                        <header class="nk-card__head">
                            <div><h2>Registration activity</h2><p>New records and completed decisions</p></div>
                            <div class="nk-tools">
                                <div class="nk-toggle" id="md-trange" role="group" aria-label="Time range">
                                    <button type="button" data-value="daily">30 days</button>
                                    <button type="button" data-value="monthly" class="is-on">12 months</button>
                                </div>
                                @include('admin.partials.chart-export', ['key' => 'trend'])
                            </div>
                        </header>
                        <div class="nk-card__body"><div class="ud-chart" data-chart="trend" data-label="Registration activity"></div></div>
                    </article>

                    @if (count($insights))
                        <h2 class="nk-heading"><span>Who is marrying, and where</span></h2>
                        <div class="nk-bento">
                            @foreach ($insights as $panel)
                                <article class="nk-card {{ ($panel['span'] >= 8 || stripos($panel['title'], 'imam') !== false) ? 'is-wide' : '' }}">
                                    <header class="nk-card__head"><div><h2>{{ $panel['title'] }}</h2>@if (!empty($panel['sub']))<p>{{ $panel['sub'] }}</p>@endif</div></header>
                                    <div class="nk-card__body"><div class="ud-chart" data-chart="{{ $panel['id'] }}" data-label="{{ $panel['title'] }}"></div></div>
                                </article>
                            @endforeach
                        </div>
                    @endif
                </div>

                {{-- ================= DECISION DESK (right rail) ================= --}}
                <aside class="nk-rail">
                    <article class="nk-desk {{ $d['overdue'] ? 'is-late' : '' }}">
                        <header>
                            <span class="nk-desk__lb">Decision desk</span>
                            <b class="nk-desk__num"><span class="count" data-to="{{ $d['waiting'] }}" data-decimals="0">{{ number_format($d['waiting']) }}</span></b>
                            <span class="nk-desk__sub">
                                @if ($d['overdue'] > 0){{ number_format($d['overdue']) }} waiting {{ \App\Services\ModuleDashboardData::OVERDUE_DAYS }}+ days
                                @elseif ($d['waiting'] > 0)record{{ $d['waiting'] === 1 ? '' : 's' }} waiting for your decision
                                @else You are all caught up @endif
                            </span>
                            @if ($d['waiting'] > 0)<a class="nk-desk__cta" href="{{ $d['links']['pending'] }}">Review queue <i class="bx bx-right-arrow-alt" aria-hidden="true"></i></a>@endif
                        </header>
                        @if (count($d['pending_rows']))
                            <ul class="nk-queue">
                                @foreach (array_slice($d['pending_rows'], 0, 5) as $row)
                                    <li>
                                        <div><a href="{{ $row['url'] }}">{{ $row['title'] }}</a><span>{{ $row['ref'] }}@if ($row['place']) · {{ $row['place'] }}@endif</span></div>
                                        <em class="nk-age {{ $row['age_tone'] }}">{{ $row['age'] }}</em>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </article>

                    @php($ga = $k['groom_age'] ?? null)
                    @php($ba = $k['bride_age'] ?? null)
                    <article class="nk-card nk-couple">
                        <header class="nk-card__head"><div><h2>The average couple</h2><p>Age at registration</p></div></header>
                        <div class="nk-couple__row">
                            <div class="is-groom"><i class="bx bx-male" aria-hidden="true"></i><b>{{ $ga && $ga['value'] !== null ? number_format($ga['value'], 1) : '—' }}</b><span>Groom, years</span></div>
                            <div class="nk-couple__heart"><i class="bx bxs-heart" aria-hidden="true"></i></div>
                            <div class="is-bride"><i class="bx bx-female" aria-hidden="true"></i><b>{{ $ba && $ba['value'] !== null ? number_format($ba['value'], 1) : '—' }}</b><span>Bride, years</span></div>
                        </div>
                    </article>

                    <article class="nk-card">
                        <header class="nk-card__head"><div><h2>Where records stand</h2><p>{{ $k['total']['sub'] ?? '' }}</p></div></header>
                        <div class="nk-card__body"><div class="ud-chart" data-chart="status" data-label="Where records stand"></div></div>
                    </article>

                    <article class="nk-card">
                        <header class="nk-card__head"><div><h2>How long records have waited</h2><p>Current queue, by age</p></div></header>
                        <div class="nk-card__body"><div class="ud-chart" data-chart="aging" data-label="How long records have waited"></div></div>
                    </article>

                    <article class="nk-card">
                        <header class="nk-card__head"><div><h2>Busiest days</h2><p>By weekday, last 12 weeks</p></div></header>
                        <div class="nk-card__body"><div class="ud-chart" data-chart="weekday" data-label="Busiest days"></div></div>
                    </article>
                </aside>
            </div>

            {{-- ============ LATEST REGISTRATIONS (full width) ============ --}}
            <section class="nk-wide" aria-label="Latest registrations">
                <h2 class="nk-heading"><span>Latest registrations</span><a href="{{ $d['links']['all'] }}">View all &rarr;</a></h2>
                <article class="nk-card nk-card--flush">
                    @if (count($d['recent_rows']))
                        <ul class="nk-feed">
                            @foreach ($d['recent_rows'] as $row)
                                <li>
                                    <span class="nk-avatar" aria-hidden="true">{{ $initials($row['title']) }}</span>
                                    <div class="nk-feed__tx">
                                        <a href="{{ $row['url'] }}">{{ $row['title'] }}</a>
                                        <span>{{ $row['meta'] }}</span>
                                    </div>
                                    <span class="nk-feed__place"><i class="bx bx-map" aria-hidden="true"></i>{{ $row['place'] !== '' ? $row['place'] : '—' }}</span>
                                    <time class="nk-feed__date">{{ $row['date'] }}</time>
                                    <span class="nk-feed__badge"><x-ui.status-badge :status="$row['status']" /></span>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <div class="ud-empty"><i class="bx bx-folder-open" aria-hidden="true"></i><div>No records yet. Registered nikah will appear here.</div></div>
                    @endif
                </article>
            </section>
        </div>
    </div>

    <script type="application/json" id="md-data">{!! json_encode(['charts' => $charts], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
    <script src="{{ asset('js/umsc-nikah-dashboard.js') }}?v={{ $v('js/umsc-nikah-dashboard.js') }}" defer></script>
@endsection
