@php
    // Group visibility: a heading only renders when the officer can see at least one item under it.
    $showServices = \App\Services\AccessControl::canAny([
        'nikah.view', 'divorce.view', 'inheritance.view', 'guardianship.view', 'convert.view', 'consultancy.view',
    ]);
    $showReports = \App\Services\AccessControl::canAny([
        'nikah.view', 'divorce.view', 'inheritance.view', 'guardianship.view', 'convert.view', 'consultancy.view',
    ]);
    $showBin = \App\Services\AccessControl::canAny(['nikah.delete', 'divorce.delete', 'inheritance.delete', 'convert.delete', 'guardianship.delete', 'consultancy.delete']);
    $showRecords = $showReports || $showBin || \App\Services\AccessControl::canAny(['certificates.view', 'fatwa.view', 'bulk_import.view']);
    $showAdmin = \App\Services\AccessControl::canAny(['users.view', 'roles.view', 'activity_logs.view']);
    $showComms = \App\Services\AccessControl::can('chat.view');

    // Work waiting for THIS officer (applications pending their decision), one entry per service they can decide on.
    $ar = \App\Services\ActionRequired::items();
    $arTotal = \App\Services\ActionRequired::total();
    $arBadge = fn (string $k) => isset($ar[$k])
        ? '<span class="s-badge" title="' . $ar[$k]['pending'] . ' awaiting your decision">' . \App\Services\ActionRequired::badge($ar[$k]['pending']) . '</span>'
        : '';
    // "Pending approval" is the status-0 list; "All applications" must not light up while it is open.
    $onList = fn (string $m, bool $pending) => request()->routeIs($m . '.status.applications') && ((int) request()->route('statusId') === 0) === $pending;
