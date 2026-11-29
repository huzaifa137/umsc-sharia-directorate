@extends('layouts.app')

@section('content')
<link rel="stylesheet" href="{{ asset('css/umsc-approvals.css') }}">
@php
    $tabs = [
        'mine' => ['Awaiting me', $counts['mine'], true],
        'returned' => ['Sent back', $counts['returned'], false],
        'lodged' => ['Lodged by me', $counts['lodged'], false],
        'decided' => ['I decided', $counts['decided'], false],
    ];
    if ($canMonitor) { $tabs['all'] = ['All in my area', $counts['all'], false]; }
    $empty = [
        'mine' => ['bx-check-shield', 'You are all caught up', 'Nothing is waiting for your decision right now.'],
        'returned' => ['bx-undo', 'Nothing sent back', 'Cases returned for correction will appear here.'],
        'lodged' => ['bx-folder-open', 'No open cases lodged by you', 'Cases you lodge show here until they are decided.'],
        'decided' => ['bx-history', 'No decisions yet', 'Cases you approve, send back or reject are listed here.'],
        'all' => ['bx-search-alt', 'No cases match', 'Try clearing the filters.'],
    ][$tab];
    $heroStats = [];
    foreach ($tabs as $key => [$label, $n, $hot]) {
        $icons = ['mine' => ['bx-hourglass', 'amber'], 'returned' => ['bx-undo', 'red'], 'lodged' => ['bx-folder-open', 'all'], 'decided' => ['bx-check-double', 'green'], 'all' => ['bx-globe', 'all']][$key];
        $heroStats[] = ['label' => $label, 'value' => $n, 'icon' => $icons[0], 'tone' => $icons[1], 'on' => $tab === $key,
            'href' => route('approvals.inbox', ['tab' => $key] + request()->only('module'))];
    }
@endphp

<div class="container-xxl flex-grow-1 container-p-y ap">
    <x-ui.hero title="Approvals" lede="Everything waiting for a decision, and every case you are part of."
        :crumbs="['Dashboard' => route('user.dashboard'), 'Approvals' => null]" icon="bx-check-shield" color="#136a3b" :stats="array_slice($heroStats, 0, 4)">
        @can_permission('approvals.delegate')<a href="{{ route('approvals.delegations') }}" class="ml-btn"><i class="bx bx-user-voice"></i> I am away</a>@endcan_permission
        @if ($canMonitor)<a href="{{ route('approvals.monitor') }}" class="ml-btn"><i class="bx bx-line-chart"></i> Monitor</a>@endif
        @can_permission('approvals.manage')<a href="{{ route('approvals.workflows.index') }}" class="ml-btn ml-btn--gold"><i class="bx bx-git-branch"></i> Workflows</a>@endcan_permission
    </x-ui.hero>

    @foreach ($delegations as $d)
        <p class="ap-away"><i class="bx bx-user-voice"></i> You are covering for <b>{{ $d->delegator->firstname }} {{ $d->delegator->lastname }}</b> until {{ $d->ends_at->format('d M, H:i') }}. Their cases appear under "Awaiting me".</p>
    @endforeach

    <nav class="ap-tabs" aria-label="Approval views">
        @foreach ($tabs as $key => [$label, $n, $hot])
            <a href="{{ route('approvals.inbox', ['tab' => $key] + request()->only('module')) }}" class="ap-tab {{ $tab === $key ? 'is-on' : '' }}" @if ($tab === $key) aria-current="page" @endif>
                {{ $label }} <b class="{{ $hot && $n ? 'is-hot' : '' }}">{{ $n }}</b>
            </a>
        @endforeach
    </nav>

    <form method="get" class="ap-filters">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <label class="ap-search"><i class="bx bx-search"></i><input type="search" name="q" value="{{ $q }}" class="ap-input" placeholder="Search by reference, name or application ID" aria-label="Search"></label>
        <select name="module" class="ap-select" aria-label="Service" onchange="this.form.submit()">
            <option value="">All services</option>
            @foreach ($modules as $key => $m)<option value="{{ $key }}" @selected($module === $key)>{{ $m['label'] }}</option>@endforeach
        </select>
        <label class="ap-check"><input type="checkbox" name="overdue" value="1" @checked($overdue) onchange="this.form.submit()"> Overdue only</label>
        <button class="ap-btn">Search</button>
        @if ($q || $module || $overdue)<a href="{{ route('approvals.inbox', ['tab' => $tab]) }}" class="ap-btn ap-btn--ghost">Clear</a>@endif
    </form>

    @if ($rows->isEmpty())
        <div class="ap-empty"><i class="bx {{ $empty[0] }}"></i><h3>{{ $empty[1] }}</h3><p>{{ $empty[2] }}</p></div>
    @else
        <div class="ap-list">
            @foreach ($rows as $r)
                <a href="{{ $r['url'] }}" class="ap-row {{ $r['overdue'] ? 'is-overdue' : (in_array($r['priority'], ['urgent', 'high'], true) ? 'is-urgent' : '') }}">
                    <span class="ap-row__icon"><i class="bx {{ $r['icon'] }}"></i></span>
                    <div style="min-width:0">
                        <p class="ap-row__title">{{ $r['title'] }}</p>
                        <p class="ap-row__sub"><span>{{ $r['module_label'] }}</span><span>{{ $r['reference'] }}</span>@if ($r['subject_reference'])<span>{{ $r['subject_reference'] }}</span>@endif</p>
                    </div>
                    <div class="ap-row__col"><b>{{ $r['step'] ?? $r['status_label'] }}</b><span>{{ $r['who'] ?? 'Closed' }}</span></div>
                    <div class="ap-row__col"><b>{{ $r['lodged_by'] }}</b><span>{{ $r['where'] ?: '—' }}</span></div>
                    <div class="ap-row__end">
                        @if (in_array($r['priority'], ['urgent', 'high'], true))<span class="ap-chip ap-chip--{{ $r['priority'] }}">{{ ucfirst($r['priority']) }}</span>@endif
                        <span class="ap-chip ap-chip--{{ $r['no_approver'] ? 'bad' : $r['tone'] }}">{{ $r['no_approver'] ? 'No approver' : $r['status_label'] }}</span>
                        <span class="ap-small {{ $r['overdue'] ? 'ap-muted' : 'ap-muted' }}" @if ($r['overdue']) style="color:var(--ap-bad);font-weight:600" @endif>{{ $r['due'] ?? ($r['waiting'] ? 'Waiting ' . $r['waiting'] : $r['last']) }}</span>
                    </div>
                </a>
            @endforeach
        </div>
        <div class="rf-pager">
            <small>Showing <b>{{ number_format($rows->firstItem()) }}&ndash;{{ number_format($rows->lastItem()) }}</b> of <b>{{ number_format($rows->total()) }}</b></small>
            @if ($rows->hasPages()){{ $rows->links('pagination::bootstrap-5') }}@endif
        </div>
    @endif
</div>
@endsection
