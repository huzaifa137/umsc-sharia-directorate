@extends('layouts.app')

@section('content')
<link rel="stylesheet" href="{{ asset('css/umsc-approvals.css') }}">

<div class="container-xxl flex-grow-1 container-p-y ap">
    <x-ui.hero title="Delegate my approvals" lede="Going on leave? Let a trusted officer act in your place for a set period. Everything they do is recorded under both names."
        :crumbs="['Dashboard' => route('user.dashboard'), 'Approvals' => route('approvals.inbox'), 'I am away' => null]" icon="bx-user-voice" color="#136a3b" />

    <div class="ap-two">
        <section class="ap-card">
            <header class="ap-card__head"><h2 class="ap-card__title"><i class="bx bx-user-plus" style="--c:#136a3b"></i>New delegation</h2></header>
            <form class="ap-card__body ap-form" id="ap-deleg-form" novalidate>
                <div class="ap-field"><label for="d-who"><i class="bx bx-user-voice"></i>Hand my approvals to</label>
                    <select class="ap-select" id="d-who" name="delegate_id" required>
                        <option value="">Choose an officer…</option>
                        @foreach ($candidates as $c)<option value="{{ $c['id'] }}">{{ $c['name'] }} · {{ $c['role'] }}{{ $c['where'] ? ' · ' . $c['where'] : '' }}</option>@endforeach
                    </select>
                    <p class="ap-hint">They must hold the approval permission for the service, or they will not be able to act.</p>
                </div>
                <div class="ap-field ap-form-pair">
                    <div><label for="d-from"><i class="bx bx-calendar-event"></i>From</label><input class="ap-input" type="datetime-local" id="d-from" name="starts_at" value="{{ now()->format('Y-m-d\TH:i') }}" required></div>
                    <div><label for="d-to"><i class="bx bx-calendar-check"></i>Until</label><input class="ap-input" type="datetime-local" id="d-to" name="ends_at" value="{{ now()->addDays(7)->format('Y-m-d\TH:i') }}" required></div>
                </div>
                <div class="ap-field"><label for="d-mod"><i class="bx bx-layer"></i>Applies to</label>
                    <select class="ap-select" id="d-mod" name="module"><option value="">All services</option>@foreach ($modules as $k => $m)<option value="{{ $k }}">{{ $m['label'] }} only</option>@endforeach</select>
                </div>
                <div class="ap-field"><label for="d-why"><i class="bx bx-message-rounded-detail"></i>Reason <small>(optional)</small></label><input class="ap-input" id="d-why" name="reason" maxlength="255" placeholder="Annual leave, Hajj, training…"></div>
                <p class="ap-err" id="d-err" hidden></p>
                <button class="ap-btn ap-btn--ok ap-btn--block" type="submit"><i class="bx bx-user-check"></i> Save delegation</button>
            </form>
        </section>

        <div style="display:grid;gap:16px;min-width:0">
            @if ($toMe->isNotEmpty())
                <section class="ap-card">
                    <header class="ap-card__head"><h2 class="ap-card__title"><i class="bx bx-shield-alt-2" style="--c:#1f6283"></i>Covering for others now</h2></header>
                    <table class="ap-table"><tbody>
                        @foreach ($toMe as $d)<tr><td><b>{{ $d->delegator->firstname }} {{ $d->delegator->lastname }}</b><br><span class="ap-muted ap-small">{{ $d->delegator->role?->name }}</span></td><td>until {{ $d->ends_at->format('d M, H:i') }}</td><td>{{ $d->module ? ucfirst($d->module) : 'All services' }}</td></tr>@endforeach
                    </tbody></table>
                </section>
            @endif

            <section class="ap-card">
                <header class="ap-card__head"><h2 class="ap-card__title"><i class="bx bx-user-voice" style="--c:#7c3aed"></i>My delegations</h2></header>
                @if ($mine->isEmpty())
                    <div class="ap-card__body ap-muted">You have not delegated anything.</div>
                @else
                    <div style="overflow-x:auto"><table class="ap-table">
                        <thead><tr><th>Officer</th><th>Period</th><th>Scope</th><th>State</th><th></th></tr></thead>
                        <tbody>
                        @foreach ($mine as $d)
                            @php $live = $d->isInEffect(); $state = $d->revoked_at ? ['idle', 'Ended'] : ($live ? ['ok', 'Active'] : ($d->starts_at->isFuture() ? ['info', 'Scheduled'] : ['idle', 'Expired'])); @endphp
                            <tr>
                                <td><b>{{ $d->delegate->firstname }} {{ $d->delegate->lastname }}</b></td>
                                <td>{{ $d->starts_at->format('d M, H:i') }} → {{ $d->ends_at->format('d M, H:i') }}</td>
                                <td>{{ $d->module ? ucfirst($d->module) : 'All' }}</td>
                                <td><span class="ap-chip ap-chip--{{ $state[0] }}">{{ $state[1] }}</span></td>
                                <td style="text-align:end">@if (!$d->revoked_at && $d->ends_at->isFuture())<button class="ap-btn ap-btn--sm ap-btn--bad" data-revoke="{{ route('approvals.delegations.revoke', $d) }}"><i class="bx bx-stop-circle"></i> End</button>@endif</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table></div>
                @endif
            </section>

            @if ($manager && $all->isNotEmpty())
                <section class="ap-card">
                    <header class="ap-card__head"><h2 class="ap-card__title"><i class="bx bx-globe" style="--c:#d97706"></i>All active and upcoming delegations</h2><span class="ap-small ap-muted">Administrator view</span></header>
                    <div style="overflow-x:auto"><table class="ap-table"><thead><tr><th>From</th><th>To</th><th>Period</th><th></th></tr></thead><tbody>
                        @foreach ($all as $d)<tr><td>{{ $d->delegator->firstname }} {{ $d->delegator->lastname }}</td><td>{{ $d->delegate->firstname }} {{ $d->delegate->lastname }}</td><td>{{ $d->starts_at->format('d M') }} → {{ $d->ends_at->format('d M, H:i') }}</td><td style="text-align:end"><button class="ap-btn ap-btn--sm ap-btn--bad" data-revoke="{{ route('approvals.delegations.revoke', $d) }}"><i class="bx bx-stop-circle"></i> End</button></td></tr>@endforeach
                    </tbody></table></div>
                </section>
            @endif
        </div>
    </div>
