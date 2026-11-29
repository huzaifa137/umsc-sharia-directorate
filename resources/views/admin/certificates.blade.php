@extends('layouts.app')

{{--
    Certificates dashboard (Director): same banner, tabs, search and table card as the application lists and the
    recycle bin (umsc-module-list.css). See CertificateController::index for what each variable holds:
    $tabs (slug/label/count per type), $type, $typeLabel, $filters, $filtersActive, $results (paginator),
    $editableFields, $bulkLimit. Behaviour (selection, bulk print, quick edit) lives in public/js/umsc-certificates.js.
--}}
@section('content')
    @php
        $v = fn (string $f) => @filemtime(public_path($f));
        $totalCertified = collect($tabs)->sum('count');
        $typeCount = collect($tabs)->firstWhere('slug', $type)['count'] ?? 0;
        $icons = ['nikah' => 'bx-heart', 'divorce' => 'bx-unlink', 'inheritance' => 'bx-pie-chart-alt', 'guardianship' => 'bx-shield-quarter', 'convert' => 'bx-user-plus'];
        $colors = ['nikah' => '#136a3b', 'divorce' => '#a8870a', 'inheritance' => '#2f7fa3', 'guardianship' => '#8a5a9e', 'convert' => '#d9722b'];
        $icon = $icons[$type] ?? 'bx-certification';
        $fieldLabels = [
            'imam_name' => 'Imam name',
            'masjid_name' => 'Masjid / mosque name',
            'mosque_name' => 'Masjid / mosque name',
            'divorce_place' => 'Place of divorce pronouncement',
            'place_of_death' => 'Place of death',
            'conversion_place' => 'Place of conversion',
            'officer_name' => 'Verifying officer name',
        ];
        $months = [1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April', 5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August', 9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December'];
        $q = (string) ($filters['q'] ?? '');
        $clearUrl = route('certificates.index', ['type' => $type]);
    @endphp

    <link rel="stylesheet" href="{{ asset('css/umsc-module-list.css') }}?v={{ $v('css/umsc-module-list.css') }}">
    <link rel="stylesheet" href="{{ asset('css/umsc-certificates.css') }}?v={{ $v('css/umsc-certificates.css') }}">

    <div class="container-xxl flex-grow-1 container-p-y">
        <div class="ml ct" id="certs-root" style="--mod: {{ $colors[$type] ?? '#136a3b' }}"
            data-type="{{ $type }}"
            data-bulk-url="{{ route('certificates.bulk-print') }}"
            data-bulk-limit="{{ $bulkLimit }}"
            data-update-url="{{ route('certificates.update-fields', [$type, '__ID__']) }}"
            data-labels='@json($fieldLabels)'
            data-regions-url="{{ route('locations.regions') }}"
            data-districts-url="{{ route('locations.districts') }}">

            {{-- ============ HERO ============ --}}
            <section class="ml-hero" aria-label="Certificates">
                <div class="ml-hero-grid">
                    <div>
                        <nav class="ml-crumbs" aria-label="Breadcrumb">
                            <a href="{{ route('user.dashboard') }}">Dashboard</a><i class="bx bx-chevron-right"></i>
                            <span>Certificates</span><i class="bx bx-chevron-right"></i>
                            <span>{{ $typeLabel }}</span>
                        </nav>
                        <h1 class="ml-title"><i class="bx {{ $icon }} ml-title-ico" aria-hidden="true"></i>Certificates</h1>
                        <p class="ml-lede">
                            Search, preview, correct and print the certificates issued across every service.
                            Only completed applications hold a certificate.
                        </p>
                        <div class="ml-hero-actions">
                            <button type="button" class="ml-btn ml-btn--gold" id="ct-print-hero" disabled>
                                <i class="bx bx-printer"></i>Print selected (<span data-selected-count>0</span>)
                            </button>
                            <a href="{{ route('user.dashboard') }}" class="ml-btn"><i class="bx bx-line-chart"></i>Dashboard</a>
                        </div>
                    </div>

                    <div class="ml-stats">
                        <div class="ml-stat">
                            <i class="bx bx-certification ml-stat-ico t-all"></i>
                            <div><b>{{ number_format($totalCertified) }}</b><span>Certified, all services</span></div>
                        </div>
                        <div class="ml-stat is-on">
                            <i class="bx {{ $icon }} ml-stat-ico t-green"></i>
                            <div><b>{{ number_format($typeCount) }}</b><span>{{ $typeLabel }}</span></div>
                        </div>
                        <div class="ml-stat">
                            <i class="bx bx-filter-alt ml-stat-ico t-amber"></i>
                            <div><b>{{ number_format($results->total()) }}</b><span>{{ $filtersActive ? 'Matching your filters' : 'Shown below' }}</span></div>
                        </div>
                        <div class="ml-stat">
                            <i class="bx bx-check-square ml-stat-ico t-all"></i>
                            <div><b data-selected-count>0</b><span>Selected for printing</span></div>
                        </div>
                    </div>
                </div>
            </section>

            {{-- ============ TYPE TABS + SEARCH ============ --}}
            <div class="ml-bar">
                <nav class="ml-tabs" aria-label="Choose a certificate type">
                    @foreach ($tabs as $tab)
                        <a href="{{ route('certificates.index', ['type' => $tab['slug']]) }}"
                            class="ml-tab {{ $type === $tab['slug'] ? 'is-on' : '' }}" @if ($type === $tab['slug']) aria-current="page" @endif>
                            <i class="bx {{ $icons[$tab['slug']] ?? 'bx-certification' }}" aria-hidden="true"></i>{{ $tab['label'] }}
                            <span class="n">{{ number_format($tab['count']) }}</span>
                        </a>
                    @endforeach
                </nav>

                <form class="ml-search" id="certFilterForm" method="GET" action="{{ route('certificates.index') }}" role="search">
                    <input type="hidden" name="type" value="{{ $type }}">
                    <i class="bx bx-search-alt-2"></i>
                    <input type="search" name="q" value="{{ $q }}" autocomplete="off" aria-label="Search certificates" placeholder="Search by reference or names">
                    @if ($q !== '')
                        <a class="clear" href="{{ $clearUrl }}" title="Clear all filters"><i class="bx bx-x"></i></a>
                    @endif
                    <button class="go" type="submit">Search</button>
                </form>
            </div>

            {{-- ============ FILTERS ============ --}}
            <details class="ml-global" @if ($filtersActive && ($filters['year'] ?? $filters['month'] ?? $filters['day'] ?? $filters['region'] ?? $filters['district'] ?? $filters['county'] ?? false)) open @endif>
                <summary>
                    <span class="ml-global-ico"><i class="bx bx-slider-alt" aria-hidden="true"></i></span>
                    <span class="ml-global-tx">
                        <b>Filter by date and place</b>
                        <small>{{ $filtersActive ? 'Filters are applied to the list below.' : 'Narrow the list by when it was registered or where.' }}</small>
                    </span>
                    <i class="bx bx-chevron-down ml-global-chev" aria-hidden="true"></i>
                </summary>

                <div class="ct-filters">
                    <div class="ct-field">
                        <label for="f_year">Year</label>
                        <select id="f_year" name="year" form="certFilterForm" class="form-select">
                            <option value="">Any</option>
                            @for ($y = now()->year; $y >= now()->year - 10; $y--)
                                <option value="{{ $y }}" @selected((string) ($filters['year'] ?? '') === (string) $y)>{{ $y }}</option>
                            @endfor
                        </select>
                    </div>
                    <div class="ct-field">
                        <label for="f_month">Month</label>
                        <select id="f_month" name="month" form="certFilterForm" class="form-select">
                            <option value="">Any</option>
                            @foreach ($months as $num => $name)
                                <option value="{{ $num }}" @selected((string) ($filters['month'] ?? '') === (string) $num)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="ct-field">
                        <label for="f_day">Day</label>
                        <input id="f_day" type="number" name="day" form="certFilterForm" min="1" max="31" class="form-control" value="{{ $filters['day'] ?? '' }}" placeholder="e.g. 14">
                    </div>
                    <div class="ct-field">
                        <label for="f_region">Region</label>
                        <input id="f_region" type="text" name="region" form="certFilterForm" class="form-control" list="certRegionList" value="{{ $filters['region'] ?? '' }}" placeholder="e.g. Busoga Muslim Region" maxlength="100">
                        <datalist id="certRegionList"></datalist>
                    </div>
                    <div class="ct-field">
                        <label for="f_district">District</label>
                        <input id="f_district" type="text" name="district" form="certFilterForm" class="form-control" list="certDistrictList" value="{{ $filters['district'] ?? '' }}" placeholder="e.g. Bugweri" maxlength="100">
                        <datalist id="certDistrictList"></datalist>
                    </div>
                    <div class="ct-field">
                        <label for="f_county">County</label>
                        <input id="f_county" type="text" name="county" form="certFilterForm" class="form-control" value="{{ $filters['county'] ?? '' }}" placeholder="e.g. Namalemba County" maxlength="100">
                    </div>
                    <div class="ct-filter-actions">
                        <button type="submit" form="certFilterForm" class="ml-btn ct-btn-solid"><i class="bx bx-search-alt"></i>Apply filters</button>
                        @if ($filtersActive)
                            <a href="{{ $clearUrl }}" class="ml-btn ct-btn-line"><i class="bx bx-x"></i>Clear</a>
                        @endif
                    </div>
                </div>
            </details>

            {{-- ============ TABLE ============ --}}
            <section class="ml-card">
                <div class="ml-card-head">
                    <b>{{ $typeLabel }} certificates</b>
                    <span>
                        {{ number_format($results->total()) }} certified {{ \Illuminate\Support\Str::plural('record', $results->total()) }}
                        @if ($q !== '') matching <mark>{{ $q }}</mark> @endif
                    </span>
                </div>

                <div class="ct-selbar" id="ct-selbar" hidden>
                    <span><b data-selected-count>0</b> selected on this page</span>
                    <span class="ct-selbar-limit">Up to {{ $bulkLimit }} per print</span>
                    <button type="button" class="ct-link" id="ct-clear-sel">Clear selection</button>
                    <button type="button" class="ct-btn-print" id="ct-print-bar"><i class="bx bx-printer"></i>Print selected</button>
                </div>

                <div class="ml-scroll">
                    <table class="ml-table">
                        <thead>
                            <tr>
                                <th class="ct-check"><input type="checkbox" id="selectAllCerts" aria-label="Select all certificates on this page" @disabled($results->isEmpty())></th>
                                <th>Certificate</th>
                                <th>Name(s)</th>
                                <th>Location</th>
                                <th>Registered</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($results as $record)
                                @php
                                    $values = collect($editableFields)->mapWithKeys(fn ($f) => [$f => $record->{$f}]);
                                    $ref = $record->application_id ?? $record->id;
                                @endphp
                                <tr data-id="{{ $record->id }}">
                                    <td class="ct-check"><input type="checkbox" class="certRowCheckbox" value="{{ $record->id }}" aria-label="Select certificate {{ $ref }}"></td>
                                    <td>
                                        <div class="ml-ref">
                                            <span class="ml-ref-ico"><i class="bx {{ $icon }}"></i></span>
                                            <div>
                                                <code>#{{ $ref }}</code>
                                                <span class="ml-pill s-done ct-pill">Certified</span>
                                            </div>
                                        </div>
                                    </td>
                                    <td><span class="ml-name">{{ \App\Http\Controllers\Helper::certificateDisplayName($type, $record) }}</span></td>
                                    <td>
                                        <div class="ml-facts">
                                            <span class="ml-fact"><i class="bx bx-map"></i>{{ $record->officer_region ?: '—' }}</span>
                                            <span class="ml-fact {{ $record->officer_district ? '' : 'is-empty' }}"><i class="bx bx-buildings"></i>{{ $record->officer_district ?: '—' }}</span>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="ml-when">
                                            <b>{{ $record->created_at?->format('j M Y') }}</b>
                                            <small>{{ $record->created_at?->format('H:i') }}</small>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="ml-acts">
                                            <a href="{{ route('certificates.preview', [$type, $record->id]) }}" data-docview data-docview-title="Certificate {{ $ref }}"
                                                class="ml-act ml-act--open" title="Preview / print" aria-label="Preview or print certificate {{ $ref }}"><i class="bx bx-show"></i></a>
                                            <button type="button" class="ml-act ml-act--edit quickEditBtn" title="Correct details before printing"
                                                aria-label="Edit certificate {{ $ref }}"
                                                data-id="{{ $record->id }}"
                                                data-ref="{{ $ref }}"
                                                data-fields='@json($editableFields)'
                                                data-values='@json($values)'><i class="bx bx-edit"></i></button>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" style="padding:0">
                                        <div class="ml-empty">
                                            <span class="ml-empty-ico"><i class="bx {{ ($q !== '' || $filtersActive) ? 'bx-search-alt' : 'bx-certification' }}"></i></span>
                                            <h5>{{ ($q !== '' || $filtersActive) ? 'No certificates match' : 'No certificates yet' }}</h5>
                                            <p>
                                                @if ($q !== '' || $filtersActive)
                                                    Nothing certified matches your search or filters. Check the spelling or widen the date and place.
                                                @else
                                                    Only completed {{ strtolower($typeLabel) }} applications hold a certificate. They will appear here once approved.
                                                @endif
                                            </p>
                                            @if ($q !== '' || $filtersActive)
                                                <a class="ml-btn" href="{{ $clearUrl }}"><i class="bx bx-x"></i>Clear search and filters</a>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if ($results->total() > 0)
                    <div class="ml-foot">
                        <small>
                            Showing {{ $results->firstItem() }}&ndash;{{ $results->lastItem() }} of {{ number_format($results->total()) }}
                            <span class="ct-perpage">
                                &middot; per page
                                @foreach ([25, 50, 100] as $n)
                                    <a href="{{ request()->fullUrlWithQuery(['per_page' => $n, 'page' => null]) }}" class="{{ $results->perPage() === $n ? 'is-on' : '' }}">{{ $n }}</a>
                                @endforeach
                            </span>
                        </small>
                        @if ($results->hasPages())
                            {{ $results->onEachSide(1)->links('pagination::bootstrap-5') }}
                        @endif
                    </div>
                @endif
            </section>
        </div>
    </div>

    {{-- Quick edit: correct the few printed details (Imam, venue...) without opening the full application. --}}
    <div class="modal fade" id="quickEditModal" tabindex="-1" aria-labelledby="quickEditTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header ct-modal-head">
                    <h5 class="modal-title" id="quickEditTitle">Correct details before printing</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="ct-modal-note">Certificate <b id="quickEditRef"></b>. Leave a box empty to keep what is already recorded. Every change is written to the audit trail.</p>
                    <div id="quickEditFieldsContainer"></div>
                    <div class="ct-modal-error" id="quickEditError" hidden></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-success px-4" id="saveQuickEditBtn">Save changes</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/umsc-certificates.js') }}?v={{ $v('js/umsc-certificates.js') }}"></script>
@endpush
