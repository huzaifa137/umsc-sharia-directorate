{{--
    Registry dashboard shared by Nikah, Divorce and Inheritance.
    Needs $dash = App\Services\ModuleDashboardData::build($module, request('period')), so every number
    stays role-scoped exactly as before. One design, one accent per service:
        Nikah = green, Divorce = navy, Inheritance = teal (all with the system gold).

    Page order: hero -> registration journey -> action required -> figures ribbon
                -> 12-column grid (each row stretches to one height) -> latest records.

    A module view can add its own section under the latest records with:
        @push('rg-extra') ... @endpush      (before the @include)
    Other services keep layouts.views.module-dashboard.
--}}
@php
    $d = $dash;
    $m = $d['module'];
    $v = fn (string $f) => @filemtime(public_path($f));
    $k = collect($d['kpis'])->keyBy('key');

    $cfg = [
        'nikah' => [
            'accent' => '#136a3b', 'icon' => 'bxs-heart', 'title' => 'Nikah Registry',
            'eyebrow' => 'Directorate of Sharia', 'eyebrow2' => 'Marriage Registry',
            'first' => 'Registered', 'create' => 'New registration', 'feed' => 'Latest registrations',
            'activity' => 'Registration activity', 'activity_sub' => 'New records and completed decisions',
            'insights' => 'Who is marrying, and where', 'empty' => 'No records yet. Registered nikah will appear here.',
        ],
        'divorce' => [
            'accent' => '#27456b', 'icon' => 'bx-unlink', 'title' => 'Divorce Registry',
            'eyebrow' => 'Directorate of Sharia', 'eyebrow2' => 'Family Matters',
            'first' => 'Filed', 'create' => 'New application', 'feed' => 'Latest applications',
            'activity' => 'Case activity', 'activity_sub' => 'Applications filed and cases finalised',
            'insights' => 'How cases arise, and what follows', 'empty' => 'No applications yet. Filed divorce cases will appear here.',
        ],
        'inheritance' => [
            'accent' => '#0f6b73', 'icon' => 'bx-pie-chart-alt', 'title' => 'Inheritance Registry',
            'eyebrow' => 'Directorate of Sharia', 'eyebrow2' => 'Estates & Heirship',
            'first' => 'Filed', 'create' => 'New application', 'feed' => 'Latest applications',
            'activity' => 'Estate activity', 'activity_sub' => 'Estates filed and distributions completed',
            'insights' => 'The estates and their heirs', 'empty' => 'No applications yet. Filed estates will appear here.',
        ],
    ][$m];

    $charts = $d['charts'];

    // Nikah: the groom's district is not shown on this dashboard, and the age chart is paired with the queue-age chart.
    $insights = [];
    $agePanel = null;
    foreach ($d['insights'] as $panel) {
        if ($m === 'nikah' && stripos($panel['title'], 'district') !== false) { unset($charts[$panel['id']]); continue; }
        if ($m === 'nikah' && $panel['title'] === 'Age at registration') { $agePanel = $panel; continue; }
        $panel['cols'] = in_array((int) $panel['span'], [6, 8, 12], true) ? (int) $panel['span'] : 4;
        $insights[] = $panel;
    }

    $status = $charts['status']['values'] ?? [0, 0, 0, 0];
    $cohort = max(1, array_sum($status));
    $done = (int) ($k['done']['value'] ?? 0);
    $rejected = (int) ($k['rejected']['value'] ?? 0);
    $doneLabel = $k['done']['label'] ?? 'Completed';
    $stages = [
        ['label' => $cfg['first'], 'value' => (int) $d['total'], 'icon' => 'bx-edit-alt', 'tone' => 'teal', 'note' => 'Records in this view', 'url' => $d['links']['all']],
        ['label' => 'Awaiting decision', 'value' => (int) $d['waiting'], 'icon' => 'bx-time-five', 'tone' => 'amber', 'note' => $d['overdue'] ? $d['overdue'] . ' overdue' : 'Nothing overdue', 'url' => $d['links']['pending']],
        ['label' => $doneLabel, 'value' => $done, 'icon' => 'bx-badge-check', 'tone' => 'green', 'note' => $d['completion'] === null ? 'No records yet' : $d['completion'] . '% completion', 'url' => $k['done']['url'] ?? $d['links']['all']],
        ['label' => 'Rejected', 'value' => $rejected, 'icon' => 'bx-x-circle', 'tone' => 'red', 'note' => $d['approval'] === null ? 'No decisions yet' : (100 - $d['approval']) . '% of decisions', 'url' => $k['rejected']['url'] ?? $d['links']['all']],
    ];
    $mix = [
        ['Awaiting', $status[0] ?? 0, '#E0A526'],
        [$doneLabel, $status[1] ?? 0, '#136a3b'],
        ['Rejected', $status[2] ?? 0, '#D64545'],
        ['In progress', $status[3] ?? 0, '#94A3B8'],
    ];

    $initials = function (string $title) {
        $title = trim(preg_replace('/^Late\s+/i', '', $title));
        $parts = str_contains($title, '&') ? array_map('trim', explode('&', $title)) : preg_split('/\s+/', $title);

        return mb_strtoupper(mb_substr($parts[0] ?? '', 0, 1) . mb_substr($parts[1] ?? '', 0, 1));
    };

    // Four figures under the journey. The first two are the same everywhere; the last two fit the service.
    $month = $k['month'] ?? null;
    $ta = $k['turnaround'] ?? null;
    $cells = [
        ['lb' => 'New this month', 'icon' => 'bx-calendar-plus', 'value' => $month['value'] ?? 0, 'dec' => 0, 'suffix' => null, 'sub' => $month['sub'] ?? '', 'delta' => $month['delta'] ?? null],
        ['lb' => 'Avg. processing time', 'icon' => 'bx-timer', 'value' => $ta['value'] ?? null, 'dec' => 1, 'suffix' => $ta['suffix'] ?? null, 'sub' => $ta['sub'] ?? '', 'delta' => null],
    ];
    $longest = ['lb' => 'Longest wait', 'icon' => 'bx-hourglass', 'value' => $d['oldest'], 'dec' => 0, 'suffix' => $d['oldest'] == 1 ? 'day' : 'days', 'sub' => $d['waiting'] ? 'In the queue right now' : 'Queue is empty', 'delta' => null];
    if ($m === 'inheritance') {
        $es = $k['estate'] ?? null; $ea = $k['estate_avg'] ?? null;
        $cells[] = ['lb' => 'Total estate value', 'icon' => 'bx-wallet', 'value' => $es['value'] ?? null, 'dec' => $es['decimals'] ?? 0, 'suffix' => $es['suffix'] ?? null, 'sub' => $es['sub'] ?? '', 'delta' => null];
        $cells[] = ['lb' => 'Average estate', 'icon' => 'bx-line-chart', 'value' => $ea['value'] ?? null, 'dec' => $ea['decimals'] ?? 0, 'suffix' => $ea['suffix'] ?? null, 'sub' => $ea['sub'] ?? '', 'delta' => null];
    } elseif ($m === 'divorce') {
        $ch = $k['children'] ?? null;
        $cells[] = ['lb' => 'Children affected', 'icon' => 'bx-child', 'value' => $ch['value'] ?? 0, 'dec' => 0, 'suffix' => null, 'sub' => $ch['sub'] ?? '', 'delta' => null];
        $cells[] = $longest;
    } else {
        $cells[] = ['lb' => 'Approval rate', 'icon' => 'bx-trending-up', 'value' => $d['approval'], 'dec' => 0, 'suffix' => '%', 'sub' => 'Of decided records', 'delta' => null];
        $cells[] = $longest;
    }
