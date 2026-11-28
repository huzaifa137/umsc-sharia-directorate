{{--
    "Action required": what is waiting for this officer's decision.
    Data comes from App\Services\ActionRequired (same numbers as the sidebar badges).

    @include('components.ui.action-required')                         every service the officer decides on
    @include('components.ui.action-required', ['only' => 'nikah'])    one service (module dashboards)
--}}
@php
    $arAll = \App\Services\ActionRequired::items();
    $arItems = isset($only) ? array_intersect_key($arAll, [$only => true]) : $arAll;
    $arPending = (int) array_sum(array_column($arItems, 'pending'));
    $arLate = (int) array_sum(array_column($arItems, 'overdue'));
    $arDays = \App\Services\ActionRequired::OVERDUE_DAYS;
    $canDecide = isset($only)
        ? \App\Services\AccessControl::can($only === 'consultancy' ? 'consultancy.review' : $only . '.approve')
        : (bool) \App\Services\AccessControl::canAny(['nikah.approve', 'divorce.approve', 'inheritance.approve', 'guardianship.approve', 'convert.approve', 'consultancy.review']);
@endphp

@if ($canDecide)
    <link rel="stylesheet" href="{{ asset('css/umsc-action-required.css') }}?v={{ @filemtime(public_path('css/umsc-action-required.css')) }}">

    <section class="ar {{ isset($only) ? 'ar--compact' : '' }} {{ $arPending === 0 ? 'is-clear' : ($arLate > 0 ? 'is-late' : 'is-open') }}" aria-label="Action required">
        <header class="ar-head">
            <span class="ar-head-ico"><i class="bx {{ $arPending === 0 ? 'bx-check-shield' : 'bx-bell' }}" aria-hidden="true"></i></span>
            <div class="ar-head-tx">
                <h2>Action required</h2>
                <p>
                    @if ($arPending === 0)
                        You are all caught up. Nothing is waiting for your decision.
                    @else
                        {{ number_format($arPending) }} {{ \Illuminate\Support\Str::plural('application', $arPending) }} awaiting your decision
                        @if ($arLate > 0)
                            &middot; <b class="late">{{ number_format($arLate) }} waiting {{ $arDays }}+ days</b>
                        @endif
                    @endif
                </p>
            </div>
            @if ($arPending > 0)
                <span class="ar-count" aria-hidden="true">{{ \App\Services\ActionRequired::badge($arPending) }}</span>
            @endif
        </header>

        @if ($arPending > 0)
            <div class="ar-grid">
                @foreach ($arItems as $it)
                    <a class="ar-card {{ $it['overdue'] > 0 ? 'is-late' : '' }}" href="{{ $it['url'] }}" style="--mod: {{ $it['color'] }}">
                        <span class="ar-ico"><i class="bx {{ $it['icon'] }}" aria-hidden="true"></i></span>
                        <span class="ar-body">
                            <span class="ar-name">{{ $it['label'] }}</span>
                            <span class="ar-meta">
                                @if ($it['overdue'] > 0)
                                    <em class="late">{{ number_format($it['overdue']) }} overdue</em>
                                @endif
                                <span>Oldest waiting {{ $it['oldest_days'] }} {{ \Illuminate\Support\Str::plural('day', $it['oldest_days']) }}</span>
                            </span>
                        </span>
                        <span class="ar-num">{{ number_format($it['pending']) }}</span>
                        <i class="bx bx-chevron-right ar-go" aria-hidden="true"></i>
                    </a>
                @endforeach
            </div>
        @endif
    </section>
@endif
