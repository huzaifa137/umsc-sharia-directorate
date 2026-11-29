@extends('layouts.app')

@section('content')
@php
    use Illuminate\Support\Facades\Storage;
    use App\Services\AccessControl;

    $c = $consultancy;
    $isFull = AccessControl::hasFullAccess();
    $open = $c->isOpen();

    $canReview = AccessControl::can('consultancy.review') && $open;
    $canSign = AccessControl::can('consultancy.sign') && $c->status === 'reviewed';
    $canReject = AccessControl::can('consultancy.review') && $open;
    $canChange = $isFull;
    $canEdit = AccessControl::can('consultancy.edit') && (in_array($c->status, ['submitted', 'under_review'], true) || $isFull);
    $canDelete = AccessControl::can('consultancy.delete') && ($isFull || in_array($c->status, ['submitted', 'under_review', 'rejected'], true));
    $canPrint = $c->isIssued();
    $awaitingReview = in_array($c->status, ['submitted', 'under_review'], true);
    $csLabels = [
        'capacity' => \App\Support\FormOptions::consultationCapacities(),
        'mode' => \App\Support\FormOptions::consultationModes(),
        'urgency' => \App\Support\FormOptions::consultationUrgencies(),
        'referral' => \App\Support\FormOptions::consultationReferrals(),
        'idType' => \App\Support\FormOptions::foreignIdTypes(),
    ];
    $nil = '<span class="rec-nil">Not provided</span>';
    $address = collect([$c->applicant_village, $c->applicant_parish, $c->applicant_sub_county, $c->applicant_municipality, $c->applicant_district])->filter()->implode(', ') ?: $c->applicant_address;

    $nin = trim((string) $c->applicant_nin);
    $ninMasked = $nin === '' ? null : (strlen($nin) > 6 ? substr($nin, 0, 3) . str_repeat('•', max(strlen($nin) - 6, 3)) . substr($nin, -3) : str_repeat('•', strlen($nin)));
    $hasResponse = $c->islamic_guidance || $c->recommendation || $c->conditions || $c->restrictions;
    $urgent = in_array($c->urgency, ['urgent', 'emergency'], true);
    $days = $c->created_at ? (int) $c->created_at->diffInDays(now()) : 0;
@endphp

<link rel="stylesheet" href="{{ asset('css/umsc-records.css') }}">
<link rel="stylesheet" href="{{ asset('css/umsc-records-v2.css') }}?v={{ @filemtime(public_path('css/umsc-records-v2.css')) }}">