@endphp

<link rel="stylesheet" href="{{ asset('css/umsc-dashboard.css') }}?v={{ $v('css/umsc-dashboard.css') }}">
<link rel="stylesheet" href="{{ asset('css/umsc-registry-dashboard.css') }}?v={{ $v('css/umsc-registry-dashboard.css') }}">

<div class="ud rg rg--{{ $m }}" id="md" data-apex="{{ asset('js/vendor/apexcharts.min.js') }}" data-accent="{{ $cfg['accent'] }}" data-prefix="{{ $m }}">

    {{-- ============ HERO ============ --}}
    <section class="rg-hero" aria-label="{{ $cfg['title'] }}">
        @if ($m === 'nikah')
            {{-- Nikah: two interlocking rings, the wedding motif --}}
            <svg class="rg-hero__art" viewBox="0 0 320 200" aria-hidden="true" focusable="false">
                <circle cx="125" cy="100" r="78" /><circle cx="195" cy="100" r="78" />
                <circle class="thin" cx="125" cy="100" r="64" /><circle class="thin" cx="195" cy="100" r="64" />
            </svg>
        @elseif ($m === 'divorce')
            {{-- Divorce: one ring parted into two halves with a dashed line between them --}}
            <svg class="rg-hero__art" viewBox="0 0 320 200" aria-hidden="true" focusable="false">
                <path d="M146 22A78 78 0 0 0 146 178" /><path d="M174 22A78 78 0 0 1 174 178" />
                <path class="thin" d="M146 36A64 64 0 0 0 146 164" /><path class="thin" d="M174 36A64 64 0 0 1 174 164" />
                <path class="thin dash" d="M160 10V190" />
            </svg>
        @else
            {{-- Inheritance: eight-pointed star (two squares) inside concentric rings, shares out equally --}}
            <svg class="rg-hero__art" viewBox="0 0 320 200" aria-hidden="true" focusable="false">
                <path d="M112 52h96v96h-96z" /><path d="M160 32.1L227.9 100 160 167.9 92.1 100z" />
                <circle class="thin" cx="160" cy="100" r="80" /><circle class="thin" cx="160" cy="100" r="30" />
                <path class="thin" d="M112 100h96M160 52v96" />
            </svg>
        @endif

        <div class="rg-hero__main">
            <div class="rg-eyebrow"><i class="bx {{ $cfg['icon'] }}" aria-hidden="true"></i><span>{{ $cfg['eyebrow'] }} <em>·</em> {{ $cfg['eyebrow2'] }}</span></div>
            <h1 class="rg-title">{{ $cfg['title'] }}</h1>
            <p class="rg-lede">{{ $d['lede'] }}</p>
            <div class="rg-date" id="md-date">&nbsp;</div>
            <div class="rg-chips">
                <span><i class="bx bx-id-card" aria-hidden="true"></i>{{ $d['who']['role'] }}</span>
                <span><i class="bx bx-shield-quarter" aria-hidden="true"></i>{{ $d['who']['scope'] }}</span>
            </div>
        </div>

        <div class="rg-hero__side">
            <div class="rg-period" role="group" aria-label="Period">
                @foreach ($d['periods'] as $key => $text)
                    <a href="{{ request()->fullUrlWithQuery(['period' => $key]) }}" class="{{ $d['period'] === (string) $key ? 'is-on' : '' }}" @if ($d['period'] === (string) $key) aria-current="true" @endif>{{ $text }}</a>
                @endforeach
            </div>
            <div class="rg-actions">
                <a href="{{ $d['links']['create'] }}" class="rg-btn rg-btn--gold"><i class="bx bx-plus" aria-hidden="true"></i>{{ $cfg['create'] }}</a>
                <a href="{{ $d['links']['all'] }}" class="rg-btn"><i class="bx bx-list-ul" aria-hidden="true"></i>All records</a>
                <a href="{{ $d['links']['reports'] }}" class="rg-btn"><i class="bx bx-bar-chart-alt-2" aria-hidden="true"></i>Reports</a>
                <a href="{{ request()->fullUrl() }}" class="rg-btn rg-btn--icon" title="Refresh" aria-label="Refresh"><i class="bx bx-refresh" aria-hidden="true"></i></a>
                <button type="button" class="rg-btn rg-btn--icon" id="md-print" title="Print" aria-label="Print"><i class="bx bx-printer" aria-hidden="true"></i></button>
            </div>
        </div>
    </section>

    {{-- ============ REGISTRATION JOURNEY ============ --}}
    <section class="rg-journey" aria-label="Case journey">
        <ol class="rg-steps">
            @foreach ($stages as $i => $s)
                <li class="rg-step t-{{ $s['tone'] }}" style="--i: {{ $i }}">
                    <a href="{{ $s['url'] }}">
                        <span class="rg-step__ico"><i class="bx {{ $s['icon'] }}" aria-hidden="true"></i></span>
                        <span class="rg-step__body">
                            <span class="rg-step__label">{{ $s['label'] }}</span>
                            <b class="rg-step__num"><span class="count" data-to="{{ $s['value'] }}" data-decimals="0">{{ number_format($s['value']) }}</span></b>
                            <span class="rg-step__note">{{ $s['note'] }}</span>
                        </span>
                    </a>
                </li>
            @endforeach
        </ol>
        <div class="rg-mix" aria-label="Outcome mix">
            <div class="rg-mix__bar" role="img" aria-label="Share of records by status">
                @foreach ($mix as $x)
                    @if ($x[1] > 0)<i style="flex: {{ $x[1] }}; background: {{ $x[2] }}" title="{{ $x[0] }}: {{ number_format($x[1]) }}"></i>@endif
                @endforeach
                @if (array_sum($status) === 0)<i style="flex: 1; background: #e4eae6"></i>@endif
            </div>
            <ul class="rg-mix__legend">
                @foreach ($mix as $x)
                    <li><i style="background: {{ $x[2] }}"></i>{{ $x[0] }} <b>{{ number_format($x[1]) }}</b><small>{{ round($x[1] / $cohort * 100) }}%</small></li>
                @endforeach
            </ul>
        </div>
    </section>

    @include('components.ui.action-required', ['only' => $m])

    {{-- ============ FIGURES RIBBON ============ --}}
    <section class="rg-ribbon" aria-label="Key figures">
        @foreach ($cells as $c)
            <div>
                <span class="rg-ribbon__lb"><i class="bx {{ $c['icon'] }}" aria-hidden="true"></i>{{ $c['lb'] }}</span>
                <b class="rg-ribbon__v">
                    @if ($c['value'] !== null)
                        <span class="count" data-to="{{ $c['value'] }}" data-decimals="{{ $c['dec'] }}">{{ number_format($c['value'], $c['dec']) }}</span>@if ($c['suffix'])<small>{{ $c['suffix'] }}</small>@endif
                    @else — @endif
                    @if ($c['delta'])
                        <em class="rg-delta {{ $c['delta']['direction'] }}"><i class="bx {{ $c['delta']['direction'] === 'up' ? 'bx-up-arrow-alt' : ($c['delta']['direction'] === 'down' ? 'bx-down-arrow-alt' : 'bx-minus') }}" aria-hidden="true"></i>{{ $c['delta']['percent'] === null ? 'New' : $c['delta']['percent'] . '%' }}</em>
                    @endif
                </b>
                <span class="rg-ribbon__sb">{{ $c['sub'] }}</span>
            </div>
        @endforeach
    </section>

    {{-- ============ GRID: every row is one height ============ --}}
    <div class="rg-grid">

        {{-- Row 1: activity + decision desk --}}
        <article class="rg-card rg-s8">
            <header class="rg-card__head">
                <div><h2>{{ $cfg['activity'] }}</h2><p>{{ $cfg['activity_sub'] }}</p></div>
                <div class="rg-tools">
                    <div class="rg-toggle" id="md-trange" role="group" aria-label="Time range">
                        <button type="button" data-value="daily">30 days</button>
                        <button type="button" data-value="monthly" class="is-on">12 months</button>
                    </div>
                    @include('admin.partials.chart-export', ['key' => 'trend'])
                </div>
            </header>
            <div class="rg-card__body"><div class="ud-chart" data-chart="trend" data-label="{{ $cfg['activity'] }}"></div></div>
        </article>

        <aside class="rg-desk rg-s4 {{ $d['overdue'] ? 'is-late' : '' }}" aria-label="Decision desk">
            <span class="rg-desk__lb">Decision desk</span>
            <b class="rg-desk__num"><span class="count" data-to="{{ $d['waiting'] }}" data-decimals="0">{{ number_format($d['waiting']) }}</span></b>
            <span class="rg-desk__sub">
                @if ($d['overdue'] > 0){{ number_format($d['overdue']) }} waiting {{ \App\Services\ModuleDashboardData::OVERDUE_DAYS }}+ days
                @elseif ($d['waiting'] > 0)record{{ $d['waiting'] === 1 ? '' : 's' }} waiting for your decision
                @else You are all caught up @endif
            </span>
            @if ($d['waiting'] > 0)<a class="rg-desk__cta" href="{{ $d['links']['pending'] }}">Review queue <i class="bx bx-right-arrow-alt" aria-hidden="true"></i></a>@endif
            @if (count($d['pending_rows']))
                <ul class="rg-queue">
                    @foreach (array_slice($d['pending_rows'], 0, 5) as $row)
                        <li>
                            <div><a href="{{ $row['url'] }}">{{ $row['title'] }}</a><span>{{ $row['ref'] }}@if ($row['place']) · {{ $row['place'] }}@endif</span></div>
                            <em class="rg-age {{ $row['age_tone'] }}">{{ $row['age'] }}</em>
                        </li>
                    @endforeach
                </ul>
            @endif
        </aside>

        {{-- Row 2 (Nikah): age at registration and the queue ageing share one height --}}
        @if ($m === 'nikah')
            @if ($agePanel)
                <article class="rg-card rg-s8">
                    <header class="rg-card__head"><div><h2>{{ $agePanel['title'] }}</h2>@if (!empty($agePanel['sub']))<p>{{ $agePanel['sub'] }}</p>@endif</div></header>
                    <div class="rg-card__body"><div class="ud-chart" data-chart="{{ $agePanel['id'] }}" data-label="{{ $agePanel['title'] }}"></div></div>
                </article>
            @endif
            <article class="rg-card rg-s4">
                <header class="rg-card__head"><div><h2>How long records have waited</h2><p>Current queue, by age</p></div></header>
                <div class="rg-card__body"><div class="ud-chart" data-chart="aging" data-label="How long records have waited"></div></div>
            </article>
        @endif

        {{-- Service insights --}}
        @if (count($insights))
            <h2 class="rg-heading"><span>{{ $cfg['insights'] }}</span></h2>
            @foreach ($insights as $panel)
                <article class="rg-card rg-s{{ $panel['cols'] }}">
                    <header class="rg-card__head"><div><h2>{{ $panel['title'] }}</h2>@if (!empty($panel['sub']))<p>{{ $panel['sub'] }}</p>@endif</div></header>
                    <div class="rg-card__body"><div class="ud-chart" data-chart="{{ $panel['id'] }}" data-label="{{ $panel['title'] }}"></div></div>
                </article>
            @endforeach
        @endif

        {{-- Last row: three cards, same height --}}
        <article class="rg-card rg-s4">
            <header class="rg-card__head"><div><h2>Where records stand</h2><p>{{ $k['total']['sub'] ?? '' }}</p></div></header>
            <div class="rg-card__body"><div class="ud-chart" data-chart="status" data-label="Where records stand"></div></div>
        </article>

        @if ($m !== 'nikah')
            <article class="rg-card rg-s4">
                <header class="rg-card__head"><div><h2>How long records have waited</h2><p>Current queue, by age</p></div></header>
                <div class="rg-card__body"><div class="ud-chart" data-chart="aging" data-label="How long records have waited"></div></div>
            </article>
        @endif

        <article class="rg-card rg-s4">
            <header class="rg-card__head"><div><h2>Busiest days</h2><p>By weekday, last 12 weeks</p></div></header>
            <div class="rg-card__body"><div class="ud-chart" data-chart="weekday" data-label="Busiest days"></div></div>
        </article>

        @if ($m === 'nikah')
            @php($ga = $k['groom_age'] ?? null)
            @php($ba = $k['bride_age'] ?? null)
            <article class="rg-card rg-couple rg-s4">
                <header class="rg-card__head"><div><h2>The average couple</h2><p>Age at registration</p></div></header>
                <div class="rg-card__body">
                    <div class="rg-couple__row">
                        <div class="is-groom"><i class="bx bx-male" aria-hidden="true"></i><b>{{ $ga && $ga['value'] !== null ? number_format($ga['value'], 1) : '—' }}</b><span>Groom, years</span></div>
                        <div class="rg-couple__heart"><i class="bx bxs-heart" aria-hidden="true"></i></div>
                        <div class="is-bride"><i class="bx bx-female" aria-hidden="true"></i><b>{{ $ba && $ba['value'] !== null ? number_format($ba['value'], 1) : '—' }}</b><span>Bride, years</span></div>
                    </div>
                </div>
            </article>
        @endif
    </div>

    {{-- ============ LATEST RECORDS (full width) ============ --}}
    <section class="rg-wide" aria-label="{{ $cfg['feed'] }}">
        <h2 class="rg-heading"><span>{{ $cfg['feed'] }}</span><a href="{{ $d['links']['all'] }}">View all &rarr;</a></h2>
        <article class="rg-card rg-card--flush">
            @if (count($d['recent_rows']))
                <ul class="rg-feed">
                    @foreach ($d['recent_rows'] as $row)
                        <li>
                            <span class="rg-avatar" aria-hidden="true">{{ $initials($row['title']) }}</span>
                            <div class="rg-feed__tx">
                                <a href="{{ $row['url'] }}">{{ $row['title'] }}</a>
                                <span>{{ $row['meta'] }}</span>
                            </div>
                            <span class="rg-feed__place"><i class="bx bx-map" aria-hidden="true"></i>{{ $row['place'] !== '' ? $row['place'] : '—' }}</span>
                            <time class="rg-feed__date">{{ $row['date'] }}</time>
                            <span class="rg-feed__badge"><x-ui.status-badge :status="$row['status']" /></span>
                        </li>
                    @endforeach
                </ul>
            @else
                <div class="ud-empty"><i class="bx bx-folder-open" aria-hidden="true"></i><div>{{ $cfg['empty'] }}</div></div>
            @endif
        </article>
    </section>

    {{-- Module-specific sections (e.g. the Inheritance applications table with its action buttons) --}}
    @stack('rg-extra')
</div>

<script type="application/json" id="md-data">{!! json_encode(['charts' => $charts], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
<script src="{{ asset('js/umsc-registry-dashboard.js') }}?v={{ $v('js/umsc-registry-dashboard.js') }}" defer></script>
