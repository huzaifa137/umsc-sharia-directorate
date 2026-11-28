@extends('layouts.app')

@section('content')
    <div class="container-xxl flex-grow-1 container-p-y">
        <div class="d-flex justify-content-between align-items-end mb-4 pb-3 border-bottom">
            <div>
                <h2 class="mb-1 fw-bold" style="font-family: 'Algerian', sans-serif;">INHERITANCE RECYCLE BIN</h2>
                <p class="mb-0 text-muted">
                    Deleted applications wait here for {{ $retentionDays }} days. Restore one to bring it back exactly as it was;
                    after that the record and its documents are erased automatically.
                </p>
            </div>
            <a href="{{ route('inheritance.status.applications', 100) }}" class="btn btn-outline-secondary btn-sm">
                <i class="bx bx-arrow-back me-1"></i> All applications
            </a>
        </div>

        <div class="card border-0 shadow-sm" style="border-radius: 16px;">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-4">Reference</th>
                            <th>Deceased</th>
                            <th>Estate value</th>
                            <th>Status when deleted</th>
                            <th>Deleted</th>
                            <th>Reason</th>
                            <th class="text-end pe-4">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($applications as $application)
                            @php
                                $daysLeft = max(0, $retentionDays - (int) $application->deleted_at->diffInDays(now()));
                                $remover = $removers[$application->deleted_by] ?? null;
                            @endphp
                            <tr data-row>
                                <td class="ps-4 fw-semibold">{{ $application->application_id }}</td>
                                <td>
                                    {{ $application->deceased_name }}
                                    <div class="small text-muted">Died {{ optional($application->date_of_death)->format('j M Y') ?? 'date not recorded' }}</div>
                                </td>
                                <td class="text-nowrap">UGX {{ number_format((float) $application->total_estate_value) }}</td>
                                <td><span class="badge bg-label-secondary">{{ ucfirst($application->status === 'submitted' ? 'pending' : $application->status) }}</span></td>
                                <td>
                                    {{ $application->deleted_at->format('j M Y, H:i') }}
                                    @if ($remover)
                                        <div class="small text-muted">by {{ $remover->full_name }}</div>
                                    @endif
                                    <div class="small {{ $daysLeft <= 5 ? 'text-danger' : 'text-muted' }}">
                                        {{ $daysLeft }} {{ \Illuminate\Support\Str::plural('day', $daysLeft) }} left
                                    </div>
                                </td>
                                <td style="max-width: 280px;">{{ $application->deletion_reason ?: 'None given' }}</td>
                                <td class="text-end pe-4 text-nowrap">
                                    <button type="button" class="btn btn-sm btn-outline-success bin-restore" data-id="{{ $application->id }}">
                                        <i class="bx bx-undo me-1"></i>Restore
                                    </button>
                                    @if ($canPurge)
                                        <button type="button" class="btn btn-sm btn-outline-danger bin-purge"
                                            data-id="{{ $application->id }}" data-ref="{{ $application->application_id }}">
                                            <i class="bx bx-trash me-1"></i>Erase now
                                        </button>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center text-muted py-5">The recycle bin is empty.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($applications->hasPages())
                <div class="card-footer bg-transparent border-0 px-4 py-3">{{ $applications->links() }}</div>
            @endif
        </div>
    </div>

    <script>
        (function () {
            const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

            async function send(url, method, body) {
                const res = await fetch(url, {
                    method,
                    headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json' },
                    body: body ? JSON.stringify(body) : undefined
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok || data.success === false) {
                    const first = data.errors ? Object.values(data.errors)[0][0] : null;
                    throw new Error(first || data.message || ('Request failed (' + res.status + ')'));
                }
                return data;
            }

            document.addEventListener('click', function (e) {
                const restore = e.target.closest('.bin-restore');
                const purge = e.target.closest('.bin-purge');

                if (restore) {
                    Swal.fire({
                        title: 'Restore this application?',
                        text: 'It returns to the lists, search and certificate checks with the status it had.',
                        icon: 'question',
                        showCancelButton: true,
                        confirmButtonText: 'Restore',
                        confirmButtonColor: '#16a34a',
                        showLoaderOnConfirm: true,
                        preConfirm: () => send(`/inheritance/${restore.dataset.id}/restore`, 'POST')
                            .catch(err => Swal.showValidationMessage(err.message))
                    }).then(r => {
                        if (r.isConfirmed) location.reload();
                    });
                }

                if (purge) {
                    const ref = purge.dataset.ref;
                    Swal.fire({
                        title: 'Erase permanently?',
                        html: 'This deletes <b>all information, the heirs, the assets and every uploaded document</b> for this application. It cannot be undone.<br>' +
                              'Only the reference number is kept, so a printed certificate reads as <i>withdrawn</i> when checked.' +
                              '<br><br>Type <b>' + ref + '</b> to confirm.',
                        icon: 'warning',
                        input: 'text',
                        inputPlaceholder: ref,
                        showCancelButton: true,
                        confirmButtonText: 'Next',
                        confirmButtonColor: '#dc2626',
                        inputValidator: v => (v || '').trim().toUpperCase() !== ref.toUpperCase() ? 'The reference does not match.' : undefined
                    }).then(first => {
                        if (!first.isConfirmed) return;

                        Swal.fire({
                            title: 'Reason for erasing',
                            input: 'textarea',
                            inputPlaceholder: 'e.g. Duplicate, entered in error, legal request',
                            inputValidator: v => (!v || v.trim().length < 5) ? 'Please give a reason (at least 5 characters).' : undefined,
                            showCancelButton: true,
                            confirmButtonText: 'Erase permanently',
                            confirmButtonColor: '#dc2626',
                            showLoaderOnConfirm: true,
                            preConfirm: reason => send(`/inheritance/${purge.dataset.id}/purge`, 'DELETE', { reason: reason.trim(), confirm: first.value.trim() })
                                .catch(err => Swal.showValidationMessage(err.message))
                        }).then(done => {
                            if (!done.isConfirmed || !done.value) return;
                            Swal.fire({ icon: 'success', title: 'Erased', text: done.value.message, confirmButtonColor: '#16a34a' })
                                .then(() => location.reload());
                        });
                    });
                }
            });
        })();
    </script>
@endsection
