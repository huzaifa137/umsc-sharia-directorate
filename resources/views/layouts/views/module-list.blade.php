{{--
    Shared application list for Nikah, Divorce, Inheritance, Converts, Guardianship and Consultancy ("status applications" pages).
    Needs: $module ('nikah'|'divorce'|'inheritance'|'convert'|'guardianship'|'consultancy'), $applications (paginator), $statusId (100 all, 0 pending,
           10 completed, -10 rejected), $counts (all/pending/done/rejected) and $q (search text).
    The page that includes it must also include that module's *-actions-modals and
    case-modal-styles partials: the row buttons below keep the classes those scripts listen for
    (view-application, edit-application, download-certificate, delete-application).
--}}
@php
    $cfg = [
        'nikah' => [
            'label' => 'Nikah', 'icon' => 'bx-heart', 'color' => '#136a3b', 'done' => 'Approved',
            'lede' => 'Marriage registrations, approvals and certificates across your area.',
            'dash' => route('nikah.dashboard'), 'create' => route('landing.nikah'), 'bin' => route('recycle-bin', ['category' => 'nikah']),
            'noun' => 'marriage', 'search' => 'Search by reference, groom, bride or mosque',
        ],
        'divorce' => [
            'label' => 'Divorce', 'icon' => 'bx-unlink', 'color' => '#a8870a', 'done' => 'Completed',
            'lede' => 'Divorce applications, hearings and finalised cases.',
            'dash' => route('divorce.dashboard'), 'create' => route('divorce.application'), 'bin' => route('recycle-bin', ['category' => 'divorce']),
            'noun' => 'divorce', 'search' => 'Search by reference, husband, wife or type',
        ],
        'inheritance' => [
            'label' => 'Inheritance', 'icon' => 'bx-pie-chart-alt', 'color' => '#2f7fa3', 'done' => 'Completed',
            'lede' => 'Sharia-compliant asset distribution and legal heirship.',
            'dash' => route('inheritance.dashboard'), 'create' => route('inheritance.application'), 'bin' => route('recycle-bin', ['category' => 'inheritance']),
            'noun' => 'estate', 'search' => 'Search by reference or name of the deceased',
        ],
        'convert' => [
            'label' => 'Convert', 'icon' => 'bx-user-plus', 'color' => '#d9722b', 'done' => 'Certified',
            'lede' => 'Shahadas recorded, new Muslims welcomed and certificates issued.',
            'dash' => route('convert.dashboard'), 'create' => route('convert.application'), 'bin' => route('recycle-bin', ['category' => 'convert']),
            'noun' => 'conversion', 'search' => 'Search by reference, name, telephone or masjid',
        ],
        'guardianship' => [
            'label' => 'Guardianship', 'icon' => 'bx-shield-quarter', 'color' => '#8a5a9e', 'done' => 'Approved',
            'lede' => 'Applications for the care and custody of wards, with their guardians.',
            'dash' => route('guardianship.dashboard'), 'create' => route('guardianship.application'), 'bin' => route('recycle-bin', ['category' => 'guardianship']),
            'noun' => 'guardianship', 'search' => 'Search by reference, ward, guardian or telephone',
        ],
        'consultancy' => [
            'label' => 'Consultation', 'icon' => 'bx-conversation', 'color' => '#5d6b62', 'done' => 'Approved',
            'lede' => 'Requests for Islamic guidance, reviewed by the Sheikh and signed by the Director.',
            'dash' => route('consultancy.dashboard'), 'create' => route('consultancy.create'), 'bin' => route('recycle-bin', ['category' => 'consultancy']),
            'noun' => 'consultation', 'search' => 'Search by reference, applicant, subject or telephone', 'new' => 'New consultation',
        ],
    ][$module];

    $views = [
        100 => ['All applications', 'Every ' . $cfg['noun'] . ' application you can access, newest first.'],
        0 => ['Pending applications', 'Applications waiting for a decision from the Directorate.'],
        10 => [$cfg['done'] . ' applications', 'Applications that have been ' . strtolower($cfg['done']) . '.'],
        -10 => ['Rejected applications', 'Applications that were turned down, with the reason on record.'],
    ];
    [$viewTitle, $viewLede] = $views[$statusId];
    $routeName = $module . '.status.applications';
    $tabs = [
        [100, 'All', $counts['all'], 'bx-layer', 't-all'],
        [0, 'Pending', $counts['pending'], 'bx-time-five', 't-amber'],
        [10, $cfg['done'], $counts['done'], 'bx-check-circle', 't-green'],
        [-10, 'Rejected', $counts['rejected'], 'bx-x-circle', 't-red'],
    ];
    $v = fn (string $f) => @filemtime(public_path($f));
