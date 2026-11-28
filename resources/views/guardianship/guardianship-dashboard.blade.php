@php
    use Illuminate\Support\Facades\Storage;
@endphp
@extends('layouts.app')

@section('content')
    <div class="container-xxl flex-grow-1 container-p-y">
        @push('md-extra')
            <h2 class="ud-heading"><i class="bx bx-folder-open" aria-hidden="true"></i><span>Applications</span></h2>

            <div class="md-section-head">
                <div>
                    <h3>Latest applications</h3>
                    <p>Newest wards and guardians in your scope</p>
                </div>
                <a href="{{ route('guardianship.status.applications', ['statusId' => 100]) }}" class="ud-go">View all &rarr;</a>
            </div>

            @if ($applications->count())
                <div class="ud-case-grid">
                    @foreach ($applications as $application)
                        <article class="md-case">
                            <div class="md-case__top">
                                <span class="ui-id">#{{ $application->application_id }}</span>
                                <x-ui.status-badge :status="$application->status" />
                            </div>
                            <div class="md-case__who">
                                @if ($application->ward_photo_path)
                                    <img class="md-avatar" src="{{ Storage::url($application->ward_photo_path) }}" alt="{{ $application->ward_name }}">
                                @else
                                    <span class="md-avatar"><i class="bx bx-child" aria-hidden="true"></i></span>
                                @endif
                                <div>
                                    <h3>{{ $application->ward_name }}</h3>
                                    <span class="ud-sub">{{ $application->ward_age }} years · {{ ucfirst($application->ward_gender) }}</span>
                                </div>
                            </div>
                            <dl>
                                <div><dt>Guardian</dt><dd>{{ $application->guardian_name }}</dd></div>
                                <div><dt>Relationship</dt><dd>{{ ucfirst($application->relationship_to_ward) }}</dd></div>
                                <div><dt>Type</dt><dd>{{ ucfirst($application->guardianship_type) }}</dd></div>
                                <div><dt>Contact</dt><dd>{{ $application->guardian_phone }}</dd></div>
                            </dl>
                            <div class="md-case__foot">
                                <span><i class="bx bx-calendar" aria-hidden="true"></i> {{ $application->created_at->format('d M Y') }}</span>
                                <a href="{{ url('guardianship-status-applications/100') }}" class="ud-go">View details &rarr;</a>
                            </div>
                        </article>
                    @endforeach
                </div>
                @if ($applications->hasPages())
                    <div class="mt-4">{{ $applications->links('pagination::bootstrap-5') }}</div>
                @endif
            @else
                <section class="md-card">
                    <x-ui.empty-state title="No guardianship applications yet" text="Applications submitted in your area will appear here." />
                </section>
            @endif
        @endpush

        @include('layouts.views.module-dashboard', ['dash' => $dash])
    </div>
@endsection
