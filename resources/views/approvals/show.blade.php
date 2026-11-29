@extends('layouts.app')

@section('content')
<link rel="stylesheet" href="{{ asset('css/umsc-approvals.css') }}">

<div class="container-xxl flex-grow-1 container-p-y ap">

    <x-ui.hero :title="$subject ?: $case['reference']"
        :lede="$case['module_label'] . ' · ' . $case['reference']"
        :crumbs="['Dashboard' => route('user.dashboard'), 'Approvals' => route('approvals.inbox'), $case['reference'] => null]" icon="bx-check-shield" color="#136a3b">
        <a href="{{ $case['record_url'] }}" class="ml-btn"><i class="bx bx-file"></i> Open record</a>
        <button type="button" class="ml-btn" onclick="window.print()"><i class="bx bx-printer"></i> Print trail</button>
    </x-ui.hero>

    <dl class="ap-hero">
        <div><dt>Status</dt><dd><span class="ap-chip ap-chip--{{ $case['tone'] }}">{{ $case['status_label'] }}</span></dd></div>
        <div><dt>Lodged by</dt><dd>{{ $case['lodged_by'] }}@if ($case['lodged_role'])<br><small class="ap-muted">{{ $case['lodged_role'] }}</small>@endif</dd></div>
        <div><dt>Submitted</dt><dd>{{ $case['submitted'] ?? '—' }}</dd></div>
        <div><dt>{{ $case['completed'] ? 'Closed' : 'Chain version' }}</dt><dd>{{ $case['completed'] ?? 'v' . $case['version'] }}</dd></div>
        <div><dt>Priority</dt><dd>{{ ucfirst($case['priority']) }}</dd></div>
        <div><dt>Rounds</dt><dd>{{ $case['cycle'] }}</dd></div>
    </dl>

    <div class="ap-case">
        <div style="display:grid;gap:16px;min-width:0">
            <section class="ap-card">
                <header class="ap-card__head"><h2 class="ap-card__title">Approval chain</h2><span class="ap-small ap-muted">Version {{ $case['version'] }}</span></header>
                <div class="ap-card__body">@include('approvals.partials.chain', ['case' => $case])</div>
            </section>

            <section class="ap-card">
                <header class="ap-card__head">
                    <h2 class="ap-card__title">Full trail</h2>
                    <button type="button" class="ap-btn ap-btn--sm" data-ap-verify="{{ route('approvals.verify', $case['id']) }}"><i class="bx bx-shield-alt-2"></i> Verify integrity</button>
                </header>
                <div class="ap-card__body">
                    @include('approvals.partials.trail', ['case' => $case])
                    <div class="ap-seal {{ $case['integrity']['valid'] ? '' : 'ap-seal--bad' }}">
                        <i class="bx {{ $case['integrity']['valid'] ? 'bx-shield-alt-2' : 'bx-error' }}"></i>
                        <span>{{ $case['integrity']['valid']
                            ? 'Tamper-evident: all ' . $case['integrity']['count'] . ' entries are chained and intact.'
                            : 'Warning: this trail does not verify (entry #' . ($case['integrity']['broken_at'] ?? '?') . '). Report it to the administrator.' }}</span>
                    </div>
                </div>
            </section>
        </div>

        <aside>
            @include('approvals.partials.panel', ['case' => $case])
            <section class="ap-panel">
                <h2 class="ap-panel__title">Record</h2>
                <p class="ap-legacy">{{ $subject }}</p>
                <a href="{{ $case['record_url'] }}" class="ap-btn ap-btn--block" style="margin-block-start:12px"><i class="bx bx-folder-open"></i> View full record</a>
            </section>
        </aside>
    </div>
</div>
<script src="{{ asset('js/umsc-approvals.js') }}" defer></script>
@endsection