<div class="container-xxl flex-grow-1 container-p-y rec" style="--mod: #5d6b62" id="rec" data-reference="{{ $c->application_id }}">

    @if (session('success') || session('error'))
        <div class="alert alert-{{ session('success') ? 'success' : 'danger' }} mb-4" role="alert">{{ session('success') ?? session('error') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger mb-4" role="alert">{{ $errors->first() }}</div>
    @endif

    @if ($c->status === 'rejected')
        <div class="alert alert-danger mb-4" role="alert"><strong>Rejected.</strong> {{ $c->rejection_reason ?: 'No reason was recorded.' }}</div>
    @endif
    @if (session('warning'))
        <div class="alert alert-warning mb-4" role="alert">{{ session('warning') }}</div>
    @endif

    <x-ui.hero :title="$c->subject ?: $c->applicant_name" icon="bx-conversation" color="#5d6b62"
        :lede="'Consultancy · ' . $c->application_id . ' · ' . $c->applicant_name"
        :crumbs="['Dashboard' => route('user.dashboard'), 'Consultancy' => route('consultancy.dashboard'), $c->application_id => null]"
        :stats="[
            ['label' => 'Status', 'value' => $c->status_label, 'icon' => $c->isIssued() ? 'bx-check-circle' : ($c->status === 'rejected' ? 'bx-x-circle' : 'bx-time-five'), 'tone' => $c->isIssued() ? 'green' : ($c->status === 'rejected' ? 'red' : 'amber')],
            ['label' => 'Urgency', 'value' => ucfirst((string) ($c->urgency ?: 'normal')), 'icon' => 'bx-alarm-exclamation', 'tone' => $urgent ? 'red' : 'all'],
            ['label' => 'Lodged', 'value' => optional($c->created_at)->format('d M Y') ?? '—', 'icon' => 'bx-calendar', 'tone' => 'all'],
            ['label' => $c->isIssued() ? 'Signed' : 'Days open', 'value' => $c->isIssued() ? optional($c->signed_at)->format('d M Y') : $days, 'icon' => 'bx-edit', 'tone' => 'all'],
        ]">
        <a href="{{ route('consultancy.status.applications', 100) }}" class="ml-btn"><i class="bx bx-list-ul"></i> Consultancy list</a>
        @if ($canEdit)
            <a href="{{ route('consultancy.edit', $c->id) }}" class="ml-btn"><i class="bx bx-edit-alt"></i> Edit</a>
        @endif
        <button type="button" class="ml-btn" data-rec-print><i class="bx bx-printer"></i> Print page</button>
        @if ($canPrint)
            <a href="{{ route('consultancy.print', $c->id) }}" data-docview data-docview-title="Consultation certificate" class="ml-btn ml-btn--gold"><i class="bx bx-certification"></i> Certificate</a>
        @endif
    </x-ui.hero>

    <dl class="rec-strip">
        <div>
            <dt>Reference</dt>
            <dd><span class="rec-ref">{{ $c->application_id }}</span> <button type="button" class="rec-link" data-rec-copy>Copy</button></dd>
        </div>
        <div><dt>Applicant</dt><dd>{{ $c->applicant_name }}</dd></div>
        <div><dt>Type</dt><dd>{{ $c->consultation_type_label }}</dd></div>
        @if ($urgent)<div><dt>Urgency</dt><dd><strong style="color:#c62828">{{ ucfirst($c->urgency) }}</strong></dd></div>@endif
        <div><dt>Lodged</dt><dd>{{ $c->created_at?->format('d M Y, H:i') }}</dd></div>
    </dl>

    <div class="rec-layout">
        <nav class="rec-index" aria-label="Sections">
            <p class="rec-index__title">On this page</p>
            <ol>
                <li><a href="#sec-applicant" data-rec-nav="sec-applicant">Applicant</a></li>
                <li><a href="#sec-consultation" data-rec-nav="sec-consultation">Consultation</a></li>
                @if ($hasResponse)<li><a href="#sec-guidance" data-rec-nav="sec-guidance">Guidance and response</a></li>@endif
            </ol>
        </nav>

        <div class="rec-main">
            <section class="rec-sec" id="sec-applicant">
                <header class="rec-sec__head"><h2>Applicant</h2></header>
                <dl class="rec-dl">
                    <div class="rec-dl__row"><dt>Full name</dt><dd>{{ $c->applicant_name }}</dd></div>
                    <div class="rec-dl__row"><dt>Telephone</dt><dd>@if ($c->applicant_phone)<a class="rec-tel" href="tel:{{ preg_replace('/[^0-9+]/', '', $c->applicant_phone) }}">{{ $c->applicant_phone }}</a>@else<span class="rec-nil">Not provided</span>@endif</dd></div>
                    <div class="rec-dl__row"><dt>Email</dt><dd>@if ($c->applicant_email)<a class="rec-tel" href="mailto:{{ $c->applicant_email }}">{{ $c->applicant_email }}</a>@else<span class="rec-nil">Not provided</span>@endif</dd></div>
                    <div class="rec-dl__row"><dt>National ID (NIN)</dt><dd>@if ($ninMasked)<span class="rec-nin" data-full="{{ $nin }}" data-masked="{{ $ninMasked }}">{{ $ninMasked }}</span> <button type="button" class="rec-link" data-rec-reveal aria-pressed="false">Show</button>@else<span class="rec-nil">Not provided</span>@endif</dd></div>
                    <div class="rec-dl__row"><dt>Gender</dt><dd>{{ $c->applicant_gender ? ucfirst($c->applicant_gender) : '' }}{!! $c->applicant_gender ? '' : $nil !!}</dd></div>
                    <div class="rec-dl__row"><dt>Nationality</dt><dd>{!! $c->applicant_country ? e($c->applicant_country) : $nil !!}</dd></div>
                    @if ($c->applicant_country && $c->applicant_country !== 'UG')
                        <div class="rec-dl__row"><dt>ID document</dt><dd>{{ $csLabels['idType'][$c->applicant_id_type] ?? '' }}{{ $c->applicant_id_type_other ? ' (' . $c->applicant_id_type_other . ')' : '' }}</dd></div>
                    @endif
                    <div class="rec-dl__row"><dt>Asking</dt><dd>{{ $csLabels['capacity'][$c->capacity] ?? 'For themselves' }}</dd></div>
                    @if ($c->capacity === 'on_behalf')
                        <div class="rec-dl__row"><dt>Consultation is for</dt><dd>{{ $c->on_behalf_name }}@if ($c->on_behalf_relationship) <span class="rec-nil">({{ $c->on_behalf_relationship }})</span>@endif</dd></div>
                    @endif
                    <div class="rec-dl__row"><dt>Occupation</dt><dd>{!! $c->applicant_occupation ? e($c->applicant_occupation) : '<span class="rec-nil">Not provided</span>' !!}</dd></div>
                    <div class="rec-dl__row"><dt>Address</dt><dd>{!! $address ? e($address) : $nil !!}</dd></div>
                </dl>
            </section>

            <section class="rec-sec" id="sec-consultation">
                <header class="rec-sec__head"><h2>Consultation</h2></header>
                <dl class="rec-dl">
                    <div class="rec-dl__row"><dt>Type</dt><dd>{{ $c->consultation_type_label }}@if ($c->consultation_type_other) <span class="rec-nil">({{ $c->consultation_type_other }})</span>@endif</dd></div>
                    <div class="rec-dl__row"><dt>Subject</dt><dd>{!! $c->subject ? e($c->subject) : '<span class="rec-nil">Not provided</span>' !!}</dd></div>
                    <div class="rec-dl__row is-long"><dt>Description</dt><dd><span class="rec-prose">{{ $c->description }}</span></dd></div>
                    @if ($c->background_info)
                        <div class="rec-dl__row is-long"><dt>Background</dt><dd><span class="rec-prose">{{ $c->background_info }}</span></dd></div>
                    @endif
                    <div class="rec-dl__row"><dt>Urgency</dt><dd>{{ $csLabels['urgency'][$c->urgency] ?? 'Normal' }}</dd></div>
                    <div class="rec-dl__row"><dt>How they want to be advised</dt><dd>{!! isset($csLabels['mode'][$c->consultation_mode]) ? e($csLabels['mode'][$c->consultation_mode]) : $nil !!}</dd></div>
                    @if ($c->preferred_date)<div class="rec-dl__row"><dt>Preferred date</dt><dd>{{ $c->preferred_date->format('d M Y') }}</dd></div>@endif
                    <div class="rec-dl__row"><dt>Another party involved</dt><dd>{{ $c->other_party_involved === 'yes' ? 'Yes' : 'No' }}</dd></div>
                    @if ($c->other_party_involved === 'yes' && $c->other_party_details)
                        <div class="rec-dl__row is-long"><dt>Who is involved</dt><dd><span class="rec-prose">{{ $c->other_party_details }}</span></dd></div>
                    @endif
                    <div class="rec-dl__row"><dt>Referred by</dt><dd>{!! isset($csLabels['referral'][$c->referral_source]) ? e($csLabels['referral'][$c->referral_source]) . ($c->referral_detail ? ' (' . e($c->referral_detail) . ')' : '') : $nil !!}</dd></div>
                    @if ($c->mosque_name)<div class="rec-dl__row"><dt>Masjid</dt><dd>{{ $c->mosque_name }}</dd></div>@endif
                    @if ($c->id_document_path)
                        <div class="rec-dl__row is-long"><dt>ID copy</dt><dd><a class="rec-doc" href="{{ Storage::url($c->id_document_path) }}" target="_blank" rel="noopener"><i class="bx bx-id-card"></i><span><strong>Identity document</strong><small>{{ strtoupper(pathinfo($c->id_document_path, PATHINFO_EXTENSION)) }}</small></span></a></dd></div>
                    @endif
                    @if ($c->attachment_path)
                        <div class="rec-dl__row is-long"><dt>Attachment</dt><dd><a class="rec-doc" href="{{ Storage::url($c->attachment_path) }}" data-docview="file" data-docview-title="Supporting document"><i class="bx bx-file"></i><span><strong>Supporting document</strong><small>{{ strtoupper(pathinfo($c->attachment_path, PATHINFO_EXTENSION)) }} · {{ basename($c->attachment_path) }}</small></span></a></dd></div>
                    @endif
                </dl>
            </section>

            @if ($hasResponse)
                <section class="rec-sec" id="sec-guidance">
                    <header class="rec-sec__head"><h2>Guidance and response</h2></header>
                    <dl class="rec-dl">
                        @if ($c->islamic_guidance)<div class="rec-dl__row is-long"><dt>Islamic guidance</dt><dd><span class="rec-prose">{{ $c->islamic_guidance }}</span></dd></div>@endif
                        @if ($c->recommendation)<div class="rec-dl__row is-long"><dt>Recommendation</dt><dd><span class="rec-prose">{{ $c->recommendation }}</span></dd></div>@endif
                        @if ($c->conditions)<div class="rec-dl__row"><dt>Conditions</dt><dd><span class="rec-prose">{{ $c->conditions }}</span></dd></div>@endif
                        @if ($c->restrictions)<div class="rec-dl__row"><dt>Restrictions</dt><dd><span class="rec-prose">{{ $c->restrictions }}</span></dd></div>@endif
                        @if ($c->quran_reference)<div class="rec-dl__row"><dt>Qur’an reference</dt><dd>{{ $c->quran_reference }}</dd></div>@endif
                        @if ($c->hadith_reference)<div class="rec-dl__row"><dt>Hadith reference</dt><dd>{{ $c->hadith_reference }}</dd></div>@endif
                        @if ($c->scholar_reference)<div class="rec-dl__row"><dt>Scholar reference</dt><dd>{{ $c->scholar_reference }}</dd></div>@endif
                        @if ($c->follow_up_date)<div class="rec-dl__row"><dt>Follow-up date</dt><dd>{{ $c->follow_up_date->format('d M Y') }}</dd></div>@endif
                    </dl>
                </section>
            @endif
        </div>

        <aside class="rec-rail">
            @if ($canReview || $canSign || $canReject || $canChange || $canDelete)
                <section class="rec-panel">
                    <h2 class="rec-panel__title">Actions</h2>
                    <p class="rec-panel__text">
                        @if ($canSign) Reviewed and waiting for the Director’s signature.
                        @elseif ($canReview) Waiting for review{{ $days > 0 ? ', lodged ' . $days . ' ' . \Illuminate\Support\Str::plural('day', $days) . ' ago' : '' }}.
                        @else Current status: <strong>{{ $c->status_label }}</strong>. @endif
                    </p>
                    <div class="rec-decide">
                        @if ($canReview)
                            <button type="button" class="rec-decide__btn rec-decide__btn--ok" data-bs-toggle="modal" data-bs-target="#reviewModal">{{ $c->islamic_guidance ? 'Edit guidance' : 'Write review' }}</button>
                        @endif
                        @if ($canSign)
                            <form action="{{ route('consultancy.sign', $c->id) }}" method="POST" data-confirm="Approve and sign this consultation?" data-confirm-text="Approve and sign">
                                @csrf
                                <button type="submit" class="rec-decide__btn rec-decide__btn--ok w-100">Approve and sign</button>
                            </form>
                        @endif
                        @if ($canReject)
                            <button type="button" class="rec-decide__btn rec-decide__btn--bad w-100" data-bs-toggle="modal" data-bs-target="#rejectModal">Reject</button>
                        @endif
                        @if ($canChange)
                            <button type="button" class="rec-decide__btn" data-bs-toggle="modal" data-bs-target="#statusModal">Change status</button>
                        @endif
                        @if ($canDelete)
                            <button type="button" class="rec-decide__btn rec-decide__btn--bad w-100 delete-application" data-id="{{ $c->id }}" data-redirect="{{ route('consultancy.status.applications', 100) }}">Move to recycle bin</button>
                        @endif
                    </div>
                </section>
            @endif

            <section class="rec-panel">
                <h2 class="rec-panel__title">Case file</h2>
                <dl class="rec-meta">
                    <div><dt>Reference</dt><dd>{{ $c->application_id }}</dd></div>
                    <div><dt>Lodged by</dt><dd>{{ $c->creator->full_name ?? '—' }}</dd></div>
                    <div><dt>Lodged</dt><dd>{{ $c->created_at?->format('d M Y, H:i') }}</dd></div>
                    <div><dt>Reviewed by</dt><dd>{{ $c->reviewer->full_name ?? '—' }}</dd></div>
                    @if ($c->rejected_at)<div><dt>Rejected</dt><dd>{{ $c->rejected_at->format('d M Y, H:i') }}</dd></div>@endif
                    <div><dt>Signed by</dt><dd>{{ $c->signed_at ? ($c->signatory->full_name ?? 'Director') : '—' }}</dd></div>
                </dl>
            </section>

            <section class="rec-panel">
                <h2 class="rec-panel__title">History</h2>
                <ol class="rec-timeline">
                    <li class="rec-timeline__item rec-timeline__item--done">
                        <p class="rec-timeline__title">Request lodged</p>
                        @if ($c->creator)<p class="rec-timeline__text">{{ $c->creator->full_name }}</p>@endif
                        <time class="rec-timeline__when" title="{{ $c->created_at?->format('d M Y, H:i') }}">{{ $c->created_at?->diffForHumans() }}</time>
                    </li>
                    @if ($c->reviewed_at)
                        <li class="rec-timeline__item rec-timeline__item--done">
                            <p class="rec-timeline__title">Reviewed</p>
                            @if ($c->reviewer)<p class="rec-timeline__text">{{ $c->reviewer->full_name }}</p>@endif
                            <time class="rec-timeline__when" title="{{ $c->reviewed_at->format('d M Y, H:i') }}">{{ $c->reviewed_at->diffForHumans() }}</time>
                        </li>
                    @endif
                    @if ($c->signed_at)
                        <li class="rec-timeline__item rec-timeline__item--done">
                            <p class="rec-timeline__title">Approved and signed</p>
                            <p class="rec-timeline__text">{{ $c->signatory->full_name ?? 'Director' }}</p>
                            <time class="rec-timeline__when" title="{{ $c->signed_at->format('d M Y, H:i') }}">{{ $c->signed_at->diffForHumans() }}</time>
                        </li>
                    @elseif ($c->status === 'rejected')
                        <li class="rec-timeline__item rec-timeline__item--bad"><p class="rec-timeline__title">Rejected</p>@if ($c->rejection_reason)<p class="rec-timeline__text">{{ $c->rejection_reason }}</p>@endif</li>
                    @elseif ($awaitingReview)
                        <li class="rec-timeline__item rec-timeline__item--{{ $days > 14 ? 'bad' : ($days > 7 ? 'warn' : 'now') }}">
                            <p class="rec-timeline__title">Awaiting review</p>
                            <p class="rec-timeline__text">{{ $days === 0 ? 'Lodged today' : 'Waiting ' . $days . ' ' . \Illuminate\Support\Str::plural('day', $days) }}</p>
                        </li>
                    @elseif ($c->status === 'reviewed')
                        <li class="rec-timeline__item rec-timeline__item--now"><p class="rec-timeline__title">Awaiting signature</p></li>
                    @endif
                </ol>
            </section>
        </aside>
    </div>
</div>

{{-- Review --}}
@if ($canReview)
<div class="modal fade" id="reviewModal" tabindex="-1" aria-labelledby="reviewTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content" action="{{ route('consultancy.review', $c->id) }}" method="POST">
            @csrf
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" id="reviewTitle">Review consultation</h5>
                    <p class="mb-0 small text-muted">{{ $c->applicant_name }} · {{ $c->consultation_type_label }}</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label" for="rv-guidance">Islamic guidance <span class="text-danger">*</span></label>
                    <textarea id="rv-guidance" name="islamic_guidance" class="form-control" rows="5" required placeholder="The ruling or guidance on this matter">{{ old('islamic_guidance', $c->islamic_guidance) }}</textarea>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="rv-rec">Recommendation</label>
                    <textarea id="rv-rec" name="recommendation" class="form-control" rows="3" placeholder="What the applicant should do">{{ old('recommendation', $c->recommendation) }}</textarea>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-6"><label class="form-label" for="rv-cond">Conditions</label><textarea id="rv-cond" name="conditions" class="form-control" rows="2">{{ old('conditions', $c->conditions) }}</textarea></div>
                    <div class="col-md-6"><label class="form-label" for="rv-restr">Restrictions</label><textarea id="rv-restr" name="restrictions" class="form-control" rows="2">{{ old('restrictions', $c->restrictions) }}</textarea></div>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="rv-fu">Follow-up date</label>
                    <input id="rv-fu" type="date" name="follow_up_date" class="form-control" min="{{ now()->format('Y-m-d') }}" value="{{ old('follow_up_date', $c->follow_up_date?->format('Y-m-d')) }}">
                    <div class="form-text">Optional. When the Directorate should check back with the applicant.</div>
                </div>
                <div class="row g-3">
                    <div class="col-md-4"><label class="form-label" for="rv-q">Qur’an reference</label><input id="rv-q" type="text" name="quran_reference" class="form-control" placeholder="e.g. 2:183" value="{{ old('quran_reference', $c->quran_reference) }}"></div>
                    <div class="col-md-4"><label class="form-label" for="rv-h">Hadith reference</label><input id="rv-h" type="text" name="hadith_reference" class="form-control" placeholder="e.g. Sahih al-Bukhari 1" value="{{ old('hadith_reference', $c->hadith_reference) }}"></div>
                    <div class="col-md-4"><label class="form-label" for="rv-s">Scholar reference</label><input id="rv-s" type="text" name="scholar_reference" class="form-control" value="{{ old('scholar_reference', $c->scholar_reference) }}"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Submit review</button>
            </div>
        </form>
    </div>
</div>
@endif

{{-- Reject (reason required) --}}
@if ($canReject)
<div class="modal fade" id="rejectModal" tabindex="-1" aria-labelledby="rejectTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" action="{{ route('consultancy.reject', $c->id) }}" method="POST">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title" id="rejectTitle">Reject this consultation</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <label class="form-label" for="rj-reason">Reason <span class="text-danger">*</span></label>
                <textarea id="rj-reason" name="reason" class="form-control" rows="3" minlength="5" maxlength="500" required placeholder="Why the request is being turned down"></textarea>
                <div class="form-text">Kept on the record for the Directorate. It is not shown on the public verification page.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-danger">Reject request</button>
            </div>
        </form>
    </div>
</div>
@endif

{{-- Change status --}}
@if ($canChange)
<div class="modal fade" id="statusModal" tabindex="-1" aria-labelledby="statusTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content" action="{{ route('consultancy.status', $c->id) }}" method="POST">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title" id="statusTitle">Change status</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-3">{{ $c->application_id }} is currently <strong>{{ $c->status_label }}</strong>.</p>
                <label class="form-label" for="st-new">New status <span class="text-danger">*</span></label>
                <select id="st-new" name="status" class="form-select" required>
                    <option value="">Select a status</option>
                    @foreach (['submitted' => 'Submitted', 'under_review' => 'Under review', 'reviewed' => 'Reviewed', 'approved' => 'Approved', 'rejected' => 'Rejected', 'accomplished' => 'Accomplished'] as $v => $l)
                        <option value="{{ $v }}" @selected($v === $c->status)>{{ $l }}</option>
                    @endforeach
                </select>
                <label class="form-label mt-3" for="st-reason">Reason (required when rejecting)</label>
                <textarea id="st-reason" name="reason" class="form-control" rows="2" maxlength="500"></textarea>
                <div class="form-text">Guidance must be written first before a request can be marked reviewed, approved or completed.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Update status</button>
            </div>
        </form>
    </div>
</div>
@endif

<script src="{{ asset('js/umsc-records.js') }}" defer></script>
@if ($canDelete)
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.all.min.js"></script>
    @include('layouts.views.consultancy-delete')
@endif
<script>
    // Forms marked data-confirm ask first, using the shared dialog when present.
    document.addEventListener('submit', function (e) {
        var f = e.target.closest('form[data-confirm]');
        if (!f || f.dataset.confirmed) return;
        e.preventDefault();
        var go = function () { f.dataset.confirmed = '1'; f.submit(); };
        if (window.UMSC && UMSC.confirm) {
            UMSC.confirm({ title: f.dataset.confirm, confirmText: f.dataset.confirmText || 'Confirm', cancelText: 'Cancel', danger: !!f.dataset.danger })
                .then(function (ok) { if (ok) go(); });
        } else if (window.confirm(f.dataset.confirm)) { go(); }
    });
</script>
@endsection
