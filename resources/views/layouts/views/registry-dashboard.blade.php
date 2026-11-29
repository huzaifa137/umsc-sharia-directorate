{{--
    Registry dashboard shared by Nikah, Divorce, Inheritance, Converts, Guardianship and Consultancy.
    Needs $dash = App\Services\ModuleDashboardData::build($module, request('period')), so every number
    stays role-scoped exactly as before. One green & gold design for all six, each hero with its own Islamic motif.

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
            'accent' => '#136a3b', 'icon' => 'bx-unlink', 'title' => 'Divorce Registry',
            'eyebrow' => 'Directorate of Sharia', 'eyebrow2' => 'Family Matters',
            'first' => 'Filed', 'create' => 'New application', 'feed' => 'Latest applications',
            'activity' => 'Case activity', 'activity_sub' => 'Applications filed and cases finalised',
            'insights' => 'How cases arise, and what follows', 'empty' => 'No applications yet. Filed divorce cases will appear here.',
        ],
        'inheritance' => [
            'accent' => '#136a3b', 'icon' => 'bx-pie-chart-alt', 'title' => 'Inheritance Registry',
            'eyebrow' => 'Directorate of Sharia', 'eyebrow2' => 'Estates & Heirship',
            'first' => 'Filed', 'create' => 'New application', 'feed' => 'Latest applications',
            'activity' => 'Estate activity', 'activity_sub' => 'Estates filed and distributions completed',
            'insights' => 'The estates and their heirs', 'empty' => 'No applications yet. Filed estates will appear here.',
        ],
        'convert' => [
            'accent' => '#136a3b', 'icon' => 'bx-user-plus', 'title' => 'Converts Registry',
            'eyebrow' => 'Directorate of Sharia', 'eyebrow2' => 'New Muslims',
            'first' => 'Recorded', 'create' => 'New application', 'feed' => 'Latest applications',
            'activity' => 'Conversion activity', 'activity_sub' => 'Shahadas recorded and records certified',
            'insights' => 'Who is embracing Islam, and where', 'empty' => 'No applications yet. Recorded conversions will appear here.',
        ],
        'guardianship' => [
            'accent' => '#136a3b', 'icon' => 'bx-shield-quarter', 'title' => 'Guardianship Registry',
            'eyebrow' => 'Directorate of Sharia', 'eyebrow2' => 'Wards & Guardians',
            'first' => 'Filed', 'create' => 'New application', 'feed' => 'Latest applications',
            'activity' => 'Case activity', 'activity_sub' => 'Applications filed and guardians approved',
            'insights' => 'The wards and their guardians', 'empty' => 'No applications yet. Filed guardianship cases will appear here.',
        ],
        'consultancy' => [
            'accent' => '#136a3b', 'icon' => 'bx-conversation', 'title' => 'Consultancy Registry',
            'eyebrow' => 'Directorate of Sharia', 'eyebrow2' => 'Guidance & Opinions',
            'first' => 'Requested', 'create' => 'New consultation', 'feed' => 'Latest requests',
            'activity' => 'Request activity', 'activity_sub' => 'Requests lodged and guidance issued',
            'insights' => 'What people ask, and who asks', 'empty' => 'No requests yet. Consultation requests will appear here.',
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
    } elseif ($m === 'guardianship') {
        $wa = $k['ward_age'] ?? null; $or = $k['orphans'] ?? null;
        $cells[] = ['lb' => 'Average ward age', 'icon' => 'bx-child', 'value' => $wa['value'] ?? null, 'dec' => 1, 'suffix' => $wa['suffix'] ?? null, 'sub' => $wa['sub'] ?? '', 'delta' => null];
        $cells[] = ['lb' => 'Orphans in care', 'icon' => 'bx-home-heart', 'value' => $or['value'] ?? 0, 'dec' => 0, 'suffix' => null, 'sub' => $or['sub'] ?? '', 'delta' => null];
    } elseif ($m === 'divorce') {
        $ch = $k['children'] ?? null;
        $cells[] = ['lb' => 'Children affected', 'icon' => 'bx-child', 'value' => $ch['value'] ?? 0, 'dec' => 0, 'suffix' => null, 'sub' => $ch['sub'] ?? '', 'delta' => null];
        $cells[] = $longest;
    } elseif ($m === 'convert') {
        $rl = $k['religions'] ?? null;
        $cells[] = ['lb' => 'Former backgrounds', 'icon' => 'bx-world', 'value' => $rl['value'] ?? 0, 'dec' => 0, 'suffix' => null, 'sub' => $rl['sub'] ?? 'Distinct backgrounds', 'delta' => null];
        $cells[] = $longest;
    } elseif ($m === 'consultancy') {
        $sg = $k['signed'] ?? null; $ug = $k['urgent'] ?? null;
        $cells[] = ['lb' => 'Signed guidance', 'icon' => 'bx-edit', 'value' => $sg['value'] ?? 0, 'dec' => 0, 'suffix' => null, 'sub' => $sg['sub'] ?? '', 'delta' => null];
        $cells[] = ['lb' => 'Urgent and open', 'icon' => 'bx-alarm-exclamation', 'value' => $ug['value'] ?? 0, 'dec' => 0, 'suffix' => null, 'sub' => $ug['sub'] ?? '', 'delta' => null];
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
            {{-- Divorce: the mizan (balance scales), Islamic justice and fair settlement --}}
            <svg class="rg-hero__art" viewBox="0 0 320 200" aria-hidden="true" focusable="false">
                <g transform="translate(160 96) scale(.74) translate(-160 -100)">
                <path d="M160 34V164M84 56H236" /><circle cx="160" cy="24" r="8" /><circle class="thin" cx="160" cy="56" r="11" />
                <path class="thin" d="M84 56L52 128M84 56L116 128M236 56L204 128M236 56L268 128" />
                <path d="M52 128H116A32 24 0 0 1 52 128Z" /><path d="M204 128H268A32 24 0 0 1 204 128Z" />
                <path d="M118 176H202M138 176C138 164 148 158 160 158S182 164 182 176" />
                <circle class="solid" cx="84" cy="56" r="3.4" /><circle class="solid" cx="236" cy="56" r="3.4" />
                </g>
            </svg>
        @elseif ($m === 'convert')
            {{-- Converts: the crescent and star inside a ring of light, a new Muslim welcomed into the Ummah --}}
            <svg class="rg-hero__art" viewBox="0 0 320 200" aria-hidden="true" focusable="false">
                <g transform="translate(160 100) scale(.9) translate(-160 -100)">
                    <circle class="thin" cx="160" cy="100" r="92" />
                    <circle class="thin dash" cx="160" cy="100" r="78" />
                    <path d="M186 52A54 54 0 1 0 186 148A44 44 0 1 1 186 52Z" />
                    <path d="M190 78L196 92L211 93L200 103L203 118L190 110L177 118L180 103L169 93L184 92Z" />
                    <path class="thin" d="M160 8V22M160 178V192M68 100H82M238 100H252M95 35L105 45M215 155L225 165M225 35L215 45M105 155L95 165" />
                    <circle class="solid" cx="160" cy="100" r="3.2" />
                </g>
            </svg>
        @elseif ($m === 'consultancy')
            {{-- Consultancy: an open book under a ring of light, guidance sought and given --}}
            <svg class="rg-hero__art" viewBox="0 0 320 200" aria-hidden="true" focusable="false">
                <g transform="translate(160 100) scale(.9) translate(-160 -100)">
                    <circle class="thin dash" cx="160" cy="100" r="92" />
                    <path d="M160 62C140 48 108 46 82 54V146C108 138 140 140 160 154C180 140 212 138 238 146V54C212 46 180 48 160 62Z" />
                    <path class="thin" d="M160 62V154" />
                    <path class="thin" d="M98 76C116 72 134 74 148 82M98 94C116 90 134 92 148 100M98 112C116 108 134 110 148 118M172 82C186 74 204 72 222 76M172 100C186 92 204 90 222 94M172 118C186 110 204 108 222 112" />
                    <path class="thin" d="M160 10V26M126 20L134 32M194 20L186 32" />
                    <circle class="solid" cx="160" cy="40" r="3.4" />
                </g>
            </svg>
        @elseif ($m === 'guardianship')
            {{-- Guardianship: a shield around a child under a protecting arch, care and trust --}}
            <svg class="rg-hero__art" viewBox="0 0 320 200" aria-hidden="true" focusable="false">
                <g transform="translate(160 100) scale(.9) translate(-160 -100)">
                <path d="M160 22L224 46V102C224 138 196 164 160 178C124 164 96 138 96 102V46Z" />
                <path class="thin" d="M160 40L208 58V102C208 130 187 150 160 162C133 150 112 130 112 102V58Z" />
                <circle cx="160" cy="88" r="13" />
                <path d="M138 130C138 114 148 106 160 106S182 114 182 130" />
                <path class="thin" d="M116 118C128 108 140 112 150 120M204 118C192 108 180 112 170 120" />
                <circle class="solid" cx="160" cy="88" r="3.4" />
                </g>
            </svg>
        @else
            {{-- Inheritance: 12-pointed geometric star inside a ring, the estate shared out equally --}}
            <svg class="rg-hero__art" viewBox="0 0 320 200" aria-hidden="true" focusable="false">
                <g transform="translate(160 100) scale(.92) translate(-160 -100)">
                <path d="M160.0 20.0 L175.0 44.0 L200.0 30.7 L201.0 59.0 L229.3 60.0 L216.0 85.0 L240.0 100.0 L216.0 115.0 L229.3 140.0 L201.0 141.0 L200.0 169.3 L175.0 156.0 L160.0 180.0 L145.0 156.0 L120.0 169.3 L119.0 141.0 L90.7 140.0 L104.0 115.0 L80.0 100.0 L104.0 85.0 L90.7 60.0 L119.0 59.0 L120.0 30.7 L145.0 44.0z" />
                <circle class="thin" cx="160" cy="100" r="90" /><circle class="thin" cx="160" cy="100" r="44" />
                <path class="thin" d="M160.0 66.0 L166.2 76.8 L177.0 70.6 L177.0 83.0 L189.4 83.0 L183.2 93.8 L194.0 100.0 L183.2 106.2 L189.4 117.0 L177.0 117.0 L177.0 129.4 L166.2 123.2 L160.0 134.0 L153.8 123.2 L143.0 129.4 L143.0 117.0 L130.6 117.0 L136.8 106.2 L126.0 100.0 L136.8 93.8 L130.6 83.0 L143.0 83.0 L143.0 70.6 L153.8 76.8z" />
                <circle class="solid" cx="160" cy="100" r="4" />
                </g>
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
