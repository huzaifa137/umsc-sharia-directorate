@extends('layouts.app')

{{--
    Bulk import: same banner, stat tiles and table card as the application lists (umsc-module-list.css + umsc-bulk-import.css).
    The upload, preview and commit flow lives in public/js/umsc-bulk-import.js and is driven by the data-* attributes on #bi-root.
    $batches = paginated history   $history = imports / created / errors / last across every import
--}}
@section('content')
    @php
        $v = fn (string $f) => @filemtime(public_path($f));
        $types = [
            'imaam_directory' => ['bx-buildings', 'Imaam directory', 'Mosques and their Imaams. Creates Imaam accounts.',
                ['Region', 'District', 'County', 'Mosque', 'Imaam', 'Location', 'Contact', 'Deputy Imaam', 'Deputy contact'],
                'Merged Region, District and County cells are filled in automatically.'],
            'district_khadhi' => ['bx-landscape', 'District Khadhis', 'One account per District Khadhi.',
                ['Name', 'District', 'Contact'], 'Optional: Email.'],
            'regional_assistant' => ['bx-map-alt', 'Regional Assistants', 'One account per Regional Assistant.',
                ['Name', 'Region', 'Contact'], 'Optional: Email.'],
        ];
    @endphp

    <link rel="stylesheet" href="{{ asset('css/umsc-module-list.css') }}?v={{ $v('css/umsc-module-list.css') }}">
    <link rel="stylesheet" href="{{ asset('css/umsc-bulk-import.css') }}?v={{ $v('css/umsc-bulk-import.css') }}">

    <div class="container-xxl flex-grow-1 container-p-y">
        <div class="ml bi" id="bi-root" style="--mod: #136a3b"
            data-preview-url="{{ route('bulk-import.preview') }}"
            data-commit-url="{{ route('bulk-import.commit') }}"
            data-batch-url="{{ url('bulk-import/batch') }}">

            {{-- ============ HERO ============ --}}
            <section class="ml-hero" aria-label="Bulk import">
                <div class="ml-hero-grid">
                    <div>
                        <nav class="ml-crumbs" aria-label="Breadcrumb">
                            <a href="{{ route('user.dashboard') }}">Dashboard</a><i class="bx bx-chevron-right"></i>
                            <span>Records &amp; publishing</span><i class="bx bx-chevron-right"></i>
                            <span>Bulk import</span>
                        </nav>
                        <h1 class="ml-title"><i class="bx bx-cloud-upload ml-title-ico" aria-hidden="true"></i>Bulk import</h1>
                        <p class="ml-lede">
                            Load the mosque and Imaam directory, or create District Khadhi and Regional Assistant accounts from an Excel sheet.
                            You always see a preview first, and nothing is created until you confirm.
                        </p>
                        <div class="ml-hero-actions">
                            <a href="#bi-upload" class="ml-btn ml-btn--gold"><i class="bx bx-upload"></i>Start an import</a>
                            <a href="#bi-history" class="ml-btn"><i class="bx bx-history"></i>Import history</a>
                        </div>
                    </div>

                    <div class="ml-stats">
                        <div class="ml-stat is-on">
                            <i class="bx bx-buildings ml-stat-ico t-all"></i>
                            <div><b>{{ number_format($mosqueCount) }}</b><span>Mosques in directory</span></div>
                        </div>
                        <div class="ml-stat">
                            <i class="bx bx-user-check ml-stat-ico t-green"></i>
                            <div><b>{{ number_format($imaamAccountCount) }}</b><span>Imaams linked</span></div>
                        </div>
                        <div class="ml-stat">
                            <i class="bx bx-landscape ml-stat-ico t-all"></i>
                            <div><b>{{ number_format($districtKhadhiCount) }}</b><span>District Khadhis</span></div>
                        </div>
                        <div class="ml-stat">
                            <i class="bx bx-map-alt ml-stat-ico t-all"></i>
                            <div><b>{{ number_format($regionalAssistantCount) }}</b><span>Regional Assistants</span></div>
                        </div>
                    </div>
                </div>
            </section>

            <ol class="bi-steps" id="bi-steps" aria-label="Import progress">
                <li class="is-current" data-step="1">Choose a file</li>
                <li data-step="2">Review the preview</li>
                <li data-step="3">Confirm the import</li>
            </ol>

            <div class="bi-layout">
                {{-- ============ UPLOAD ============ --}}
                <section class="bi-panel" id="bi-upload" aria-label="Upload">
                    <header><b>New import</b><span>Nothing is created until you confirm the preview.</span></header>
                    <div class="bi-body">
                        <div class="bi-types" role="radiogroup" aria-label="What are you importing?">
                            @foreach ($types as $key => [$icon, $title, $text])
                                <label class="bi-type">
                                    <input type="radio" name="import_type" value="{{ $key }}" @checked($loop->first)>
                                    <span><i class="bx {{ $icon }}" aria-hidden="true"></i><b>{{ $title }}</b><small>{{ $text }}</small></span>
                                </label>
                            @endforeach
                        </div>

                        @foreach ($types as $key => $t)
                            <div class="bi-cols {{ $loop->first ? '' : 'd-none' }}" data-cols="{{ $key }}">
                                <b>Columns, in the first row:</b>
                                @foreach ($t[3] as $col)<code>{{ $col }}</code> @endforeach
                                <div class="mt-1">{{ $t[4] }}</div>
                            </div>
                        @endforeach

                        <div id="bi-drop" class="bi-drop" tabindex="0" role="button" aria-label="Choose a spreadsheet to upload">
                            <i class="bx bx-spreadsheet" aria-hidden="true"></i>
                            <strong>Drop an Excel file here, or click to browse</strong>
                            <small>.xlsx or .xls, up to 10 MB</small>
                            <input type="file" id="bi-file" accept=".xlsx,.xls" class="d-none">
                        </div>

                        <div id="bi-chosen" class="bi-file d-none">
                            <span><i class="bx bx-file" aria-hidden="true"></i><em id="bi-chosen-name"></em></span>
                            <button type="button" class="bi-x" id="bi-remove" aria-label="Remove file"><i class="bx bx-x"></i></button>
                        </div>

                        <button type="button" id="bi-preview-btn" class="bi-btn mt-3" disabled><i class="bx bx-search-alt"></i>Preview import</button>

                        <div id="bi-result" class="d-none mt-4" aria-live="polite">
                            <h3 class="h6 mb-3">Preview</h3>
                            <div class="bi-tiles" id="bi-tiles"></div>
                            <div id="bi-issues" class="bi-issues d-none"></div>
                            <p id="bi-skip-note" class="bi-note d-none"></p>
                            <div class="bi-scroll">
                                <table>
                                    <thead><tr id="bi-head"></tr></thead>
                                    <tbody id="bi-body"></tbody>
                                </table>
                            </div>
                            <div class="d-flex flex-wrap gap-2">
                                <button type="button" id="bi-commit-btn" class="bi-btn bi-btn--gold"><i class="bx bx-check-shield"></i>Confirm and import</button>
                                <button type="button" id="bi-cancel-btn" class="bi-btn bi-btn--ghost">Choose another file</button>
                            </div>
                        </div>
                    </div>
                </section>

                {{-- ============ HISTORY ============ --}}
                <section class="ml-card" id="bi-history" aria-label="Import history">
                    <div class="ml-card-head">
                        <b>Recent imports</b>
                        <span>
                            {{ number_format($history['imports']) }} {{ \Illuminate\Support\Str::plural('import', $history['imports']) }}
                            @if ($history['imports']) &middot; {{ number_format($history['created']) }} created @endif
                        </span>
                    </div>

                    @if ($batches->count())
                        <div class="ml-scroll">
                            <table class="ml-table">
                                <thead><tr><th>Import</th><th>Result</th><th><span class="visually-hidden">Rows</span></th></tr></thead>
                                <tbody>
                                    @foreach ($batches as $batch)
                                        <tr>
                                            <td>
                                                <span class="bi-hist-name">{{ $batch->type_label }}</span>
                                                <span class="bi-hist-sub" title="{{ $batch->original_filename }}">{{ $batch->original_filename ?? 'Unknown file' }}</span>
                                                <span class="bi-hist-sub">{{ $batch->created_at->format('d M Y, H:i') }} &middot; {{ $batch->creator->full_name ?? 'System' }}</span>
                                            </td>
                                            <td>
                                                <div class="bi-hist-res">
                                                    <span class="ml-pill s-done">{{ number_format($batch->created_count) }} created</span>
                                                    @if ($batch->duplicate_count)<span class="ml-pill s-pending">{{ number_format($batch->duplicate_count) }} skipped</span>@endif
                                                    @if ($batch->error_count)<span class="ml-pill s-rejected">{{ number_format($batch->error_count) }} errors</span>@endif
                                                </div>
                                            </td>
                                            <td><button type="button" class="bi-view js-batch" data-id="{{ $batch->id }}"><i class="bx bx-list-ul"></i>Rows</button></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <div class="ml-foot">
                            <small>Showing {{ $batches->firstItem() }}&ndash;{{ $batches->lastItem() }} of {{ number_format($batches->total()) }}</small>
                            @if ($batches->hasPages()){{ $batches->links('pagination::bootstrap-5') }}@endif
                        </div>
                    @else
                        <div class="ml-empty">
                            <span class="ml-empty-ico"><i class="bx bx-cloud-upload"></i></span>
                            <h5>No imports yet</h5>
                            <p>Imports you run will be listed here, with the outcome of every row.</p>
                        </div>
                    @endif
                </section>
            </div>
        </div>
    </div>

    {{-- Credentials shown once after account imports --}}
    <div class="modal fade bi-modal" id="bi-cred-modal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false" aria-labelledby="bi-cred-title" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header"><h5 class="modal-title" id="bi-cred-title">Import complete: save these credentials</h5></div>
                <div class="modal-body">
                    <p class="bi-warn">These temporary passwords are shown <b>only once</b> and are not stored anywhere readable. Download them now and share each one securely. Each officer must set a new password at first sign-in.</p>
                    <table>
                        <thead><tr><th>Name</th><th>Region</th><th>District</th><th>Username</th><th>Temporary password</th></tr></thead>
                        <tbody id="bi-cred-body"></tbody>
                    </table>
                </div>
                <div class="modal-footer">
                    <button type="button" class="bi-btn bi-btn--ghost" id="bi-cred-download"><i class="bx bx-download"></i>Download CSV</button>
                    <button type="button" class="bi-btn" id="bi-cred-done">Done</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Row-by-row outcome of one past import --}}
    <div class="modal fade bi-modal" id="bi-batch-modal" tabindex="-1" aria-labelledby="bi-batch-title" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="bi-batch-title">Import rows</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p id="bi-batch-meta" class="text-muted small"></p>
                    <div class="bi-tabs" id="bi-batch-tabs">
                        <button type="button" class="is-on" data-status="">All</button>
                        <button type="button" data-status="created">Created</button>
                        <button type="button" data-status="duplicate">Skipped</button>
                        <button type="button" data-status="error">Errors</button>
                    </div>
                    <table>
                        <thead><tr><th>Row</th><th>Result</th><th>Name</th><th>Place</th><th>Note</th></tr></thead>
                        <tbody id="bi-batch-body"></tbody>
                    </table>
                    <div class="text-center mt-3"><button type="button" class="bi-btn bi-btn--ghost d-none" id="bi-batch-more">Load more rows</button></div>
                </div>
            </div>
        </div>
    </div>

    <script src="{{ asset('js/umsc-bulk-import.js') }}?v={{ $v('js/umsc-bulk-import.js') }}" defer></script>
@endsection
