{{-- Mobile / tablet bottom navigation (shown below the xl breakpoint, where the sidebar becomes off-canvas).
     Style:     public/css/umsc-bottom-nav.css      Behaviour: public/js/umsc-bottom-nav.js
     Every entry honours the same permissions as layouts/side-bar-menu.blade.php, so an officer never sees a shortcut
     to something the sidebar would hide. Slots: Home | Services | New (raised) | Approvals/Reports/Chat | More. --}}
@php
    $bnCan = fn (string $p) => \App\Services\AccessControl::can($p);
    $bnAny = fn (array $p) => \App\Services\AccessControl::canAny($p);
    $bnViewPerms = ['nikah.view', 'divorce.view', 'inheritance.view', 'guardianship.view', 'convert.view', 'consultancy.view'];

    $bnServices = $bnAny($bnViewPerms);
    $bnBin = $bnAny(['nikah.delete', 'divorce.delete', 'inheritance.delete', 'convert.delete', 'guardianship.delete', 'consultancy.delete']);

    // Applications waiting for THIS officer's decision, per service (same source as the sidebar badges).
    $bnAr = \App\Services\ActionRequired::items();
    $bnArTotal = \App\Services\ActionRequired::total();
    $bnBadge = fn ($n) => \App\Services\ActionRequired::badge($n);

    $bnApprovals = $bnCan('approvals.view');
    $bnApWaiting = $bnApprovals ? \App\Services\Approvals\ApprovalAccess::awaitingCount(\App\Services\AccessControl::user()) : 0;

    // Service catalogue: one row per module the officer can view.
    $bnModules = [
        ['k' => 'nikah',        'perm' => 'nikah.view',        'label' => 'Nikah',        'icon' => 'bx-heart-circle',       'color' => '#136a3b', 'dash' => 'nikah.dashboard',        'new' => ['nikah.create', 'landing.nikah', 'New Nikah']],
        ['k' => 'divorce',      'perm' => 'divorce.view',      'label' => 'Divorce',      'icon' => 'bx-unlink',             'color' => '#c9a500', 'dash' => 'divorce.dashboard',      'new' => ['divorce.create', 'divorce.application', 'New divorce']],
        ['k' => 'inheritance',  'perm' => 'inheritance.view',  'label' => 'Inheritance',  'icon' => 'bx-briefcase-alt-2',    'color' => '#2f7fa3', 'dash' => 'inheritance.dashboard',  'new' => ['inheritance.create', 'inheritance.application', 'New inheritance']],
        ['k' => 'guardianship', 'perm' => 'guardianship.view', 'label' => 'Guardianship', 'icon' => 'bx-shield-quarter',     'color' => '#8a5a9e', 'dash' => 'guardianship.dashboard', 'new' => ['guardianship.create', 'guardianship.application', 'New guardianship']],
        ['k' => 'convert',      'perm' => 'convert.view',      'label' => 'Converts',     'icon' => 'bx-user-plus',          'color' => '#d9722b', 'dash' => 'convert.dashboard',      'new' => ['convert.create', 'convert.application', 'New convert']],
        ['k' => 'consultancy',  'perm' => 'consultancy.view',  'label' => 'Consultancy',  'icon' => 'bx-message-square-detail', 'color' => '#5d6b62', 'dash' => 'consultancy.dashboard', 'new' => ['consultancy.create', 'consultancy.create', 'New consultation']],
    ];
    $bnModules = array_values(array_filter($bnModules, fn ($m) => $bnCan($m['perm'])));
    $bnCreate = array_values(array_filter($bnModules, fn ($m) => $bnCan($m['new'][0])));

    // "More" sheet: everything that is not a primary tab. Each entry is permission-gated.
    $bnMore = array_values(array_filter([
        ['perm' => $bnServices,                        'label' => 'My drafts',      'icon' => 'bx-edit',            'href' => route('drafts.index'),          'on' => 'drafts.index',     'badge' => 'drafts'],
        ['perm' => $bnCan('certificates.view'),        'label' => 'Certificates',   'icon' => 'bx-certification',   'href' => route('certificates.index'),    'on' => 'certificates.*'],
        ['perm' => $bnServices,                        'label' => 'Reports',        'icon' => 'bx-bar-chart-alt-2', 'href' => route('reports.hub'),           'on' => 'reports.*'],
        ['perm' => $bnCan('fatwa.view'),               'label' => 'Fatwa',          'icon' => 'bx-book-open',       'href' => route('fatwa.admin.index'),     'on' => 'fatwa.admin.*'],
        ['perm' => $bnCan('chat.view'),                'label' => 'Chat',           'icon' => 'bx-chat',            'href' => route('chat.index'),            'on' => 'chat.*',           'badge' => 'chat'],
        ['perm' => $bnCan('bulk_import.view'),         'label' => 'Bulk import',    'icon' => 'bx-cloud-upload',    'href' => route('bulk-import.index'),     'on' => 'bulk-import.*'],
        ['perm' => $bnBin,                             'label' => 'Recycle bin',    'icon' => 'bx-trash',           'href' => route('recycle-bin'),           'on' => 'recycle-bin'],
        ['perm' => $bnCan('users.view'),               'label' => 'Users',          'icon' => 'bx-group',           'href' => route('users.dashboard'),       'on' => 'users.*'],
        ['perm' => $bnCan('roles.view'),               'label' => 'Roles',          'icon' => 'bx-customize',       'href' => route('roles.index'),           'on' => 'roles.*'],
        ['perm' => $bnCan('activity_logs.view'),       'label' => 'Activity log',   'icon' => 'bx-history',         'href' => route('activity-logs.index'),   'on' => 'activity-logs.*'],
        ['perm' => true,                               'label' => 'My profile',     'icon' => 'bx-user',            'href' => route('user.profile'),          'on' => 'user.profile'],
    ], fn ($i) => $i['perm']));

    $bnMoreActive = request()->routeIs(...array_map(fn ($i) => $i['on'], $bnMore));
    $bnServicesActive = request()->routeIs('nikah.*', 'landing.nikah', 'divorce.*', 'inheritance.*', 'guardianship.*', 'convert.*', 'consultancy.*');

    // Fourth slot: the most useful remaining shortcut for this officer.
    $bnFourth = $bnApprovals
        ? ['label' => 'Approvals', 'icon' => 'bx-git-merge', 'href' => route('approvals.inbox'), 'on' => request()->routeIs('approvals.*'), 'badge' => $bnApWaiting]
        : ($bnServices
            ? ['label' => 'Reports', 'icon' => 'bx-bar-chart-alt-2', 'href' => route('reports.hub'), 'on' => request()->routeIs('reports.*'), 'badge' => 0]
            : ($bnCan('chat.view')
                ? ['label' => 'Chat', 'icon' => 'bx-chat', 'href' => route('chat.index'), 'on' => request()->routeIs('chat.*'), 'badge' => 0]
                : null));
    // Reports already sits in the "More" sheet; drop the duplicate when it is promoted to a tab.
    if ($bnFourth && $bnFourth['label'] === 'Reports') {
        $bnMore = array_values(array_filter($bnMore, fn ($i) => $i['label'] !== 'Reports'));
    }
