@extends('layouts.app')

{{-- Guardianship Registry dashboard: shared layout, green accent (see layouts/views/registry-dashboard.blade.php). --}}
@section('content')
    <div class="container-xxl flex-grow-1 container-p-y">
        @push('rg-extra')
            <section class="rg-wide" aria-label="Applications">
                <h2 class="rg-heading"><span>Applications</span></h2>

                <article class="rg-card rg-card--flush">
                    <div class="rg-table__head">
                        <div>
                            <h2>Recent applications</h2>
                            <p>Latest wards and guardians in your scope</p>
                        </div>
                        <label class="rg-search">
                            <i class="bx bx-search" aria-hidden="true"></i>
                            <input type="search" id="guardianshipSearch" placeholder="Search file ID, ward, guardian, status"
                                aria-label="Search applications">
                        </label>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 ui-table">
                            <thead>
                                <tr>
                                    <th>File ID</th>
                                    <th>Ward</th>
                                    <th>Guardian</th>
                                    <th>Status</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($applications as $application)
                                    <tr>
                                        <td><span class="ui-id">#{{ $application->application_id }}</span></td>
                                        <td>
                                            {{ $application->ward_name }}
                                            <span class="ui-sub">{{ $application->ward_age }} years · {{ ucfirst($application->ward_gender) }} · {{ \Illuminate\Support\Str::headline((string) $application->guardianship_type) }}</span>
                                        </td>
                                        <td>
                                            {{ $application->guardian_name }}
                                            <span class="ui-sub">{{ \Illuminate\Support\Str::headline((string) $application->relationship_to_ward) }} · {{ $application->guardian_phone }}</span>
                                        </td>
                                        <td><x-ui.status-badge :status="$application->status" /></td>
                                        @include('layouts.views.guardianship-actions')
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5">
                                            <x-ui.empty-state title="No guardianship applications yet"
                                                text="Applications submitted in your area will appear here." />
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    @include('layouts.views.guardianship-actions-modals')
                    @include('layouts.views.shared-status-modal')
                    @include('layouts.views.case-modal-styles')

                    @if ($applications->hasPages())
                        <div class="rg-table__foot">{{ $applications->links('pagination::bootstrap-5') }}</div>
                    @endif
                </article>
            </section>
        @endpush

        @include('layouts.views.registry-dashboard', ['dash' => $dash])
    </div>

    <script>
        (function () {
            var input = document.getElementById('guardianshipSearch');
            if (!input) return;
            input.addEventListener('keyup', function () {
                var q = this.value.toLowerCase();
                document.querySelectorAll('.ui-table tbody tr').forEach(function (row) {
                    if (row.querySelector('td[colspan]')) return;
                    row.style.display = row.innerText.toLowerCase().includes(q) ? '' : 'none';
                });
            });
        })();
    </script>
@endsection
