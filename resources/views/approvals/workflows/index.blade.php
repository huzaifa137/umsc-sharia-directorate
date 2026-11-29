@extends('layouts.app')

@section('content')
<link rel="stylesheet" href="{{ asset('css/umsc-approvals.css') }}">

@php
    $modColor = ['nikah' => '#136a3b', 'divorce' => '#a8870a', 'inheritance' => '#2f7fa3', 'guardianship' => '#8a5a9e', 'convert' => '#d9722b', 'consultancy' => '#5d6b62'];
    $wfStats = [
        ['label' => 'Chains in use', 'value' => collect($cards)->where('exists', true)->where('active', true)->count(), 'icon' => 'bx-git-branch', 'tone' => 'green'],
        ['label' => 'Unpublished drafts', 'value' => collect($cards)->where('has_draft', true)->count(), 'icon' => 'bx-edit-alt', 'tone' => 'amber'],
        ['label' => 'Cases in progress', 'value' => collect($cards)->sum('in_flight'), 'icon' => 'bx-hourglass', 'tone' => 'all'],
    ];
@endphp
<div class="container-xxl flex-grow-1 container-p-y ap dz">
    <x-ui.hero title="Approval workflows" lede="Decide who approves what, in which order, for every service. Changes are versioned and never disturb a case already in progress."
        :crumbs="['Dashboard' => route('user.dashboard'), 'Approvals' => route('approvals.inbox'), 'Workflows' => null]" icon="bx-git-branch" color="#136a3b" :stats="$wfStats" />

    <div class="dz-cards">
        @foreach ($cards as $c)
            <article class="dz-card" style="--mod: {{ $modColor[$c['module']] ?? '#136a3b' }}">
                <div class="dz-card__head">
                    <span class="dz-card__icon"><i class="bx {{ $c['icon'] }}"></i></span>
                    <div style="flex:1;min-width:0">
                        <h2 class="dz-card__name">{{ $c['label'] }}</h2>
                        <div class="dz-card__meta">
                            @if ($c['exists']) Version {{ $c['version'] }} · {{ $c['in_flight'] }} in progress · updated {{ $c['updated'] }} @else Not set up yet @endif
                        </div>
                    </div>
                    @if ($c['exists'])
                        <label class="dz-switch" title="{{ $c['active'] ? 'Approval chain is ON' : 'Approval chain is OFF' }}">
                            <input type="checkbox" role="switch" data-toggle="{{ route('approvals.workflows.toggle', $c['module']) }}" @checked($c['active']) aria-label="Use the approval chain for {{ $c['label'] }}"><i></i>
                        </label>
                    @endif
                </div>

                @if ($c['exists'])
                    <div class="dz-mini" aria-label="Chain">
                        @foreach ($c['steps'] as $i => $s)
                            @if ($i)<i class="bx bx-chevron-right" aria-hidden="true"></i>@endif
                            <span title="{{ $s['name'] }}">{{ $s['who'] }}@if ($s['quorum'] > 1) ×{{ $s['quorum'] }}@endif</span>
                        @endforeach
                    </div>
                    <div class="dz-card__foot">
                        <a href="{{ route('approvals.workflows.designer', $c['module']) }}" class="ap-btn ap-btn--ok"><i class="bx bx-edit-alt"></i> {{ $c['has_draft'] ? 'Continue draft' : 'Edit chain' }}</a>
                        @if ($c['has_draft'])<span class="ap-chip ap-chip--warn">Unpublished draft</span>@endif
                        @if (!$c['active'])<span class="ap-chip ap-chip--idle">Off: decided directly</span>@endif
                    </div>
                @else
                    <p class="ap-muted ap-small" style="margin:0">Run <code>php artisan approvals:install</code> to create it.</p>
                @endif
            </article>
        @endforeach
    </div>

    <section class="ap-card" style="margin-block-start:24px">
        <header class="ap-card__head"><div><h2 class="ap-card__title"><i class="bx bx-message-rounded-detail" style="--c:#7c3aed"></i>Reasons</h2><p class="ap-muted ap-small" style="margin:2px 0 0">What officers pick from when they send back, reject or cancel. Old decisions keep their original wording.</p></div></header>
        <div class="ap-card__body dz-reasons">
            @foreach (['return' => ['Send back', 'bx-undo'], 'reject' => ['Reject', 'bx-x-circle'], 'cancel' => ['Cancel', 'bx-block']] as $type => [$label, $reasonIcon])
                <div data-reasons="{{ $type }}">
                    <h3 style="font:600 .8rem var(--sans);letter-spacing:.06em;text-transform:uppercase;color:var(--ap-muted);margin:0 0 6px"><i class="bx {{ $reasonIcon }}"></i>{{ $label }}</h3>
                    @foreach ($reasons[$type] ?? [] as $r)
                        <div class="dz-reason {{ $r->is_active ? '' : 'is-off' }}" data-id="{{ $r->id }}">
                            <span>{{ $r->label }}@if ($r->requires_comment) <small class="ap-muted">· note required</small>@endif</span>
                            @if ($r->is_active)<button class="ap-btn ap-btn--sm ap-btn--ghost" data-remove="{{ route('approvals.reasons.delete', $r) }}" aria-label="Switch off {{ $r->label }}"><i class="bx bx-trash"></i></button>@endif
                        </div>
                    @endforeach
                    <form class="ap-reason-add" data-type="{{ $type }}" style="display:flex;gap:6px;margin-block-start:10px">
                        <input class="ap-input" name="label" placeholder="Add a reason…" maxlength="160" aria-label="New {{ $label }} reason">
                        <button class="ap-btn ap-btn--sm"><i class="bx bx-plus"></i></button>
                    </form>
                </div>
            @endforeach
        </div>
    </section>
</div>

<script src="{{ asset('js/umsc-approvals.js') }}" defer></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const call = (url, method, body) => fetch(url, { method, headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf }, body: body ? JSON.stringify(body) : undefined }).then(async r => ({ ok: r.ok, data: await r.json().catch(() => ({})) }));
    const reload = (m) => { try { sessionStorage.setItem('ap-toast', m); } catch (e) {} location.reload(); };

    document.querySelectorAll('[data-toggle]').forEach(cb => cb.addEventListener('change', async () => {
        const { ok, data } = await call(cb.dataset.toggle, 'POST', { active: cb.checked });
        if (ok) reload(data.message); else { cb.checked = !cb.checked; window.apToast?.(data.message || 'Could not change it.', true); }
    }));
    document.querySelectorAll('[data-remove]').forEach(b => b.addEventListener('click', async () => { const { ok } = await call(b.dataset.remove, 'DELETE'); if (ok) reload('Reason switched off.'); }));
    document.querySelectorAll('.ap-reason-add').forEach(f => f.addEventListener('submit', async (e) => {
        e.preventDefault();
        const label = f.label.value.trim(); if (!label) return;
        const { ok, data } = await call("{{ route('approvals.reasons.save') }}", 'POST', { type: f.dataset.type, label, requires_comment: f.dataset.type !== 'cancel' });
        if (ok) reload('Reason added.'); else window.apToast?.(data.message || 'Could not add it.', true);
    }));
});
</script>
@endsection