@endphp

<nav class="bn" id="umsc-bottom-nav" aria-label="Quick navigation" data-bn>
    <a href="{{ route('user.dashboard') }}" class="bn-tab {{ request()->routeIs('user.dashboard') ? 'is-on' : '' }}"
        @if (request()->routeIs('user.dashboard')) aria-current="page" @endif>
        <span class="bn-ico"><i class="bx bx-home"></i></span>
        <span class="bn-lab">Home</span>
    </a>

    @if ($bnServices)
        <button type="button" class="bn-tab {{ $bnServicesActive ? 'is-on' : '' }}" data-bn-open="services"
            aria-haspopup="dialog" aria-expanded="false" aria-controls="bn-sheet-services">
            <span class="bn-ico"><i class="bx bx-grid-alt"></i>
                @if ($bnArTotal > 0)<b class="bn-badge" aria-label="{{ $bnArTotal }} awaiting your decision">{{ $bnBadge($bnArTotal) }}</b>@endif
            </span>
            <span class="bn-lab">Services</span>
        </button>
    @else
        <a href="{{ route('user.profile') }}" class="bn-tab {{ request()->routeIs('user.profile') ? 'is-on' : '' }}">
            <span class="bn-ico"><i class="bx bx-user"></i></span><span class="bn-lab">Profile</span>
        </a>
    @endif

    @if (count($bnCreate))
        <button type="button" class="bn-tab bn-new" data-bn-open="new" aria-haspopup="dialog" aria-expanded="false"
            aria-controls="bn-sheet-new" aria-label="Create a new application">
            <span class="bn-fab"><i class="bx bx-plus"></i></span>
            <span class="bn-lab">New</span>
        </button>
    @else
        <button type="button" class="bn-tab bn-new" data-open-search aria-label="Search records">
            <span class="bn-fab"><i class="bx bx-search"></i></span>
            <span class="bn-lab">Search</span>
        </button>
    @endif

    @if ($bnFourth)
        <a href="{{ $bnFourth['href'] }}" class="bn-tab {{ $bnFourth['on'] ? 'is-on' : '' }}" @if ($bnFourth['on']) aria-current="page" @endif>
            <span class="bn-ico"><i class="bx {{ $bnFourth['icon'] }}"></i>
                @if ($bnFourth['badge'] > 0)<b class="bn-badge" aria-label="{{ $bnFourth['badge'] }} waiting">{{ $bnBadge($bnFourth['badge']) }}</b>@endif
            </span>
            <span class="bn-lab">{{ $bnFourth['label'] }}</span>
        </a>
    @else
        <button type="button" class="bn-tab" data-open-search aria-label="Search records">
            <span class="bn-ico"><i class="bx bx-search"></i></span><span class="bn-lab">Search</span>
        </button>
    @endif

    <button type="button" class="bn-tab {{ $bnMoreActive ? 'is-on' : '' }}" data-bn-open="more"
        aria-haspopup="dialog" aria-expanded="false" aria-controls="bn-sheet-more">
        <span class="bn-ico"><i class="bx bx-dots-horizontal-rounded"></i>
            <b class="bn-badge d-none" data-bn-more-badge></b>
        </span>
        <span class="bn-lab">More</span>
    </button>
