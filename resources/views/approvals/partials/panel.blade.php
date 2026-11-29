{{-- Decision panel. Expects $case. $showChain (bool) draws the chain inside it; $showTrail (int) recent entries. --}}
@php
    $caps = $case['caps'];
    $lite = \Illuminate\Support\Arr::only($case, ['reference', 'lock_version', 'current_step', 'act_url', 'priority', 'caps']);
    $closed = in_array($case['status'], ['approved', 'rejected', 'cancelled'], true);
    $lastReturn = collect($case['trail'])->firstWhere('action', 'returned');
@endphp
<div class="ap" data-ap-case id="approval">
    <script type="application/json">{!! json_encode($lite, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>

    <section class="ap-panel" aria-labelledby="ap-panel-title">
        <h2 class="ap-panel__title" id="ap-panel-title">
            Approval
            @if (!empty($showLink))<a href="{{ $case['url'] }}">Full trail <i class="bx bx-right-arrow-alt"></i></a>@endif
        </h2>

        <div class="ap-summary">
            <span class="ap-chip ap-chip--{{ $case['tone'] }}"><i class="bx {{ ['ok' => 'bx-check-circle', 'bad' => 'bx-x-circle', 'warn' => 'bx-undo', 'info' => 'bx-time-five'][$case['tone']] ?? 'bx-time-five' }}"></i>{{ $case['status_label'] }}</span>
            @if (in_array($case['priority'], ['high', 'urgent'], true))<span class="ap-chip ap-chip--{{ $case['priority'] }}">{{ ucfirst($case['priority']) }}</span>@endif
            <span class="ap-small ap-muted" style="margin-inline-start:auto">{{ $case['progress']['done'] }} of {{ $case['progress']['total'] }} steps</span>
        </div>
        <div class="ap-progress {{ in_array($case['status'], ['rejected', 'cancelled'], true) ? 'ap-progress--bad' : '' }}" role="progressbar" aria-valuenow="{{ $case['progress']['pct'] }}" aria-valuemin="0" aria-valuemax="100"><span style="width: {{ $case['progress']['pct'] }}%"></span></div>

        @if ($case['status'] === 'returned')
            <div class="ap-banner ap-banner--warn" style="margin-block-start:14px"><i class="bx bx-undo"></i><div><b>Sent back for correction</b>{{ $lastReturn['comment'] ?? 'Correct the record and resubmit it.' }}</div></div>
        @elseif ($closed && $case['outcome'])
            <div class="ap-banner ap-banner--{{ $case['tone'] }}" style="margin-block-start:14px"><i class="bx {{ $case['tone'] === 'ok' ? 'bx-check-circle' : 'bx-x-circle' }}"></i><div><b>{{ $case['status_label'] }}</b>{{ $case['outcome'] }}</div></div>
        @endif

        @if (!empty($showChain))
            <div style="margin-block-start:18px">@include('approvals.partials.chain', ['case' => $case])</div>
        @endif

        <div class="ap-actions">
            @if ($caps['approve'])
                <button type="button" class="ap-btn ap-btn--ok ap-btn--block" data-ap-act="approve"><i class="bx bx-check-circle"></i> {{ $caps['acting_for'] ? 'Approve on behalf of ' . $caps['acting_for']['name'] : 'Approve' }}</button>
            @endif
            @if ($caps['return'] || $caps['reject'])
                <div class="ap-actions__row">
                    @if ($caps['return'])<button type="button" class="ap-btn ap-btn--warn" data-ap-act="return"><i class="bx bx-undo"></i> Send back</button>@endif
                    @if ($caps['reject'])<button type="button" class="ap-btn ap-btn--bad" data-ap-act="reject"><i class="bx bx-x-circle"></i> Reject</button>@endif
                </div>
            @endif
            @if ($caps['resubmit'])
                <button type="button" class="ap-btn ap-btn--ok ap-btn--block" data-ap-act="resubmit"><i class="bx bx-send"></i> Resubmit after correction</button>
            @endif
            @if ($caps['reopen'])
                <button type="button" class="ap-btn ap-btn--block" data-ap-act="reopen"><i class="bx bx-revision"></i> Reopen case</button>
            @endif

            <div class="ap-actions__more">
                <button type="button" class="ap-btn ap-btn--ghost ap-btn--sm" data-ap-act="comment"><i class="bx bx-comment-detail"></i> Comment</button>
                @if ($caps['reassign'])<button type="button" class="ap-btn ap-btn--ghost ap-btn--sm" data-ap-act="reassign"><i class="bx bx-transfer"></i> Reassign</button>@endif
                @if ($caps['prioritise'])<button type="button" class="ap-btn ap-btn--ghost ap-btn--sm" data-ap-act="priority"><i class="bx bx-flag"></i> Priority</button>@endif
                @if ($caps['cancel'])<button type="button" class="ap-btn ap-btn--ghost ap-btn--sm" data-ap-act="cancel"><i class="bx bx-block"></i> Cancel case</button>@endif
                @if ($caps['override'])<button type="button" class="ap-btn ap-btn--ghost ap-btn--sm" data-ap-act="override"><i class="bx bx-shield-quarter"></i> Override</button>@endif
            </div>
        </div>

        @if (!$caps['approve'] && $caps['why'] && $case['status'] === 'in_progress')
            <p class="ap-why"><i class="bx bx-info-circle"></i><span>{{ $caps['why'] }}</span></p>
        @endif
    </section>

    @if (!empty($showTrail))
        <section class="ap-panel" aria-labelledby="ap-trail-title">
            <h2 class="ap-panel__title" id="ap-trail-title">Latest activity <a href="{{ $case['url'] }}">All {{ count($case['trail']) }}</a></h2>
            @include('approvals.partials.trail', ['case' => $case, 'limit' => $showTrail])
        </section>
    @endif
</div>