</div>

<script src="{{ asset('js/umsc-approvals.js') }}" defer></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const post = (url, body) => fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify(body || {}) }).then(async r => ({ ok: r.ok, data: await r.json().catch(() => ({})) }));
    const done = (msg) => { try { sessionStorage.setItem('ap-toast', msg); } catch (e) {} location.reload(); };

    document.getElementById('ap-deleg-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        const err = document.getElementById('d-err'); err.hidden = true;
        const body = Object.fromEntries(new FormData(e.target).entries());
        if (!body.delegate_id) { err.textContent = 'Choose the officer who will cover for you.'; err.hidden = false; window.apToast?.(err.textContent, true); return; }
        const btn = e.target.querySelector('[type=submit]'); UMSC.busy(btn, true, 'Saving…');
        const { ok, data } = await post("{{ route('approvals.delegations.store') }}", body);
        UMSC.busy(btn, false);
        if (ok && data.success) done(data.message || 'Delegation saved.');
        else { err.textContent = data.message || Object.values(data.errors || {})[0]?.[0] || 'Could not save.'; err.hidden = false; window.apToast?.(err.textContent, true); }
    });
    document.querySelectorAll('[data-revoke]').forEach(b => b.addEventListener('click', async () => {
        const sure = await UMSC.confirm({ title: 'End this delegation?', text: 'Approvals will stop going to your delegate straight away and come back to you.', confirmText: 'End delegation', danger: true });
        if (!sure) return;
        const { ok, data } = await post(b.dataset.revoke);
        if (ok) done(data.message); else window.apToast?.(data.message || 'Could not end it.', true);
    }));
});
</script>
@endsection
