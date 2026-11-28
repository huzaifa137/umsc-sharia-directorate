@extends('layouts.app')

@section('content')
    <div class="container-xxl flex-grow-1 container-p-y">
        @push('md-extra')
            <h2 class="ud-heading"><i class="bx bx-folder-open" aria-hidden="true"></i><span>Records</span></h2>

            <section class="md-card">
                <div class="md-card__head">
                    <div>
                        <h3>Recent records</h3>
                        <p>Latest conversions in your scope</p>
                    </div>
                    <label class="md-search mb-0">
                        <i class="bx bx-search" aria-hidden="true"></i>
                        <input type="search" id="searchInput" placeholder="Search ID, name, date, status"
                            aria-label="Search records">
                    </label>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 ui-table">
                        <thead>
                            <tr>
                                <th>Record</th>
                                <th>Former name</th>
                                <th>New name</th>
                                <th>Registered</th>
                                <th>Status</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($applications as $application)
                                <tr class="application-row"
                                    data-search="{{ strtolower($application->application_id . ' ' . $application->former_names . ' ' . $application->new_names . ' ' . $application->created_at . ' ' . $application->status) }}">
                                    <td><span class="ui-id">#{{ $application->application_id }}</span></td>
                                    <td>{{ trim($application->former_names) }}</td>
                                    <td>{{ trim($application->new_names) }}</td>
                                    <td>{{ $application->created_at }}</td>
                                    <td><x-ui.status-badge :status="$application->status" /></td>
                                    @include('layouts.views.converts-action')
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6">
                                        <x-ui.empty-state title="No convert records yet"
                                            text="Registered converts will appear here." />
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @include('layouts.views.converts-action-modals')
                @include('layouts.views.shared-status-modal')
                @include('layouts.views.case-modal-styles')

                @if ($applications->hasPages())
                    <div class="md-card__foot">{{ $applications->links('pagination::bootstrap-5') }}</div>
                @endif
            </section>
        @endpush

        @include('layouts.views.module-dashboard', ['dash' => $dash])
    </div>

    <script>
        (function () {
            var input = document.getElementById('searchInput');
            if (!input) return;
            input.addEventListener('keyup', function () {
                var q = this.value.toLowerCase();
                document.querySelectorAll('.application-row').forEach(function (row) {
                    row.style.display = (row.getAttribute('data-search') || '').includes(q) ? '' : 'none';
                });
            });
        })();
    </script>
@endsection