@endphp
<aside id="layout-menu" class="layout-menu menu-vertical menu bg-menu-theme" aria-label="Main navigation">

    <div class="app-brand demo">
        <div class="s-brand">
            <a href="{{ route('user.dashboard') }}" class="s-brand-badge" aria-label="Directorate of Sharia, dashboard">
                <img src="{{ asset('asset/images/logo.png') }}" alt="">
            </a>
            <a href="{{ route('user.dashboard') }}" class="s-brand-text" aria-label="Directorate of Sharia, dashboard">
                <strong data-menu-label>Directorate of Sharia</strong>
                <span data-menu-label>Uganda Muslim Supreme Council</span>
            </a>
            <a href="javascript:void(0);" class="layout-menu-toggle menu-link s-brand-toggle" aria-label="Toggle menu">
                <i class="bx menu-toggle-icon fs-4 d-none d-xl-block align-middle"></i>
                <i class="bx bx-x bx-sm d-xl-none d-block align-middle"></i>
            </a>
        </div>
        <hr class="s-brand-rule">
    </div>

    <ul class="menu-inner py-1">

        {{-- ============ OVERVIEW ============ --}}
        <li class="menu-header small text-uppercase"><span class="menu-header-text" data-menu-label>Overview</span></li>
        <li class="menu-item {{ request()->routeIs('user.dashboard') ? 'active' : '' }}">
            <a href="{{ route('user.dashboard') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-home"></i>
                <div data-menu-label>Dashboard</div>
                @if ($arTotal > 0)
                    <span class="s-badge" title="{{ $arTotal }} awaiting your decision">{{ \App\Services\ActionRequired::badge($arTotal) }}</span>
                @endif
            </a>
        </li>

        @can_permission('approvals.view')
        @php $apWaiting = \App\Services\Approvals\ApprovalAccess::awaitingCount(\App\Services\AccessControl::user()); @endphp
        <li class="menu-item {{ request()->routeIs('approvals.*') ? 'active' : '' }}">
            <a href="{{ route('approvals.inbox') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-git-merge"></i>
                <div>Approvals</div>
                @if ($apWaiting > 0)
                    <span class="s-badge" title="{{ $apWaiting }} waiting for your decision">{{ \App\Services\ActionRequired::badge($apWaiting) }}</span>
                @endif
            </a>
        </li>
        @endcan_permission

        @if ($showServices)
        <li class="menu-item {{ request()->routeIs('drafts.index') ? 'active' : '' }}">
            <a href="{{ route('drafts.index') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-edit"></i>
                <div data-menu-label>My drafts</div>
                <span class="badge bg-warning rounded-pill ms-auto" data-drafts-badge hidden></span>
            </a>
        </li>
        @endif

        {{-- ============ SERVICES ============ --}}
        @if ($showServices)
            <li class="menu-header small text-uppercase"><span class="menu-header-text" data-menu-label>Services</span></li>
        @endif

        @can_permission('nikah.view')
        <li class="menu-item {{ request()->routeIs('nikah.*') || request()->routeIs('landing.nikah') ? 'active open' : '' }}">
            <a href="javascript:void(0);" class="menu-link menu-toggle">
                <i class="menu-icon tf-icons bx bx-heart-circle"></i>
                <div data-menu-label>Nikah</div>
                {!! $arBadge('nikah') !!}
            </a>
            <ul class="menu-sub">
                <li class="menu-item {{ request()->routeIs('nikah.dashboard') ? 'active' : '' }}">
                    <a href="{{ route('nikah.dashboard') }}" class="menu-link"><div data-menu-label>Dashboard</div></a>
                </li>
                @can_permission('nikah.create')
                <li class="menu-item {{ request()->routeIs('landing.nikah') ? 'active' : '' }}">
                    <a href="{{ route('landing.nikah') }}" class="menu-link"><div data-menu-label>New Nikah application</div></a>
                </li>
                @endcan_permission
                <li class="menu-item {{ $onList('nikah', false) ? 'active' : '' }}">
                    <a href="{{ route('nikah.status.applications', 100) }}" class="menu-link"><div data-menu-label>All applications</div></a>
                </li>
                @can_permission('nikah.approve')
                <li class="menu-item {{ $onList('nikah', true) ? 'active' : '' }}">
                    <a href="{{ route('nikah.status.applications', 0) }}" class="menu-link">
                        <div data-menu-label>Pending approval</div>
                        {!! $arBadge('nikah') !!}
                    </a>
                </li>
                @endcan_permission
            </ul>
        </li>
        @endcan_permission

        @can_permission('divorce.view')
        <li class="menu-item {{ request()->routeIs('divorce.*') ? 'active open' : '' }}">
            <a href="javascript:void(0);" class="menu-link menu-toggle">
                <i class="menu-icon tf-icons bx bx-unlink"></i>
                <div data-menu-label>Divorce</div>
                {!! $arBadge('divorce') !!}
            </a>
            <ul class="menu-sub">
                <li class="menu-item {{ request()->routeIs('divorce.dashboard') ? 'active' : '' }}">
                    <a href="{{ route('divorce.dashboard') }}" class="menu-link"><div data-menu-label>Dashboard</div></a>
                </li>
                @can_permission('divorce.create')
                <li class="menu-item {{ request()->routeIs('divorce.application') ? 'active' : '' }}">
                    <a href="{{ route('divorce.application') }}" class="menu-link"><div data-menu-label>New divorce application</div></a>
                </li>
                @endcan_permission
                <li class="menu-item {{ $onList('divorce', false) ? 'active' : '' }}">
                    <a href="{{ route('divorce.status.applications', 100) }}" class="menu-link"><div data-menu-label>All applications</div></a>
                </li>
                @can_permission('divorce.approve')
                <li class="menu-item {{ $onList('divorce', true) ? 'active' : '' }}">
                    <a href="{{ route('divorce.status.applications', 0) }}" class="menu-link">
                        <div data-menu-label>Pending approval</div>
                        {!! $arBadge('divorce') !!}
                    </a>
                </li>
                @endcan_permission
            </ul>
        </li>
        @endcan_permission

        @can_permission('inheritance.view')
        <li class="menu-item {{ request()->routeIs('inheritance.*') ? 'active open' : '' }}">
            <a href="javascript:void(0);" class="menu-link menu-toggle">
                <i class="menu-icon tf-icons bx bx-briefcase-alt-2"></i>
                <div data-menu-label>Inheritance</div>
                {!! $arBadge('inheritance') !!}
            </a>
            <ul class="menu-sub">
                <li class="menu-item {{ request()->routeIs('inheritance.dashboard') ? 'active' : '' }}">
                    <a href="{{ route('inheritance.dashboard') }}" class="menu-link"><div data-menu-label>Dashboard</div></a>
                </li>
                @can_permission('inheritance.create')
                <li class="menu-item {{ request()->routeIs('inheritance.application') ? 'active' : '' }}">
                    <a href="{{ route('inheritance.application') }}" class="menu-link"><div data-menu-label>New inheritance application</div></a>
                </li>
                @endcan_permission
                <li class="menu-item {{ $onList('inheritance', false) ? 'active' : '' }}">
                    <a href="{{ route('inheritance.status.applications', 100) }}" class="menu-link"><div data-menu-label>All applications</div></a>
                </li>
                @can_permission('inheritance.approve')
                <li class="menu-item {{ $onList('inheritance', true) ? 'active' : '' }}">
                    <a href="{{ route('inheritance.status.applications', 0) }}" class="menu-link">
                        <div data-menu-label>Pending approval</div>
                        {!! $arBadge('inheritance') !!}
                    </a>
                </li>
                @endcan_permission
            </ul>
        </li>
        @endcan_permission

        @can_permission('guardianship.view')
        <li class="menu-item {{ request()->routeIs('guardianship.*') ? 'active open' : '' }}">
            <a href="javascript:void(0);" class="menu-link menu-toggle">
                <i class="menu-icon tf-icons bx bx-shield-quarter"></i>
                <div data-menu-label>Guardianship</div>
                {!! $arBadge('guardianship') !!}
            </a>
            <ul class="menu-sub">
                <li class="menu-item {{ request()->routeIs('guardianship.dashboard') ? 'active' : '' }}">
                    <a href="{{ route('guardianship.dashboard') }}" class="menu-link"><div data-menu-label>Dashboard</div></a>
                </li>
                @can_permission('guardianship.create')
                <li class="menu-item {{ request()->routeIs('guardianship.application') ? 'active' : '' }}">
                    <a href="{{ route('guardianship.application') }}" class="menu-link"><div data-menu-label>New guardianship application</div></a>
                </li>
                @endcan_permission
                <li class="menu-item {{ $onList('guardianship', false) ? 'active' : '' }}">
                    <a href="{{ route('guardianship.status.applications', 100) }}" class="menu-link"><div data-menu-label>All applications</div></a>
                </li>
                @can_permission('guardianship.approve')
                <li class="menu-item {{ $onList('guardianship', true) ? 'active' : '' }}">
                    <a href="{{ route('guardianship.status.applications', 0) }}" class="menu-link">
                        <div data-menu-label>Pending approval</div>
                        {!! $arBadge('guardianship') !!}
                    </a>
                </li>
                @endcan_permission
            </ul>
        </li>
        @endcan_permission

        @can_permission('convert.view')
        <li class="menu-item {{ request()->routeIs('convert.*') ? 'active open' : '' }}">
            <a href="javascript:void(0);" class="menu-link menu-toggle">
                <i class="menu-icon tf-icons bx bx-user-plus"></i>
                <div data-menu-label>Converts</div>
                {!! $arBadge('convert') !!}
            </a>
            <ul class="menu-sub">
                <li class="menu-item {{ request()->routeIs('convert.dashboard') ? 'active' : '' }}">
                    <a href="{{ route('convert.dashboard') }}" class="menu-link"><div data-menu-label>Dashboard</div></a>
                </li>
                @can_permission('convert.create')
                <li class="menu-item {{ request()->routeIs('convert.application') ? 'active' : '' }}">
                    <a href="{{ route('convert.application') }}" class="menu-link"><div data-menu-label>New convert application</div></a>
                </li>
                @endcan_permission
                <li class="menu-item {{ $onList('convert', false) ? 'active' : '' }}">
                    <a href="{{ route('convert.status.applications', 100) }}" class="menu-link"><div data-menu-label>All applications</div></a>
                </li>
                @can_permission('convert.approve')
                <li class="menu-item {{ $onList('convert', true) ? 'active' : '' }}">
                    <a href="{{ route('convert.status.applications', 0) }}" class="menu-link">
                        <div data-menu-label>Pending approval</div>
                        {!! $arBadge('convert') !!}
                    </a>
                </li>
                @endcan_permission
            </ul>
        </li>
        @endcan_permission

        @can_permission('consultancy.view')
        <li class="menu-item {{ request()->routeIs('consultancy.*') ? 'active open' : '' }}">
            <a href="javascript:void(0);" class="menu-link menu-toggle">
                <i class="menu-icon tf-icons bx bx-message-square-detail"></i>
                <div data-menu-label>Consultancy</div>
                {!! $arBadge('consultancy') !!}
            </a>
            <ul class="menu-sub">
                <li class="menu-item {{ request()->routeIs('consultancy.dashboard') ? 'active' : '' }}">
                    <a href="{{ route('consultancy.dashboard') }}" class="menu-link"><div data-menu-label>Dashboard</div></a>
                </li>
                @can_permission('consultancy.create')
                <li class="menu-item {{ request()->routeIs('consultancy.create', 'consultancy.edit') ? 'active' : '' }}">
                    <a href="{{ route('consultancy.create') }}" class="menu-link"><div data-menu-label>New Consultation</div></a>
                </li>
                @endcan_permission
                <li class="menu-item {{ $onList('consultancy', false) ? 'active' : '' }}">
                    <a href="{{ route('consultancy.status.applications', 100) }}" class="menu-link"><div data-menu-label>All Consultations</div></a>
                </li>
                @can_permission('consultancy.review')
                <li class="menu-item {{ $onList('consultancy', true) ? 'active' : '' }}">
                    <a href="{{ route('consultancy.status.applications', 0) }}" class="menu-link">
                        <div data-menu-label>Pending review</div>
                        {!! $arBadge('consultancy') !!}
                    </a>
                </li>
                @endcan_permission
            </ul>
        </li>
        @endcan_permission

        {{-- ============ RECORDS & PUBLISHING ============ --}}
        @if ($showRecords)
            <li class="menu-header small text-uppercase"><span class="menu-header-text" data-menu-label>Records &amp; publishing</span></li>
        @endif

        @if ($showBin)
        <li class="menu-item {{ request()->routeIs('recycle-bin') ? 'active' : '' }}">
            <a href="{{ route('recycle-bin') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-trash"></i>
                <div data-menu-label>Recycle bin</div>
            </a>
        </li>
        @endif

        @can_permission('certificates.view')
        <li class="menu-item {{ request()->routeIs('certificates.*') ? 'active' : '' }}">
            <a href="{{ route('certificates.index') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-certification"></i>
                <div data-menu-label>Certificates</div>
            </a>
        </li>
        @endcan_permission

        @can_permission('fatwa.view')
        <li class="menu-item {{ request()->routeIs('fatwa.admin.*') ? 'active' : '' }}">
            <a href="{{ route('fatwa.admin.index') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-book-open"></i>
                <div data-menu-label>Fatwa</div>
            </a>
        </li>
        @endcan_permission

        @if ($showReports)
        <li class="menu-item {{ request()->routeIs('reports.*') ? 'active' : '' }}">
            <a href="{{ route('reports.hub') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-bar-chart-alt-2"></i>
                <div data-menu-label>Reports</div>
            </a>
        </li>
        @endif

        @can_permission('bulk_import.view')
        <li class="menu-item {{ request()->routeIs('bulk-import.*') ? 'active' : '' }}">
            <a href="{{ route('bulk-import.index') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-cloud-upload"></i>
                <div data-menu-label>Bulk Import</div>
            </a>
        </li>
        @endcan_permission

        {{-- ============ ADMINISTRATION ============ --}}
        @if ($showAdmin)
            <li class="menu-header small text-uppercase"><span class="menu-header-text" data-menu-label>Administration</span></li>
        @endif

        @can_permission('users.view')
        <li class="menu-item {{ request()->routeIs('users.*') ? 'active open' : '' }}">
            <a href="javascript:void(0);" class="menu-link menu-toggle">
                <i class="menu-icon tf-icons bx bx-group"></i>
                <div data-menu-label>Users</div>
            </a>
            <ul class="menu-sub">
                <li class="menu-item {{ request()->routeIs('users.dashboard') ? 'active' : '' }}">
                    <a href="{{ route('users.dashboard') }}" class="menu-link"><div data-menu-label>Dashboard</div></a>
                </li>
                @can_permission('users.create')
                <li class="menu-item {{ request()->routeIs('add.users') ? 'active' : '' }}">
                    <a href="{{ url('add-users') }}" class="menu-link"><div data-menu-label>Add Users</div></a>
                </li>
                @endcan_permission
                <li class="menu-item {{ request()->routeIs('manage.users') ? 'active' : '' }}">
                    <a href="{{ url('manage-users') }}" class="menu-link"><div data-menu-label>Manage Users</div></a>
                </li>
            </ul>
        </li>
        @endcan_permission

        @can_permission('roles.view')
        <li class="menu-item {{ request()->routeIs('roles.*') ? 'active' : '' }}">
            <a href="{{ route('roles.index') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-customize"></i>
                <div data-menu-label>Roles &amp; Privileges</div>
            </a>
        </li>
        @endcan_permission

        @can_permission('payments.view')
        <li class="menu-item {{ request()->routeIs('payments.*') ? 'active' : '' }}">
            <a href="{{ route('payments.index') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-wallet"></i>
                <div data-menu-label>Payments</div>
            </a>
        </li>
        @endcan_permission

        @can_permission('activity_logs.view')
        <li class="menu-item {{ request()->routeIs('activity-logs.*') ? 'active' : '' }}">
            <a href="{{ route('activity-logs.index') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-history"></i>
                <div data-menu-label>Activity Log</div>
            </a>
        </li>
        @endcan_permission

        {{-- ============ COMMUNICATION ============ --}}
        @if ($showComms)
            <li class="menu-header small text-uppercase"><span class="menu-header-text" data-menu-label>Communication</span></li>
        @endif

        @can_permission('chat.view')
        <li class="menu-item {{ request()->routeIs('chat.*') ? 'active' : '' }}">
            <a href="{{ route('chat.index') }}" class="menu-link">
                <i class="menu-icon tf-icons bx bx-chat"></i>
                <div data-menu-label>Chat</div>
                <span id="sidebar-chat-badge" class="badge bg-danger rounded-pill ms-auto d-none"></span>
            </a>
        </li>
        @endcan_permission

        <li class="s-side-foot">
            <span class="s-motto">وَاعْتَصِمُوا بِحَبْلِ اللَّهِ جَمِيعًا</span>
            <span data-menu-label>Authorised officers only. Activity is logged.</span>
        </li>

    </ul>
</aside>

<script>
    // Count of this officer's unfinished drafts (kept in the browser) for the "My drafts" badge.
    (function () {
        try {
            var uid = '{{ auth()->id() }}', n = 0, b = document.querySelector('[data-drafts-badge]');
            if (!b) return;
            for (var i = 0; i < localStorage.length; i++) {
                var k = localStorage.key(i);
                if (k.indexOf('umsc-drafts:') !== 0 && k.indexOf('umsc-draft:') !== 0) continue;
                var bits = k.split(':'); if (bits[bits.length - 1] !== uid || k.indexOf('-edit-') !== -1) continue;
                var v = JSON.parse(localStorage.getItem(k) || 'null');
                n += v && v.items ? v.items.length : (v && v.fields ? 1 : 0);
            }
            if (n) { b.textContent = n; b.hidden = false; }
        } catch (e) {}
    })();
</script>