@endphp

<link rel="stylesheet" href="{{ asset('css/umsc-module-list.css') }}?v={{ $v('css/umsc-module-list.css') }}">

<div class="ml" style="--mod: {{ $cfg['color'] }}">

    {{-- ============ HERO ============ --}}
    <section class="ml-hero" aria-label="{{ $cfg['label'] }} applications">
        <div class="ml-hero-grid">
            <div>
                <nav class="ml-crumbs" aria-label="Breadcrumb">
                    <a href="{{ route('user.dashboard') }}">Dashboard</a><i class="bx bx-chevron-right"></i>
                    <a href="{{ $cfg['dash'] }}">{{ $cfg['label'] }}</a><i class="bx bx-chevron-right"></i>
                    <span>{{ $viewTitle }}</span>
                </nav>
                <h1 class="ml-title"><i class="bx {{ $cfg['icon'] }} ml-title-ico" aria-hidden="true"></i>{{ $viewTitle }}</h1>
                <p class="ml-lede">{{ $viewLede }}</p>
                <div class="ml-hero-actions">
                    @can_permission($module . '.create')
                        <a href="{{ $cfg['create'] }}" class="ml-btn ml-btn--gold"><i class="bx bx-plus-circle"></i>{{ $cfg['new'] ?? 'New ' . $cfg['label'] . ' application' }}</a>
                    @endcan_permission
                    <a href="{{ $cfg['dash'] }}" class="ml-btn"><i class="bx bx-line-chart"></i>Dashboard</a>
                    @can_permission($module . '.delete')
                        <a href="{{ $cfg['bin'] }}" class="ml-btn"><i class="bx bx-trash"></i>Recycle bin</a>
                    @endcan_permission
                </div>
            </div>

            <div class="ml-stats">
                @foreach ($tabs as [$id, $label, $n, $ico, $tone])
                    <a href="{{ route($routeName, $id) }}" class="ml-stat {{ $statusId === $id ? 'is-on' : '' }}">
                        <i class="bx {{ $ico }} ml-stat-ico {{ $tone }}"></i>
                        <div><b>{{ number_format($n) }}</b><span>{{ $id === 100 ? 'Total applications' : $label }}</span></div>
                    </a>
                @endforeach
            </div>
        </div>
    </section>

    {{-- ============ TABS + SEARCH ============ --}}
    <div class="ml-bar">
        <nav class="ml-tabs" aria-label="Filter by status">
            @foreach ($tabs as [$id, $label, $n])
                <a href="{{ route($routeName, $id) }}{{ $q !== '' ? '?q=' . urlencode($q) : '' }}"
                    class="ml-tab {{ $statusId === $id ? 'is-on' : '' }}">{{ $label }} <span class="n">{{ number_format($n) }}</span></a>
            @endforeach
        </nav>

        <form class="ml-search" method="GET" action="{{ route($routeName, $statusId) }}" role="search">
            <i class="bx bx-search-alt-2"></i>
            <input type="search" name="q" value="{{ $q }}" placeholder="{{ $cfg['search'] }}" autocomplete="off" aria-label="Search applications">
            @if ($q !== '')
                <a class="clear" href="{{ route($routeName, $statusId) }}" title="Clear search"><i class="bx bx-x"></i></a>
            @endif
            <button class="go" type="submit">Search</button>
        </form>
    </div>

    @if ($statusId === 100)
        <details class="ml-global">
            <summary>
                <span class="ml-global-ico"><i class="bx bx-globe" aria-hidden="true"></i></span>
                <span class="ml-global-tx">
                    <b>Search across every service</b>
                    <small>Look up any Nikah, Divorce, Inheritance, Guardianship, Convert or Consultation record from one place</small>
                </span>
                <i class="bx bx-chevron-down ml-global-chev" aria-hidden="true"></i>
            </summary>
            @include('layouts.search-feature')
        </details>
    @endif

    {{-- ============ TABLE ============ --}}
    <section class="ml-card">
        <div class="ml-card-head">
            <b>{{ $viewTitle }}</b>
            <span>
                {{ number_format($applications->total()) }} {{ \Illuminate\Support\Str::plural('record', $applications->total()) }}
                @if ($q !== '') matching <mark>{{ $q }}</mark> @endif
            </span>
        </div>

        <div class="ml-scroll">
            <table class="ml-table">
                <thead>
                    <tr>
                        <th>Reference</th>
                        <th>{{ match ($module) { 'inheritance' => 'Deceased', 'divorce' => 'Husband & wife', 'convert' => 'Convert', 'guardianship' => 'Ward & guardian', 'consultancy' => 'Applicant & subject', default => 'Groom & bride' } }}</th>
                        <th>Key details</th>
                        <th>Submitted</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
