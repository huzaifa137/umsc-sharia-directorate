{{-- The approval chain for one case. Expects $case (ApprovalPresenter::case). --}}
<ol class="ap-chain" aria-label="Approval chain">
    @foreach ($case['steps'] as $s)
        @php
            $icon = match ($s['status']) {
                'approved' => 'bx-check', 'active' => 'bx-time-five', 'rejected' => 'bx-x', 'returned' => 'bx-undo',
                'skipped', 'cancelled' => 'bx-minus', default => null,
            };
            $tone = $s['status'] === 'waiting' ? 'idle' : $s['tone'];
            $tone = in_array($s['status'], ['skipped', 'cancelled'], true) ? 'idle' : $tone;
        @endphp
        <li class="ap-step ap-step--{{ $tone }} {{ $s['overdue'] ? 'is-overdue' : '' }}" @if ($s['status'] === 'active') aria-current="step" @endif>
            <span class="ap-node {{ $s['status'] === 'active' && !$s['overdue'] ? 'is-live' : '' }}" aria-hidden="true">
                @if ($icon)<i class="bx {{ $icon }}"></i>@else{{ $s['position'] }}@endif
            </span>
            <div class="ap-step__main">
                <div class="ap-step__top">
                    <h4 class="ap-step__name">{{ $s['name'] }}</h4>
                    @if ($s['status'] !== 'waiting')
                        <span class="ap-chip ap-chip--{{ $s['overdue'] ? 'bad' : $s['tone'] }}">{{ $s['overdue'] ? 'Overdue' : $s['label'] }}</span>
                    @endif
                    @if ($s['carried'])<span class="ap-chip ap-chip--idle" title="Signature kept when the chain was updated">Kept</span>@endif
                </div>
                <p class="ap-step__meta">
                    <b>{{ $s['who'] }}</b> · {{ $s['scope'] }}
                    @if ($s['signatures']) · {{ $s['signatures'] }}@endif
                    @if ($s['status'] === 'approved' && $s['done_at']) · {{ $s['done_at'] }}@endif
                    @if ($s['status'] === 'active' && $s['due_human']) · {{ $s['due_human'] }}@endif
                </p>
                @if ($s['skip_reason'] && in_array($s['status'], ['skipped'], true))
                    <p class="ap-step__meta">{{ $s['skip_reason'] }}</p>
                @endif
                @if ($s['status'] === 'active' && $s['no_approver'])
                    <p class="ap-step__note ap-step__note--bad"><i class="bx bx-error-circle"></i> Nobody is available to act on this step. An administrator can assign someone.</p>
                @elseif ($s['status'] === 'active' && $s['escalated'])
                    <p class="ap-step__note">Deadline passed, so the step was opened to a higher role.</p>
                @endif
                @if (in_array($s['status'], ['active'], true) && count($s['people']))
                    <div class="ap-people" aria-label="Officers who can act">
                        @foreach ($s['people'] as $p)
                            <span class="ap-person" title="{{ $p['role'] }}"><span class="ap-avatar">{{ mb_substr($p['name'], 0, 1) }}</span>{{ $p['name'] }}</span>
                        @endforeach
                    </div>
                @endif
            </div>
        </li>
    @endforeach
</ol>
