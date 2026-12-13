@props([
    'id',
    'action',
    'steps' => [],
    'draftKey',
    'redirect' => null,
    'summary' => [],
    'submitLabel' => 'Submit application',
    'idLabel' => 'Application ID',
    'appId' => null,
    'mode' => 'create',
    'prefill' => null,
    'paymentModule' => null,
])
{{-- Wizard shell: stepper, sticky right rail (progress, live summary, draft status),
     action bar and an auto-built review step. Pass your <x-form.step> panels as the slot;
     the LAST entry in :steps is the review step and is generated for you.
     Behaviour lives in public/js/umsc-form-kit.js. --}}
@php
    $total = count($steps);
    $isEdit = $mode === 'edit';
    // New applications of a service with a fee end with a mobile money payment (see public/js/umsc-payments.js).
    // The fee shown here is only a display: the server charges the fee set in Payments > Fees.
    $payService = \App\Services\Payments\PaymentService::make();
    $payRequired = ! $isEdit && $paymentModule && $payService->isRequired($paymentModule);
    $payFee = $payRequired ? $payService->fee($paymentModule) : 0;
    if ($payRequired) {
        $submitLabel = 'Pay UGX ' . number_format($payFee) . ' & submit';
    }
@endphp
@if ($payRequired)
    <link rel="stylesheet" href="{{ asset('css/umsc-payments.css') }}?v={{ @filemtime(public_path('css/umsc-payments.css')) }}">
    <script src="{{ asset('js/umsc-payments.js') }}?v={{ @filemtime(public_path('js/umsc-payments.js')) }}" defer></script>
@endif
<div {{ $attributes->class(['uf']) }} data-uf data-mode="{{ $mode }}" data-submit-label="{{ $submitLabel }}"
    data-draft-key="{{ $draftKey }}:{{ auth()->id() }}" data-total="{{ $total }}"
    @if ($redirect) data-redirect="{{ $redirect }}" @endif
    @if ($payRequired)
        data-payment-module="{{ $paymentModule }}" data-payment-amount="{{ $payFee }}"
        data-payment-initiate-url="{{ route('payments.initiate') }}"
        data-payment-status-url="{{ url('/payments/status') }}"
        data-payment-unclaimed-url="{{ route('payments.unclaimed') }}"
    @endif
    data-locations-url="{{ asset('data/uganda-locations.json') }}">

    <nav class="uf-stepper" aria-label="Form steps">
        @foreach ($steps as $i => $s)
            <button type="button" class="uf-step" data-goto="{{ $i + 1 }}">
                <span class="uf-step-dot"><i class="bx {{ $s['icon'] ?? 'bx-circle' }}"></i><b>{{ $i + 1 }}</b></span>
                <span class="uf-step-text"><small>Step {{ $i + 1 }}</small>{{ $s['title'] }}</span>
            </button>
        @endforeach
    </nav>

    <div class="uf-layout">
        <div class="uf-main">
            @if ($isEdit && $prefill)
                <script type="application/json" data-prefill>@json($prefill)</script>
                <div class="uf-alert uf-edit-banner">
                    <i class="bx bx-edit-alt"></i>
                    <div><b>You are editing an existing record</b>
                        <span>Every step is pre-filled. Review, change what is needed, then save on the last step.</span></div>
                </div>
            @endif
            <div class="uf-draft-banner" data-draft-banner hidden>
                <i class="bx bx-history"></i>
                <div><b data-draft-title>You have an unfinished draft</b><span data-draft-when></span></div>
                <button type="button" class="btn btn-sm btn-primary" data-draft-restore>Resume</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-draft-discard>Start a new one</button>
                <a class="btn btn-sm btn-link" href="{{ route('drafts.index') }}">All drafts</a>
            </div>

            <form id="{{ $id }}" method="POST" action="{{ $action }}" enctype="multipart/form-data" novalidate
                autocomplete="off">
                @csrf
                {{ $slot }}
                <div class="uf-panel uf-review" data-step="{{ $total }}" data-title="{{ $steps[$total - 1]['title'] ?? 'Review' }}" hidden>
                    <div class="uf-alert" data-review-alert hidden></div>
                    <div data-review-body></div>
                </div>
            </form>

            <div class="uf-actionbar">
                <button type="button" class="btn btn-outline-secondary" data-prev><i class="bx bx-left-arrow-alt"></i> Back</button>
                <span class="uf-savestate" data-savestate><i class="bx bx-cloud"></i> <span>Draft saves automatically</span></span>
                <button type="button" class="btn btn-primary" data-next>Next <i class="bx bx-right-arrow-alt"></i></button>
                <button type="button" class="btn btn-success" data-submit hidden>
                    <span class="spinner-border spinner-border-sm d-none" aria-hidden="true"></span>
                    <i class="bx bx-check-circle"></i> <span data-submit-text>{{ $submitLabel }}</span>
                </button>
            </div>
        </div>

        <aside class="uf-rail" aria-label="Progress and summary">
            <div class="uf-rail-card">
                <div class="uf-rail-top">
                    <span class="uf-rail-label">Completion</span>
                    <b class="uf-rail-pct" data-pct>0%</b>
                </div>
                <div class="uf-bar"><span data-bar style="width:0%"></span></div>
                <ul class="uf-checklist">
                    @foreach ($steps as $i => $s)
                        <li><button type="button" data-goto="{{ $i + 1 }}" data-check="{{ $i + 1 }}">
                            <i class="bx bx-circle"></i><span>{{ $s['title'] }}</span><em data-check-count></em>
                        </button></li>
                    @endforeach
                </ul>
            </div>

            @if ($summary || $appId)
                <div class="uf-rail-card">
                    <span class="uf-rail-label">Summary</span>
                    @if ($appId)
                        <div class="uf-sum-row"><small>{{ $idLabel }}</small><b>{{ $appId }}</b></div>
                    @endif
                    @foreach ($summary as $label => $names)
                        <div class="uf-sum-row"><small>{{ $label }}</small>
                            <b data-summary="{{ implode(' ', (array) $names) }}">Not entered yet</b></div>
                    @endforeach
                </div>
            @endif

            @unless ($isEdit)
            <div class="uf-rail-card uf-rail-draft">
                <span class="uf-rail-label">Draft</span>
                <p class="mb-2" data-rail-save>Your answers are kept on this device as you type.</p>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-outline-primary" data-draft-now><i class="bx bx-save"></i> Save now</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-draft-clear>Clear</button>
                </div>
                <small class="text-muted d-block mt-2">Photographs are not stored in drafts and must be added again after restoring.</small>
            </div>
            @endunless
        </aside>
    </div>
</div>