@php
                        // Where each pending case stands in the approval chain (one query for the whole page).
                        if ($module !== 'consultancy') {
                            try { $applications->getCollection()->loadMissing('approvalRequest.currentStep'); } catch (\Throwable $e) { report($e); }
                        }
                    @endphp
                    @forelse ($applications as $application)
                        @php
                            $initial = fn ($t) => mb_strtoupper(mb_substr(trim((string) $t), 0, 1)) ?: '?';
                            $fmt = fn ($d, $f = 'd M Y') => $d ? \Illuminate\Support\Carbon::parse($d)->format($f) : null;

                            if ($module === 'convert') {
                                $a = trim((string) ($application->new_names ?: $application->former_names));
                                $age = $application->ageAt();
                                $sub = $application->new_names && $application->former_names
                                    ? 'Formerly ' . $application->former_names
                                    : trim(($application->former_religion ?: 'Former faith not recorded') . ($age !== null ? ' · ' . $age . ' yrs' : ''));
                                $facts = [
                                    ['bx-calendar-star', $fmt($application->conversion_date) ? 'Shahada ' . $fmt($application->conversion_date) : null, 'Shahada date not recorded'],
                                    ['bx-building-house', $application->mosque_name ?: $application->conversion_place, 'Masjid not recorded'],
                                ];
                            } elseif ($module === 'consultancy') {
                                $a = trim((string) $application->applicant_name);
                                $sub = ($application->consultation_type_label ?: 'Type not recorded')
                                    . ($application->capacity === 'on_behalf' && $application->on_behalf_name ? ' · for ' . $application->on_behalf_name : '');
                                $urgent = in_array($application->urgency, ['urgent', 'emergency'], true);
                                $facts = [
                                    ['bx-message-square-detail', $application->subject ? \Illuminate\Support\Str::limit((string) $application->subject, 60) : null, 'Subject not recorded'],
                                    $urgent
                                        ? ['bx-alarm-exclamation', ucfirst((string) $application->urgency), '']
                                        : ['bx-map', $application->applicant_district ?: $application->mosque_name, 'Place not recorded'],
                                ];
                            } elseif ($module === 'guardianship') {
                                $a = trim((string) $application->ward_name);
                                $sub = ($application->ward_age !== null ? $application->ward_age . ' yrs' : 'Age not recorded')
                                    . ($application->ward_gender ? ' · ' . ucfirst($application->ward_gender) : '');
                                $facts = [
                                    ['bx-user-voice', $application->guardian_name ? 'Guardian: ' . $application->guardian_name : null, 'Guardian not recorded'],
                                    ['bx-category', $application->guardianship_type ? \Illuminate\Support\Str::headline($application->guardianship_type) : null, 'Type not recorded'],
                                ];
                            } elseif ($module === 'inheritance') {
                                $a = trim((string) $application->deceased_name);
                                $sub = $application->date_of_death ? 'Died ' . $fmt($application->date_of_death) : 'Date of death not recorded';
                                $facts = [
                                    ['bx-wallet', $application->total_estate_value ? 'UGX ' . number_format($application->total_estate_value) : null, 'Estate not valued'],
                                    ['bx-map', $application->residence_district, 'District not recorded'],
                                ];
                            } else {
                                $groom = trim($application->groom_given_name . ' ' . $application->groom_surname);
                                $bride = trim($application->bride_given_name . ' ' . $application->bride_surname);
                                if ($module === 'divorce') {
                                    $type = $application->divorce_type ? ucfirst(str_replace('_', ' ', $application->divorce_type)) : null;
                                    $sub = $type ? $type . ' divorce' : 'Type not recorded';
                                    $facts = [
                                        ['bx-calendar-heart', $fmt($application->marriage_date) ? 'Married ' . $fmt($application->marriage_date) : null, 'Marriage date not recorded'],
                                        ['bx-building-house', $application->mosque_name, 'Mosque not recorded'],
                                    ];
                                } else {
                                    $sub = $application->groom_district ? $application->groom_district : 'District not recorded';
                                    $facts = [
                                        ['bx-building-house', $application->masjid_name, 'Mosque not recorded'],
                                        ['bx-gift', $application->dowery_type ? ucfirst(str_replace('_', ' ', $application->dowery_type)) . ' dowry' : null, 'Dowry not recorded'],
                                    ];
                                }
                            }

                            $key = $application->status === 'submitted' ? 'pending' : $application->status;
                            $pill = match (true) {
                                $key === 'pending' => ['s-pending', 'Pending'],
                                $key === 'accomplished' && $module === 'consultancy' => ['s-done', 'Completed'],
                                in_array($key, ['approved', 'accomplished', 'active'], true) => ['s-done', $cfg['done']],
                                in_array($key, ['rejected', 'cancelled'], true) => ['s-rejected', ucfirst($key)],
                                default => ['s-other', ucfirst(str_replace('_', ' ', (string) $key))],
                            };
                        @endphp
                        <tr>
                            <td>
                                <div class="ml-ref">
                                    <span class="ml-ref-ico"><i class="bx {{ $cfg['icon'] }}"></i></span>
                                    <div><code>#{{ $application->application_id }}</code><small>{{ $cfg['label'] }}</small></div>
                                </div>
                            </td>

                            <td>
                                <div class="ml-subject">
                                    @if (in_array($module, ['inheritance', 'convert', 'guardianship', 'consultancy'], true))
                                        <span class="ml-avatars"><span class="ml-av solo">{{ $initial($a) }}</span></span>
                                        <div><span class="ml-name">{{ $a !== '' ? $a : 'Name not recorded' }}</span><span class="ml-sub">{{ $sub }}</span></div>
                                    @else
                                        <span class="ml-avatars">
                                            <span class="ml-av">{{ $initial($application->groom_given_name) }}</span>
                                            <span class="ml-av a2">{{ $initial($application->bride_given_name) }}</span>
                                        </span>
                                        <div>
                                            <span class="ml-name">{{ $groom ?: '—' }}<em>&amp;</em>{{ $bride ?: '—' }}</span>
                                            <span class="ml-sub">{{ $sub }}</span>
                                        </div>
                                    @endif
                                </div>
                            </td>

                            <td>
                                <div class="ml-facts">
                                    @foreach ($facts as [$icon, $value, $fallback])
                                        <span class="ml-fact {{ $value ? '' : 'is-empty' }}"><i class="bx {{ $icon }}"></i>{{ $value ?: $fallback }}</span>
                                    @endforeach
                                </div>
                            </td>

                            <td>
                                <div class="ml-when">
                                    <b>{{ $application->created_at?->format('d M Y') }}</b>
                                    <small>{{ $application->created_at?->format('g:i A') }} &middot; {{ $application->created_at?->diffForHumans() }}</small>
                                </div>
                            </td>

                            <td>
                                <span class="ml-pill {{ $pill[0] }}">{{ $pill[1] }}</span>
                                @if ($pill[0] === 's-pending' && $module !== 'consultancy' && ($stage = $application->approvalRequest?->currentStep?->name))
                                    <small class="ml-stage" title="Current approval step"><i class="bx bx-git-branch"></i>{{ $stage }}</small>
                                @endif
                            </td>

                            <td>@include('layouts.views.list-actions')</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" style="padding:0">
                                <div class="ml-empty">
                                    <span class="ml-empty-ico"><i class="bx {{ $q !== '' ? 'bx-search-alt' : 'bx-folder-open' }}"></i></span>
                                    <h5>{{ $q !== '' ? 'No matches found' : 'Nothing here yet' }}</h5>
                                    <p>
                                        @if ($q !== '')
                                            No {{ strtolower($cfg['label']) }} application matches &ldquo;{{ $q }}&rdquo; in this view. Check the spelling or try fewer words.
                                        @elseif ($statusId === 100)
                                            No {{ strtolower($cfg['label']) }} applications have been recorded in your area yet.
                                        @else
                                            There are no {{ strtolower($viewTitle) }} right now.
                                        @endif
                                    </p>
                                    @if ($q !== '')
                                        <a class="ml-btn" href="{{ route($routeName, $statusId) }}"><i class="bx bx-x"></i>Clear search</a>
                                    @elseif ($statusId !== 100)
                                        <a class="ml-btn" href="{{ route($routeName, 100) }}"><i class="bx bx-layer"></i>View all applications</a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($applications->total() > 0)
            <div class="ml-foot">
                <small>Showing {{ $applications->firstItem() }}&ndash;{{ $applications->lastItem() }} of {{ number_format($applications->total()) }}</small>
                @if ($applications->hasPages())
                    {{ $applications->links('pagination::bootstrap-5') }}
                @endif
            </div>
        @endif
    </section>
</div>
