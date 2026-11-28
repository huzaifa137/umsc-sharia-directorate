@extends('layouts.app')

{{--
    Reports hub: same banner, stat tiles and cards as the application lists (umsc-module-list.css + umsc-reports.css).
    $cards  = one entry per report the officer may open (figures already limited to their data scope)
    $totals = records / month / pending / reports across those cards
--}}
@section('content')
    @php
        $v = fn (string $f) => @filemtime(public_path($f));
        $monthLabel = fn (string $ym) => \Illuminate\Support\Carbon::createFromFormat('Y-m', $ym)->format('M');
    @endphp

    <link rel="stylesheet" href="{{ asset('css/umsc-module-list.css') }}?v={{ $v('css/umsc-module-list.css') }}">
    <link rel="stylesheet" href="{{ asset('css/umsc-reports.css') }}?v={{ $v('css/umsc-reports.css') }}">

    <div class="container-xxl flex-grow-1 container-p-y">
        <div class="ml rp" style="--mod: #136a3b">

            {{-- ============ HERO ============ --}}
            <section class="ml-hero" aria-label="Reports">
                <div class="ml-hero-grid">
                    <div>
                        <nav class="ml-crumbs" aria-label="Breadcrumb">
                            <a href="{{ route('user.dashboard') }}">Dashboard</a><i class="bx bx-chevron-right"></i>
                            <span>Reports</span>
                        </nav>
                        <h1 class="ml-title"><i class="bx bx-bar-chart-alt-2 ml-title-ico" aria-hidden="true"></i>Reports</h1>
                        <p class="ml-lede">
                            Choose a service to filter its applications by status, district and date, then export a certified
                            PDF, Excel or CSV report. Figures cover the records you are permitted to see.
                        </p>
                        <div class="ml-hero-actions">
                            <a href="{{ route('user.dashboard') }}" class="ml-btn"><i class="bx bx-line-chart"></i>Dashboard</a>
                        </div>
                    </div>

                    <div class="ml-stats">
                        <div class="ml-stat is-on">
                            <i class="bx bx-layer ml-stat-ico t-all"></i>
                            <div><b>{{ number_format($totals['records']) }}</b><span>Records in scope</span></div>
                        </div>
                        <div class="ml-stat">
                            <i class="bx bx-calendar-plus ml-stat-ico t-green"></i>
                            <div><b>{{ number_format($totals['month']) }}</b><span>Received this month</span></div>
                        </div>
                        <div class="ml-stat">
                            <i class="bx bx-time-five ml-stat-ico t-amber"></i>
                            <div><b>{{ number_format($totals['pending']) }}</b><span>Awaiting a decision</span></div>
                        </div>
                        <div class="ml-stat">
                            <i class="bx bx-file ml-stat-ico t-all"></i>
                            <div><b>{{ number_format($totals['reports']) }}</b><span>Reports available</span></div>
                        </div>
                    </div>
                </div>
            </section>

            {{-- ============ CARDS ============ --}}
            @if (count($cards))
                <div class="rp-grid">
                    @foreach ($cards as $c)
                        <article class="rp-card" style="--mod: {{ $c['color'] }}">
                            <div class="rp-card-head">
                                <span class="rp-ico"><i class="bx {{ $c['icon'] }}" aria-hidden="true"></i></span>
                                <div>
                                    <h2>{{ $c['label'] }}</h2>
                                    <small>{{ $c['title'] }}</small>
                                </div>
                            </div>

                            <div class="rp-figs">
                                <div class="rp-fig"><b>{{ number_format($c['total']) }}</b><span>Records</span></div>
                                <div class="rp-fig"><b>{{ number_format($c['month']) }}</b><span>This month</span></div>
                                <div class="rp-fig {{ $c['pending'] ? 'is-alert' : '' }}"><b>{{ number_format($c['pending']) }}</b><span>Awaiting</span></div>
                            </div>

                            @php $max = max(1, max($c['trend'])); $last = array_key_last($c['trend']); @endphp
                            <div class="rp-bars" role="img" aria-label="Applications per month, last six months">
                                @foreach ($c['trend'] as $ym => $n)
                                    <div class="rp-bar {{ $ym === $last ? 'is-now' : '' }}" title="{{ \Illuminate\Support\Carbon::createFromFormat('Y-m', $ym)->format('F Y') }}: {{ number_format($n) }}">
                                        <i style="height: {{ max(4, round($n / $max * 100)) }}%"></i>
                                        <span>{{ $monthLabel($ym) }}</span>
                                    </div>
                                @endforeach
                            </div>

                            <div class="rp-chips">
                                @forelse (array_slice($c['statuses'], 0, 4) as $s)
                                    <span class="rp-chip">{{ $s['label'] }} <b>{{ number_format($s['n']) }}</b></span>
                                @empty
                                    <span class="rp-chip">No records yet</span>
                                @endforelse
                            </div>

                            <div class="rp-card-foot">
                                <small>{{ $c['latest'] ? 'Latest ' . \Illuminate\Support\Carbon::parse($c['latest'])->format('j M Y') : 'Nothing recorded yet' }}</small>
                                <a class="rp-go" href="{{ route('reports.index', $c['slug']) }}">Open report <i class="bx bx-right-arrow-alt rtl-flip"></i></a>
                            </div>
                        </article>
                    @endforeach
                </div>
            @else
                <section class="ml-card">
                    <div class="ml-empty">
                        <span class="ml-empty-ico"><i class="bx bx-bar-chart-alt-2"></i></span>
                        <h5>No reports available</h5>
                        <p>Your role does not include access to any service reports. Ask an administrator if you need one.</p>
                    </div>
                </section>
            @endif
        </div>
    </div>
@endsection
