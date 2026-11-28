@extends('layouts.app')

{{-- Inheritance Registry dashboard: shared layout, green accent (see layouts/views/registry-dashboard.blade.php). --}}
@section('content')
    <div class="container-xxl flex-grow-1 container-p-y">
        @push('rg-extra')
            <section class="rg-wide" aria-label="Applications">
                <h2 class="rg-heading"><span>Applications</span></h2>

                <article class="rg-card rg-card--flush">
                    <div class="rg-table__head">
                        <div>
                            <h2>Recent applications</h2>
                            <p>Latest estates in your scope</p>
                        </div>
                        <label class="rg-search">
                            <i class="bx bx-search" aria-hidden="true"></i>
                            <input type="search" id="inheritanceSearch" placeholder="Search file ID, deceased, value, status"
                                aria-label="Search applications">
                        </label>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 ui-table">
                            <thead>
                                <tr>
                                    <th>File ID</th>
                                    <th>Deceased</th>
                                    <th>Estimated value</th>
                                    <th>Status</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($applications as $application)
                                    <tr>
                                        <td><span class="ui-id">#{{ $application->application_id }}</span></td>
                                        <td>
                                            Late {{ $application->deceased_name }}
                                            <span class="ui-sub">Died {{ \Carbon\Carbon::parse($application->date_of_death)->format('d M Y') }}</span>
                                        </td>
                                        <td>UGX {{ number_format($application->total_estate_value) }}</td>
                                        <td><x-ui.status-badge :status="$application->status" /></td>
                                        @include('layouts.views.inheritance-actions')
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5">
                                            <x-ui.empty-state title="No inheritance applications yet"
                                                text="Applications submitted in your area will appear here." />
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    @include('layouts.views.inheritance-actions-modals')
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
            var input = document.getElementById('inheritanceSearch');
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
