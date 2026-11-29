@extends('layouts.app')

@section('content')
<link rel="stylesheet" href="{{ asset('css/umsc-approvals.css') }}">
@php $maxStep = max(1, (int) $byStep->max('total')); $maxRegion = max(1, (int) $byRegion->max('total')); @endphp

<div class="container-xxl flex-grow-1 container-p-y ap">
    <x-ui.hero title="Approval monitor" lede="Where cases are waiting, what is late, and how long approvals take."
        :crumbs="['Dashboard' => route('user.dashboard'), 'Approvals' => route('approvals.inbox'), 'Monitor' => null]" icon="bx-line-chart" color="#136a3b">
        <a href="{{ route('approvals.inbox', ['tab' => 'all']) }}" class="ml-btn"><i class="bx bx-list-ul"></i> All cases</a>
    </x-ui.hero>

    <div class="ap-tiles">
        <div class="ap-tile ap-tile--info"><i class="bx bx-hourglass bg"></i><div class="ap-tile__label">In the chain</div><div class="ap-tile__value">{{ $stats['open'] }}</div><div class="ap-tile__sub">{{ $stats['returned'] }} sent back for correction</div></div>
        <div class="ap-tile ap-tile--bad"><i class="bx bx-alarm-exclamation bg"></i><div class="ap-tile__label">Overdue</div><div class="ap-tile__value">{{ $stats['overdue'] }}</div><div class="ap-tile__sub">past their step deadline</div></div>
        <div class="ap-tile ap-tile--warn"><i class="bx bx-user-x bg"></i><div class="ap-tile__label">No approver</div><div class="ap-tile__value">{{ $stats['no_approver'] }}</div><div class="ap-tile__sub">steps nobody can act on</div></div>
        <div class="ap-tile ap-tile--high"><i class="bx bx-flag bg"></i><div class="ap-tile__label">High priority</div><div class="ap-tile__value">{{ $stats['urgent'] }}</div><div class="ap-tile__sub">open high / urgent cases</div></div>
        <div class="ap-tile ap-tile--ok"><i class="bx bx-check-double bg"></i><div class="ap-tile__label">Approved, 30 days</div><div class="ap-tile__value">{{ $stats['approved_30'] }}</div><div class="ap-tile__sub">{{ $stats['rejected_30'] }} rejected or cancelled</div></div>
        <div class="ap-tile ap-tile--idle"><i class="bx bx-timer bg"></i><div class="ap-tile__label">Average time to approve</div><div class="ap-tile__value">{{ $stats['avg_hours'] >= 48 ? round($stats['avg_hours'] / 24, 1) . 'd' : $stats['avg_hours'] . 'h' }}</div><div class="ap-tile__sub">last 90 days, start to finish</div></div>
    </div>

    <div class="ap-grid2">
        <section class="ap-card">
            <header class="ap-card__head ap-card__head--info"><h2 class="ap-card__title"><i class="bx bx-hourglass" style="--c:#1f6283"></i>Where cases are waiting</h2></header>
            <div class="ap-card__body ap-bars">
                @forelse ($byStep as $s)
                    <div>
                        <div class="ap-bar__top"><b>{{ $s->name }}</b><span>{{ $s->total }}</span></div>
                        <div class="ap-bar__track"><span style="width: {{ ($s->total - $s->overdue) / $maxStep * 100 }}%"></span><span class="is-late" style="width: {{ $s->overdue / $maxStep * 100 }}%"></span></div>
                        <div class="ap-bar__sub">average wait {{ (int) $s->avg_wait >= 48 ? round($s->avg_wait / 24, 1) . ' days' : (int) $s->avg_wait . ' hours' }}@if ($s->overdue) · <span style="color:var(--ap-bad)">{{ $s->overdue }} overdue</span>@endif</div>
                    </div>
                @empty
                    <p class="ap-muted" style="margin:0">Nothing is waiting.</p>
                @endforelse
            </div>
        </section>

        <section class="ap-card">
            <header class="ap-card__head ap-card__head--ok"><h2 class="ap-card__title"><i class="bx bx-map-alt" style="--c:#136a3b"></i>By region and service</h2></header>
            <div class="ap-card__body ap-bars">
                @foreach ($byRegion as $r)
                    <div><div class="ap-bar__top"><b>{{ $r->region }}</b><span>{{ $r->total }}</span></div><div class="ap-bar__track"><span style="width: {{ $r->total / $maxRegion * 100 }}%"></span></div></div>
                @endforeach
                @if ($byRegion->isEmpty())<p class="ap-muted" style="margin:0">No open cases.</p>@endif
                @if ($byModule->isNotEmpty())
                    <div style="display:flex;flex-wrap:wrap;gap:8px;padding-block-start:6px;border-block-start:1px solid var(--line-soft)">
                        @foreach ($byModule as $m => $n)<a class="ap-chip ap-chip--idle" href="{{ route('approvals.inbox', ['tab' => 'all', 'module' => $m]) }}"><i class="bx {{ $modules[$m]['icon'] ?? 'bx-file' }}"></i>{{ $modules[$m]['label'] ?? $m }} · {{ $n }}</a>@endforeach
                    </div>
                @endif
            </div>
        </section>
    </div>

    <section class="ap-card">
        <header class="ap-card__head ap-card__head--alert"><h2 class="ap-card__title"><i class="bx bx-error"></i>Needs attention</h2><span class="ap-small ap-muted">Overdue, unassigned or high priority</span></header>
        <div class="ap-card__body">
            @if ($attention->isEmpty())
                <p class="ap-muted" style="margin:0">Nothing needs attention. Good.</p>
            @else
                <div class="ap-list">
                    @foreach ($attention as $r)
                        <a href="{{ $r['url'] }}" class="ap-row {{ $r['overdue'] ? 'is-overdue' : '' }}">
                            <span class="ap-row__icon"><i class="bx {{ $r['icon'] }}"></i></span>
                            <div style="min-width:0"><p class="ap-row__title">{{ $r['title'] }}</p><p class="ap-row__sub"><span>{{ $r['module_label'] }}</span><span>{{ $r['reference'] }}</span></p></div>
                            <div class="ap-row__col"><b>{{ $r['step'] }}</b><span>{{ $r['who'] }}</span></div>
                            <div class="ap-row__col"><b>{{ $r['lodged_by'] }}</b><span>{{ $r['where'] ?: '—' }}</span></div>
                            <div class="ap-row__end"><span class="ap-chip ap-chip--{{ $r['no_approver'] ? 'bad' : ($r['overdue'] ? 'bad' : 'warn') }}">{{ $r['no_approver'] ? 'No approver' : ($r['overdue'] ? 'Overdue' : ucfirst($r['priority'])) }}</span><span class="ap-small ap-muted">{{ $r['due'] ?? 'Waiting ' . $r['waiting'] }}</span></div>
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    </section>
</div>
@endsection
