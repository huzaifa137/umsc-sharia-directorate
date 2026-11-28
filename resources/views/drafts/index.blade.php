@extends('layouts.app')

@section('content')
    <div class="container-xxl flex-grow-1 container-p-y">
        <div class="d-flex justify-content-between align-items-end mb-4 pb-3 border-bottom">
            <div>
                <h2 class="mb-1 fw-bold">My drafts</h2>
                <p class="mb-0 text-muted">
                    Unfinished applications you started on this device. Pick one to carry on where you stopped.
                    Drafts are kept for 30 days and are only visible to you on this browser.
                </p>
            </div>
        </div>

        <div id="drafts-root" data-user="{{ auth()->id() }}" data-forms='@json($forms)'>
            <ul class="nav nav-pills mb-3" id="drafts-tabs"></ul>
            <div class="card border-0 shadow-sm" style="border-radius: 16px;">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-4">Draft</th>
                                <th>Form</th>
                                <th>Progress</th>
                                <th>Last saved</th>
                                <th class="text-end pe-4">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="drafts-body"></tbody>
                    </table>
                </div>
                <div id="drafts-empty" class="text-center text-muted py-5" hidden>
                    <i class="bx bx-folder-open fs-1 d-block mb-2"></i>
                    No unfinished drafts here.
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/umsc-form-kit.js') }}?v={{ @filemtime(public_path('js/umsc-form-kit.js')) }}"></script>
    <script src="{{ asset('js/umsc-drafts-page.js') }}?v={{ @filemtime(public_path('js/umsc-drafts-page.js')) }}"></script>
@endpush
