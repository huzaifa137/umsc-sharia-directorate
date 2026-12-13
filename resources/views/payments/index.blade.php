@extends('layouts.app')

{{--
    Payments (UMSC360): wallet, collections, fees and withdrawals.
    Permissions: payments.view (see), payments.manage (set fees), payments.withdraw (request withdrawals).
    Wallet and withdrawals are read live from UMSC360 through this app's server (the key never reaches the browser);
    the collections table is our own record of every fee paid, with the application each one paid for.
--}}
@section('content')
    @php
        $tab = in_array(request('tab'), ['collections', 'fees', 'withdrawals'], true) ? request('tab') : 'collections';
        $hasFilters = collect($filters)->filter()->isNotEmpty();
        $badge = ['success' => 's-done', 'pending' => 's-pending', 'failed' => 's-rejected'];
        $cssV = @filemtime(public_path('css/umsc-module-list.css'));
    @endphp

    <link rel="stylesheet" href="{{ asset('css/umsc-module-list.css') }}?v={{ $cssV }}">
    <style>
        .ml .pay-stat { border: 1px solid var(--hair); border-radius: 16px; padding: 16px 18px; background: #fff; height: 100%; box-shadow: 0 10px 30px -24px rgba(16, 35, 26, .5); }
        .ml .pay-stat small { color: var(--muted); display: block; font-size: 12px; font-weight: 600; }
        .ml .pay-stat b { font-size: 1.4rem; font-weight: 800; color: var(--ink); font-variant-numeric: tabular-nums; }
        .ml .pay-mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .82rem; }
        .ml .btn-primary, .ml .btn-success { background: var(--g800); border-color: var(--g800); color: #fff; }
        .ml .btn-primary:hover, .ml .btn-success:hover { background: var(--g600); border-color: var(--g600); color: #fff; }
        .ml .ml-card .table > :not(caption) > * > * { box-shadow: none; }
        .ml .ml-card .card-body, .ml .ml-card form.card-body { border-bottom: 1px solid var(--hair); background: #fff; }
        dialog.pay-dlg { border: 0; border-radius: 16px; padding: 0; width: min(520px, 94vw); box-shadow: 0 24px 60px rgba(0, 0, 0, .3); }
        dialog.pay-dlg::backdrop { background: rgba(10, 30, 20, .55); }
        .pay-dlg form { padding: 22px; }
        .pay-dlg label { font-size: .82rem; font-weight: 600; margin-bottom: 4px; }
        .pay-fieldmsg { color: #b91c1c; font-size: .8rem; }
    </style>

    <div class="container-xxl flex-grow-1 container-p-y">
        <div class="ml" style="--mod: #136a3b">

        {{-- ============ HERO ============ --}}
        <section class="ml-hero" aria-label="Payments">
            <div class="ml-hero-grid">
                <div>
                    <nav class="ml-crumbs" aria-label="Breadcrumb">
                        <a href="{{ route('user.dashboard') }}">Dashboard</a><i class="bx bx-chevron-right"></i>
                        <span>Payments</span>
                    </nav>
                    <h1 class="ml-title"><i class="bx bx-wallet ml-title-ico" aria-hidden="true"></i>Payments</h1>
                    <p class="ml-lede">Application fees collected by mobile money, the department wallet and withdrawals.</p>
                    <div class="ml-hero-actions">
                        @if ($canWithdraw)
                            <button type="button" class="ml-btn ml-btn--gold" id="open-withdraw"><i class="bx bx-up-arrow-circle"></i>Withdraw funds</button>
                        @endif
                        <a href="{{ route('payments.index', ['tab' => 'collections']) }}" class="ml-btn"><i class="bx bx-receipt"></i>Collections</a>
                        <a href="{{ route('payments.index', ['tab' => 'withdrawals']) }}" class="ml-btn"><i class="bx bx-transfer"></i>Withdrawals</a>
                    </div>
                </div>

                <div class="ml-stats" id="wallet-row">
                    <div class="ml-stat is-on"><i class="bx bx-wallet ml-stat-ico t-all"></i><div><b data-w="available_balance">...</b><span>Available balance</span></div></div>
                    <div class="ml-stat"><i class="bx bx-coin-stack ml-stat-ico t-green"></i><div><b data-w="balance">...</b><span>Wallet balance</span></div></div>
                    <div class="ml-stat"><i class="bx bx-time-five ml-stat-ico t-amber"></i><div><b data-w="pending_withdrawals">...</b><span>Pending withdrawals</span></div></div>
                    <div class="ml-stat"><i class="bx bx-transfer-alt ml-stat-ico t-all"></i><div><b data-w="totals">...</b><span>Total collected / withdrawn</span></div></div>
                </div>
            </div>
        </section>

        @if (! $configured)
            <div class="alert alert-danger"><b>Payments are not configured.</b> Add <code>UMSC360_KEY=&lt;your key&gt;</code> to <code>.env</code>, then run <code>php artisan config:clear</code>. Until then, officers cannot pay and applications that require a fee cannot be submitted.</div>
        @endif

        @if (session('status'))
            <div class="alert alert-success">{{ session('status') }}</div>
        @endif

        <div class="small text-muted mb-3" id="wallet-note">Reading the wallet from UMSC360...</div>

        {{-- ============ OUR OWN NUMBERS ============ --}}
        <div class="row g-3 mb-4">
            <div class="col-6 col-lg-2"><div class="pay-stat"><small>Collected (this system)</small><b>{{ number_format($stats['collected']) }}</b></div></div>
            <div class="col-6 col-lg-2"><div class="pay-stat"><small>Collected today</small><b>{{ number_format($stats['today']) }}</b></div></div>
            <div class="col-4 col-lg-2"><div class="pay-stat"><small>Successful</small><b>{{ number_format($stats['successful']) }}</b></div></div>
            <div class="col-4 col-lg-2"><div class="pay-stat"><small>Pending</small><b>{{ number_format($stats['pending']) }}</b></div></div>
            <div class="col-4 col-lg-2"><div class="pay-stat"><small>Failed</small><b>{{ number_format($stats['failed']) }}</b></div></div>
            <div class="col-12 col-lg-2"><div class="pay-stat" title="Paid but not yet used for an application"><small>Paid, not yet used</small><b>{{ number_format($stats['unused']) }}</b></div></div>
        </div>

        <div class="ml-bar">
            <nav class="ml-tabs" aria-label="Payments sections">
                @foreach (['collections' => 'Collections', 'fees' => 'Fees', 'withdrawals' => 'Withdrawals'] as $key => $label)
                    <a class="ml-tab {{ $tab === $key ? 'is-on' : '' }}" href="{{ route('payments.index', ['tab' => $key]) }}">{{ $label }}</a>
                @endforeach
            </nav>
        </div>

        {{-- ============ COLLECTIONS ============ --}}
        @if ($tab === 'collections')
            <div class="ml-card">
                <div class="ml-card-head"><b>Collections</b><span>{{ number_format($payments->total()) }} {{ \Illuminate\Support\Str::plural('record', $payments->total()) }}</span></div>
                <form class="card-body row g-2 align-items-end" method="GET" action="{{ route('payments.index') }}">
                    <input type="hidden" name="tab" value="collections">
                    <div class="col-12 col-md-3"><label class="form-label small mb-1">Search</label>
                        <input class="form-control" type="search" name="q" value="{{ $filters['q'] }}" maxlength="100" placeholder="Reference, payer, phone or application ID"></div>
                    <div class="col-6 col-md-2"><label class="form-label small mb-1">Status</label>
                        <select class="form-select" name="status"><option value="">Any</option>
                            @foreach (['success' => 'Successful', 'pending' => 'Pending', 'failed' => 'Failed'] as $v => $l)<option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>@endforeach
                        </select></div>
                    <div class="col-6 col-md-2"><label class="form-label small mb-1">Service</label>
                        <select class="form-select" name="module"><option value="">Any</option>
                            @foreach ($modules as $v => $l)<option value="{{ $v }}" @selected($filters['module'] === $v)>{{ $l }}</option>@endforeach
                        </select></div>
                    <div class="col-6 col-md-2"><label class="form-label small mb-1">From</label><input class="form-control" type="date" name="date_from" value="{{ $filters['date_from'] }}"></div>
                    <div class="col-6 col-md-2"><label class="form-label small mb-1">To</label><input class="form-control" type="date" name="date_to" value="{{ $filters['date_to'] }}"></div>
                    <div class="col-12 col-md-1 d-grid"><button class="btn btn-primary">Filter</button></div>
                </form>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 ml-table">
                        <thead><tr><th>Date</th><th>Service</th><th>Payer</th><th class="text-end">Amount (UGX)</th><th>Status</th><th>Reference</th><th>Application</th><th></th></tr></thead>
                        <tbody>
                        @forelse ($payments as $p)
                            <tr>
                                <td class="text-nowrap">{{ $p->created_at->format('d M Y H:i') }}<div class="small text-muted">by {{ trim(($p->initiator->firstname ?? '') . ' ' . ($p->initiator->lastname ?? '')) ?: 'unknown' }}</div></td>
                                <td>{{ $p->moduleLabel() }}</td>
                                <td>{{ $p->payer_name }}<div class="small text-muted">{{ $p->phone_number }} {{ $p->network ? '· ' . strtoupper($p->network) : '' }}</div></td>
                                <td class="text-end">{{ number_format($p->amount) }}</td>
                                <td>
                                    <span class="ml-pill {{ $badge[$p->status] ?? 's-other' }}">{{ ucfirst($p->status) }}</span>
                                    @if ($p->status === 'failed' && $p->failure_reason)<div class="small text-muted" style="max-width:220px">{{ $p->failure_reason }}</div>@endif
                                </td>
                                <td class="pay-mono">{{ $p->reference ?? '—' }}</td>
                                <td>
                                    @if ($p->application_id)
                                        <span class="pay-mono">{{ $p->application_id }}</span>
                                    @elseif ($p->status === 'success')
                                        <span class="badge bg-label-info">Paid, not used yet</span>
                                    @else — @endif
                                </td>
                                <td class="text-end">@if ($p->status === 'pending')<button type="button" class="btn btn-sm btn-outline-secondary" data-recheck="{{ route('payments.recheck', $p) }}">Check now</button>@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center text-muted py-5">{{ $hasFilters ? 'No payments match these filters.' : 'No payments yet. They appear here as officers pay application fees.' }}</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($payments->hasPages())<div class="ml-foot">{{ $payments->links('pagination::bootstrap-5') }}</div>@endif
            </div>
        @endif

        {{-- ============ FEES ============ --}}
        @if ($tab === 'fees')
            <div class="ml-card">
                <div class="card-body">
                    <p class="text-muted">Every new application must be paid for before it is submitted and sent into its approval chain. Set the fee for each service, or switch payment off for a service. Fees are whole shillings, minimum UGX {{ number_format(\App\Models\PaymentSetting::MIN_AMOUNT) }}. Changing a fee affects new payments only.</p>
                    @if (! $canManage)<div class="alert alert-warning">You can view fees but not change them.</div>@endif
                    <form id="fees-form">
                        <div class="table-responsive">
                            <table class="table align-middle ml-table">
                                <thead><tr><th>Service</th><th style="width:240px">Fee (UGX)</th><th style="width:140px">Payment required</th></tr></thead>
                                <tbody>
                                @foreach ($modules as $key => $label)
                                    @php $row = $settings[$key] ?? null; @endphp
                                    <tr>
                                        <td><b>{{ $label }}</b></td>
                                        <td><input type="number" min="{{ \App\Models\PaymentSetting::MIN_AMOUNT }}" max="50000000" step="1" class="form-control" name="settings[{{ $key }}][amount]" value="{{ $row->amount ?? 500 }}" @disabled(! $canManage)></td>
                                        <td><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="settings[{{ $key }}][enabled]" value="1" @checked($row?->enabled ?? true) @disabled(! $canManage)></div></td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                        <div id="fees-msg" class="small mb-2"></div>
                        @if ($canManage)<button type="submit" class="btn btn-primary" id="fees-save">Save fees</button>@endif
                    </form>
                </div>
            </div>
        @endif

        {{-- ============ WITHDRAWALS (live from UMSC360) ============ --}}
        @if ($tab === 'withdrawals')
            <div class="ml-card">
                <div class="card-body">
                    <p class="text-muted">Withdrawal requests are approved by UMSC360 administrators and confirmed by SMS to the department's registered numbers. Until approved, the amount is reserved.</p>
                    <div class="table-responsive">
                        <table class="table align-middle ml-table" id="wd-table">
                            <thead><tr><th>Requested</th><th>Reference</th><th>Method / destination</th><th class="text-end">Amount (UGX)</th><th>Status</th></tr></thead>
                            <tbody><tr><td colspan="5" class="text-center text-muted py-4">Loading...</td></tr></tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endif
        </div>
    </div>

    {{-- ============ WITHDRAW DIALOG ============ --}}
    @if ($canWithdraw)
        <dialog class="pay-dlg" id="wd-dialog">
            <form id="wd-form" method="dialog" novalidate>
                <h5 class="mb-1">Withdraw funds</h5>
                <p class="text-muted small">Minimum UGX 1,000,000, up to the available balance. The request is created as pending until UMSC360 approves it.</p>
                <div class="mb-3"><label for="wd-amount">Amount (UGX)</label><input class="form-control" type="number" id="wd-amount" name="amount" min="1000000" step="1" required><div class="pay-fieldmsg" data-err="amount"></div></div>
                <div class="mb-3"><label for="wd-method">Pay out to</label>
                    <select class="form-select" id="wd-method" name="method"><option value="mobile">Mobile money</option><option value="bank">Bank account</option></select></div>
                <div id="wd-mobile" class="mb-3"><label for="wd-phone">Mobile money number</label><input class="form-control" id="wd-phone" name="phone_number" placeholder="07XX XXX XXX"><div class="pay-fieldmsg" data-err="phone_number"></div></div>
                <div id="wd-bank" hidden>
                    <div class="mb-2"><label>Bank name</label><input class="form-control" name="bank_details[bank_name]"></div>
                    <div class="mb-2"><label>Account name</label><input class="form-control" name="bank_details[account_name]"></div>
                    <div class="mb-2"><label>Account number</label><input class="form-control" name="bank_details[account_number]"></div>
                    <div class="row g-2 mb-2"><div class="col"><label>Branch (optional)</label><input class="form-control" name="bank_details[branch]"></div><div class="col"><label>SWIFT (optional)</label><input class="form-control" name="bank_details[swift_code]"></div></div>
                    <div class="pay-fieldmsg" data-err="bank_details"></div>
                </div>
                <div class="mb-3"><label for="wd-narr">Narration (optional)</label><input class="form-control" id="wd-narr" name="narration" maxlength="150"></div>
                <div class="mb-3"><label for="wd-pass">Your password (to confirm)</label><input class="form-control" type="password" id="wd-pass" name="password" autocomplete="current-password" required><div class="pay-fieldmsg" data-err="password"></div></div>
                <div class="pay-fieldmsg mb-2" id="wd-msg"></div>
                <div class="d-flex justify-content-end gap-2">
                    <button type="button" class="btn btn-outline-secondary" id="wd-cancel">Cancel</button>
                    <button type="submit" class="btn btn-success" id="wd-go">Request withdrawal</button>
                </div>
            </form>
        </dialog>
    @endif

    <script>
        (function () {
            var csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
            var ugx = function (n) { return Number(n || 0).toLocaleString('en-UG'); };
            var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };
            var api = function (url, opts) {
                opts = opts || {};
                opts.credentials = 'same-origin';
                opts.headers = Object.assign({ 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' }, opts.headers || {});
                opts.loader = false;
                return fetch(url, opts).then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, status: r.status, json: j }; }); });
            };
            var urls = {
                wallet: "{{ route('payments.wallet') }}",
                withdrawals: "{{ route('payments.withdrawals') }}",
                settings: "{{ route('payments.settings') }}",
                withdraw: "{{ route('payments.withdraw') }}"
            };

            /* Wallet */
            function loadWallet() {
                api(urls.wallet).then(function (r) {
                    var note = document.getElementById('wallet-note');
                    if (!r.ok || !r.json.wallet) { note.textContent = r.json.message || 'Could not read the wallet from UMSC360.'; note.className = 'small text-danger mb-4'; document.querySelectorAll('[data-w]').forEach(function (e) { e.textContent = '—'; }); return; }
                    var w = r.json.wallet;
                    document.querySelectorAll('[data-w]').forEach(function (e) {
                        var k = e.dataset.w;
                        e.textContent = k === 'totals' ? ugx(w.total_collected) + ' / ' + ugx(w.total_withdrawn) : ugx(w[k]);
                    });
                    note.textContent = 'Wallet ' + (w.wallet_number || '') + ' · minimum withdrawal UGX ' + ugx(w.minimum_withdrawal) + ' · updated ' + (w.updated_at ? new Date(w.updated_at).toLocaleString() : 'just now');
                    note.className = 'small text-muted mb-4';
                    window.__available = w.available_balance;
                });
            }
            loadWallet();

            /* Re-check a pending collection */
            document.querySelectorAll('[data-recheck]').forEach(function (b) {
                b.addEventListener('click', function () {
                    b.disabled = true; b.textContent = 'Checking...';
                    api(b.dataset.recheck, { method: 'POST' }).then(function () { location.reload(); });
                });
            });

            /* Fees */
            var fees = document.getElementById('fees-form');
            if (fees) fees.addEventListener('submit', function (e) {
                e.preventDefault();
                var msg = document.getElementById('fees-msg'), btn = document.getElementById('fees-save');
                if (!btn) return;
                btn.disabled = true; msg.textContent = '';
                api(urls.settings, { method: 'POST', body: new FormData(fees) }).then(function (r) {
                    btn.disabled = false;
                    msg.className = 'small mb-2 ' + (r.ok ? 'text-success' : 'text-danger');
                    msg.textContent = r.ok ? 'Fees saved. New applications will use them straight away.' : (r.json.message || 'Could not save the fees.');
                });
            });

            /* Withdrawals list */
            var wd = document.getElementById('wd-table');
            if (wd) api(urls.withdrawals).then(function (r) {
                var tb = wd.querySelector('tbody');
                if (!r.ok) { tb.innerHTML = '<tr><td colspan="5" class="text-center text-danger py-4">' + esc(r.json.message || 'Could not load withdrawals.') + '</td></tr>'; return; }
                var rows = r.json.withdrawals || [];
                if (!rows.length) { tb.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-4">No withdrawals yet.</td></tr>'; return; }
                var cls = { success: 'bg-label-success', pending: 'bg-label-warning', failed: 'bg-label-danger' };
                tb.innerHTML = rows.map(function (w) {
                    var d = w.destination || {}, dest = d.phone_number ? d.phone_number : (d.bank ? (d.bank.bank_name + ' · ' + d.bank.account_number) : '');
                    return '<tr><td class="text-nowrap">' + esc(w.created_at ? new Date(w.created_at).toLocaleString() : '') + '</td>'
                        + '<td class="pay-mono">' + esc(w.reference) + '</td>'
                        + '<td>' + esc((w.method || '').toUpperCase()) + '<div class="small text-muted">' + esc(dest) + '</div></td>'
                        + '<td class="text-end">' + ugx(w.amount) + '</td>'
                        + '<td><span class="badge ' + (cls[w.status] || 'bg-label-secondary') + '">' + esc(w.status) + '</span></td></tr>';
                }).join('');
            });

            /* Withdraw dialog */
            var dlg = document.getElementById('wd-dialog');
            if (dlg) {
                var form = document.getElementById('wd-form'), msg = document.getElementById('wd-msg'), go = document.getElementById('wd-go');
                var method = document.getElementById('wd-method');
                var sync = function () { document.getElementById('wd-mobile').hidden = method.value !== 'mobile'; document.getElementById('wd-bank').hidden = method.value !== 'bank'; };
                method.addEventListener('change', sync); sync();
                document.getElementById('open-withdraw').addEventListener('click', function () { form.reset(); sync(); msg.textContent = ''; dlg.showModal(); });
                document.getElementById('wd-cancel').addEventListener('click', function () { dlg.close(); });
                form.addEventListener('submit', function (e) {
                    e.preventDefault();
                    form.querySelectorAll('[data-err]').forEach(function (x) { x.textContent = ''; });
                    msg.textContent = '';
                    var amount = Number(form.amount.value);
                    if (!window.confirm('Request a withdrawal of UGX ' + ugx(amount) + '?')) return;
                    go.disabled = true; go.textContent = 'Sending...';
                    api(urls.withdraw, { method: 'POST', body: new FormData(form) }).then(function (r) {
                        go.disabled = false; go.textContent = 'Request withdrawal';
                        if (r.ok && r.json.success) { dlg.close(); window.location.href = "{{ route('payments.index', ['tab' => 'withdrawals']) }}"; return; }
                        var errs = r.json.errors || {};
                        Object.keys(errs).forEach(function (k) { var t = form.querySelector('[data-err="' + k.split('.')[0] + '"]'); if (t) t.textContent = errs[k][0]; });
                        msg.textContent = r.json.message || 'The withdrawal could not be requested.';
                        if (r.json.available_balance != null) msg.textContent += ' Available: UGX ' + ugx(r.json.available_balance) + '.';
                    }).catch(function () { go.disabled = false; go.textContent = 'Request withdrawal'; msg.textContent = 'Could not reach the server.'; });
                });
            }
        })();
    </script>
@endsection
