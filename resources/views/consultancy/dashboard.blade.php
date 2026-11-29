@extends('layouts.app')

{{-- Consultancy Registry dashboard: shared layout, green accent (see layouts/views/registry-dashboard.blade.php). --}}
@section('content')
    <div class="container-xxl flex-grow-1 container-p-y">
        @push('rg-extra')
            <section class="rg-wide" aria-label="Applications">
                <h2 class="rg-heading"><span>Applications</span></h2>

                <article class="rg-card rg-card--flush">
                    <div class="rg-table__head">
                        <div>
                            <h2>Recent requests</h2>
                            <p>Latest requests in your scope</p>
                        </div>
                        <label class="rg-search">
                            <i class="bx bx-search" aria-hidden="true"></i>
                            <input type="search" id="consultancySearch" placeholder="Search reference, applicant, subject, status"
                                aria-label="Search applications">
                        </label>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 ui-table">
                            <thead>
                                <tr>
                                    <th>Reference</th>
                                    <th>Applicant</th>
                                    <th>Subject</th>
                                    <th>Status</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($applications as $application)
                                    <tr>
                                        <td><span class="ui-id">#{{ $application->application_id }}</span></td>
                                        <td>
                                            {{ $application->applicant_name }}
                                            <span class="ui-sub">{{ $application->applicant_phone }} · {{ $application->applicant_district ?: '—' }}</span>
                                        </td>
                                        <td>
                                            {{ \Illuminate\Support\Str::limit((string) $application->subject, 60) }}
                                            <span class="ui-sub">{{ $application->consultation_type_label }}@if (in_array($application->urgency, ['urgent', 'emergency'], true)) · {{ ucfirst($application->urgency) }}@endif</span>
                                        </td>
                                        <td><x-ui.status-badge :status="$application->status" :label="$application->status_label" /></td>
                                        @include('layouts.views.consultancy-actions')
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5">
                                            <x-ui.empty-state title="No consultation requests yet"
                                                text="Requests lodged in your area will appear here." />
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    @include('layouts.views.consultancy-actions-modals')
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
            var input = document.getElementById('consultancySearch');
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