</nav>

<div class="bn-backdrop" data-bn-close hidden></div>

{{-- Services: every module the officer can open, with the work waiting in each. --}}
@if ($bnServices)
<section class="bn-sheet" id="bn-sheet-services" role="dialog" aria-modal="true" aria-labelledby="bn-t-services" hidden>
    <div class="bn-grab" data-bn-close aria-hidden="true"></div>
    <header class="bn-sh-head">
        <h2 id="bn-t-services">Services</h2>
        <button type="button" class="bn-x" data-bn-close aria-label="Close"><i class="bx bx-x"></i></button>
    </header>
    <div class="bn-grid">
        @foreach ($bnModules as $m)
            @php $pending = $bnAr[$m['k']]['pending'] ?? 0; @endphp
            <a href="{{ route($m['dash']) }}" class="bn-tile {{ request()->routeIs($m['k'] . '.*') ? 'is-on' : '' }}" style="--c: {{ $m['color'] }}">
                <span class="bn-tile-ico"><i class="bx {{ $m['icon'] }}"></i>
                    @if ($pending > 0)<b class="bn-badge" aria-label="{{ $pending }} awaiting your decision">{{ $bnBadge($pending) }}</b>@endif
                </span>
                <span class="bn-tile-lab">{{ $m['label'] }}</span>
            </a>
        @endforeach
    </div>
</section>
@endif

{{-- New: start an application in any service the officer is allowed to create in. --}}
@if (count($bnCreate))
<section class="bn-sheet" id="bn-sheet-new" role="dialog" aria-modal="true" aria-labelledby="bn-t-new" hidden>
    <div class="bn-grab" data-bn-close aria-hidden="true"></div>
    <header class="bn-sh-head">
        <h2 id="bn-t-new">Start a new application</h2>
        <button type="button" class="bn-x" data-bn-close aria-label="Close"><i class="bx bx-x"></i></button>
    </header>
    <ul class="bn-list">
        @foreach ($bnCreate as $m)
            <li>
                <a href="{{ route($m['new'][1]) }}" class="bn-row" style="--c: {{ $m['color'] }}">
                    <span class="bn-row-ico"><i class="bx {{ $m['icon'] }}"></i></span>
                    <span class="bn-row-txt"><strong>{{ $m['new'][2] }}</strong><small>{{ $m['label'] }} application</small></span>
                    <i class="bx bx-chevron-right bn-row-go"></i>
                </a>
            </li>
        @endforeach
        <li>
            <button type="button" class="bn-row bn-row--plain" data-open-search data-bn-close style="--c: #5d6b62">
                <span class="bn-row-ico"><i class="bx bx-search"></i></span>
                <span class="bn-row-txt"><strong>Search records</strong><small>Find an application, name or ID</small></span>
                <i class="bx bx-chevron-right bn-row-go"></i>
            </button>
        </li>
    </ul>
</section>
@endif

{{-- More: the rest of the menu, then the full sidebar and sign-out. --}}
<section class="bn-sheet" id="bn-sheet-more" role="dialog" aria-modal="true" aria-labelledby="bn-t-more" hidden>
    <div class="bn-grab" data-bn-close aria-hidden="true"></div>
    <header class="bn-sh-head">
        <h2 id="bn-t-more">More</h2>
        <button type="button" class="bn-x" data-bn-close aria-label="Close"><i class="bx bx-x"></i></button>
    </header>
    <div class="bn-grid bn-grid--sm">
        @foreach ($bnMore as $i)
            <a href="{{ $i['href'] }}" class="bn-tile {{ request()->routeIs($i['on']) ? 'is-on' : '' }}" style="--c: #136a3b"
                @if (!empty($i['badge'])) data-bn-badge-src="{{ $i['badge'] }}" @endif>
                <span class="bn-tile-ico"><i class="bx {{ $i['icon'] }}"></i>
                    @if (!empty($i['badge']))<b class="bn-badge d-none" data-bn-badge="{{ $i['badge'] }}"></b>@endif
                </span>
                <span class="bn-tile-lab">{{ $i['label'] }}</span>
            </a>
        @endforeach
    </div>
    <div class="bn-foot">
        <button type="button" class="bn-btn layout-menu-toggle" data-bn-close><i class="bx bx-menu"></i> Full menu</button>
        <button type="button" class="bn-btn bn-btn--out" data-bn-logout><i class="bx bx-power-off"></i> Log out</button>
    </div>
</section>
