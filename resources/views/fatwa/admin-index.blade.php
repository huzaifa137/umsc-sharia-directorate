@extends('layouts.app')

{{--
    Fatwa management: same banner, status tabs, search and table card as the application lists and the recycle bin
    (umsc-module-list.css). $fatwas is a paginator; $status is all|published|draft; $counts has all/published/draft/views.
--}}
@section('content')
@php
    $v = fn (string $f) => @filemtime(public_path($f));
    $tabs = [
        ['all', 'All', $counts['all']],
        ['published', 'Published', $counts['published']],
        ['draft', 'Draft', $counts['draft']],
    ];
    $titles = [
        'all' => ['All fatwas', 'Every ruling in the library, newest first. Only published ones are visible to the public.'],
        'published' => ['Published fatwas', 'Rulings the public can read right now.'],
        'draft' => ['Draft fatwas', 'Rulings still being prepared. They are hidden from the public until published.'],
    ];
    [$viewTitle, $viewLede] = $titles[$status];
@endphp

<link rel="stylesheet" href="{{ asset('css/umsc-module-list.css') }}?v={{ $v('css/umsc-module-list.css') }}">
<link rel="stylesheet" href="{{ asset('css/umsc-fatwa-admin.css') }}?v={{ $v('css/umsc-fatwa-admin.css') }}">

<div class="container-xxl flex-grow-1 container-p-y">
    <div class="ml fw" style="--mod: #136a3b">

        {{-- ============ HERO ============ --}}
        <section class="ml-hero" aria-label="Fatwa management">
            <div class="ml-hero-grid">
                <div>
                    <nav class="ml-crumbs" aria-label="Breadcrumb">
                        <a href="{{ route('user.dashboard') }}">Dashboard</a><i class="bx bx-chevron-right"></i>
                        <span>Fatwa management</span><i class="bx bx-chevron-right"></i>
                        <span>{{ $viewTitle }}</span>
                    </nav>
                    <h1 class="ml-title"><i class="bx bx-book-open ml-title-ico" aria-hidden="true"></i>{{ $viewTitle }}</h1>
                    <p class="ml-lede">{{ $viewLede }}</p>
                    <div class="ml-hero-actions">
                        @can_permission('fatwa.create')
                            <button type="button" class="ml-btn ml-btn--gold" data-bs-toggle="modal" data-bs-target="#fatwaModal" id="openCreateModalBtn">
                                <i class="bx bx-plus-circle"></i>New fatwa
                            </button>
                        @endcan_permission
                        <a href="{{ route('fatwa.public.index') }}" data-docview data-docview-title="Public fatwa page" class="ml-btn"><i class="bx bx-globe"></i>View public page</a>
                        <a href="{{ route('user.dashboard') }}" class="ml-btn"><i class="bx bx-line-chart"></i>Dashboard</a>
                    </div>
                </div>

                <div class="ml-stats">
                    <a href="{{ route('fatwa.admin.index') }}" class="ml-stat {{ $status === 'all' ? 'is-on' : '' }}">
                        <i class="bx bx-layer ml-stat-ico t-all"></i>
                        <div><b>{{ number_format($counts['all']) }}</b><span>Total fatwas</span></div>
                    </a>
                    <a href="{{ route('fatwa.admin.index', ['status' => 'published']) }}" class="ml-stat {{ $status === 'published' ? 'is-on' : '' }}">
                        <i class="bx bx-check-circle ml-stat-ico t-green"></i>
                        <div><b>{{ number_format($counts['published']) }}</b><span>Published</span></div>
                    </a>
                    <a href="{{ route('fatwa.admin.index', ['status' => 'draft']) }}" class="ml-stat {{ $status === 'draft' ? 'is-on' : '' }}">
                        <i class="bx bx-edit-alt ml-stat-ico t-amber"></i>
                        <div><b>{{ number_format($counts['draft']) }}</b><span>Draft</span></div>
                    </a>
                    <div class="ml-stat">
                        <i class="bx bx-show ml-stat-ico t-all"></i>
                        <div><b>{{ number_format($counts['views']) }}</b><span>Public views</span></div>
                    </div>
                </div>
            </div>
        </section>

        {{-- ============ TABS + SEARCH ============ --}}
        <div class="ml-bar">
            <nav class="ml-tabs" aria-label="Filter by status">
                @foreach ($tabs as [$key, $label, $n])
                    <a href="{{ route('fatwa.admin.index', array_filter(['status' => $key === 'all' ? null : $key, 'q' => $q ?: null])) }}"
                        class="ml-tab {{ $status === $key ? 'is-on' : '' }}" @if ($status === $key) aria-current="page" @endif>{{ $label }} <span class="n">{{ number_format($n) }}</span></a>
                @endforeach
            </nav>

            <form class="ml-search" method="GET" action="{{ route('fatwa.admin.index') }}" role="search">
                @if ($status !== 'all')<input type="hidden" name="status" value="{{ $status }}">@endif
                <i class="bx bx-search-alt-2"></i>
                <input type="search" name="q" value="{{ $q }}" autocomplete="off" aria-label="Search fatwas" placeholder="Search by title, question or category">
                @if ($q !== '')
                    <a class="clear" href="{{ route('fatwa.admin.index', array_filter(['status' => $status === 'all' ? null : $status])) }}" title="Clear search"><i class="bx bx-x"></i></a>
                @endif
                <button class="go" type="submit">Search</button>
            </form>
        </div>

        {{-- ============ TABLE ============ --}}
        <section class="ml-card">
            <div class="ml-card-head">
                <b>{{ $viewTitle }}</b>
                <span>
                    {{ number_format($fatwas->total()) }} {{ \Illuminate\Support\Str::plural('record', $fatwas->total()) }}
                    @if ($q !== '') matching <mark>{{ $q }}</mark> @endif
                </span>
            </div>

            <div class="ml-scroll">
                <table class="ml-table">
                    <thead>
                        <tr>
                            <th>Fatwa</th>
                            <th>Category</th>
                            <th>Status</th>
                            <th>Published</th>
                            <th>Views</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($fatwas as $fatwa)
                            @php
                                $accent = preg_match('/^#[0-9a-fA-F]{6}$/', (string) $fatwa->color) ? $fatwa->color : '#136a3b';
                                $icon = preg_match('/^bx-[a-z0-9-]+$/', (string) $fatwa->icon) ? $fatwa->icon : 'bx-book-open';
                                $isPublished = $fatwa->status === 'published';
                            @endphp
                            <tr data-id="{{ $fatwa->id }}" data-title="{{ $fatwa->title }}">
                                <td>
                                    <div class="ml-ref" style="--mod: {{ $accent }}">
                                        <span class="ml-ref-ico"><i class="bx {{ $icon }}"></i></span>
                                        <div class="fw-titlebox">
                                            <span class="ml-name">{{ $fatwa->title }}</span>
                                            <span class="ml-sub">{{ \Illuminate\Support\Str::limit($fatwa->question, 80) }}</span>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    @if ($fatwa->category)
                                        <span class="fw-cat">{{ $fatwa->category }}</span>
                                    @else
                                        <span class="ml-fact is-empty">&mdash;</span>
                                    @endif
                                </td>
                                <td><span class="ml-pill {{ $isPublished ? 's-done' : 's-pending' }}">{{ $isPublished ? 'Published' : 'Draft' }}</span></td>
                                <td>
                                    <div class="ml-when">
                                        <b>{{ optional($fatwa->published_at)->format('j M Y') ?: '—' }}</b>
                                        <small>{{ $fatwa->creator ? 'by ' . ($fatwa->creator->name ?? $fatwa->creator->email ?? 'an officer') : 'Added ' . $fatwa->created_at?->format('j M Y') }}</small>
                                    </div>
                                </td>
                                <td><span class="fw-views"><i class="bx bx-show"></i>{{ number_format((int) $fatwa->views_count) }}</span></td>
                                <td>
                                    <div class="ml-acts">
                                        <a href="{{ route('fatwa.public.show', $fatwa->slug) }}" data-docview data-docview-title="{{ \Illuminate\Support\Str::limit($fatwa->title ?? 'Fatwa preview', 60) }}" class="ml-act ml-act--view" title="Preview" aria-label="Preview"><i class="bx bx-show-alt"></i></a>
                                        @can_permission('fatwa.edit')
                                            <button type="button" class="ml-act ml-act--status toggle-status-btn" title="{{ $isPublished ? 'Unpublish' : 'Publish' }}" aria-label="{{ $isPublished ? 'Unpublish' : 'Publish' }}"><i class="bx {{ $isPublished ? 'bx-hide' : 'bx-upload' }}"></i></button>
                                            <button type="button" class="ml-act ml-act--edit edit-fatwa-btn" title="Edit" aria-label="Edit"><i class="bx bx-edit-alt"></i></button>
                                        @endcan_permission
                                        @can_permission('fatwa.delete')
                                            <span class="sep"></span>
                                            <button type="button" class="ml-act ml-act--del delete-fatwa-btn" title="Delete" aria-label="Delete"><i class="bx bx-trash-alt"></i></button>
                                        @endcan_permission
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" style="padding:0">
                                    <div class="ml-empty">
                                        <span class="ml-empty-ico"><i class="bx {{ $q !== '' ? 'bx-search-alt' : 'bx-book-open' }}"></i></span>
                                        <h5>{{ $q !== '' ? 'No matches found' : ($status === 'all' ? 'No fatwas yet' : 'No ' . $status . ' fatwas') }}</h5>
                                        <p>
                                            @if ($q !== '')
                                                No fatwa matches &ldquo;{{ $q }}&rdquo;. Check the spelling or try fewer words.
                                            @elseif ($status === 'all')
                                                Publish the first ruling to start the public fatwa library.
                                            @else
                                                Nothing is {{ $status }} right now.
                                            @endif
                                        </p>
                                        @if ($q !== '')
                                            <a class="ml-btn" href="{{ route('fatwa.admin.index', array_filter(['status' => $status === 'all' ? null : $status])) }}"><i class="bx bx-x"></i>Clear search</a>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($fatwas->total() > 0)
                <div class="ml-foot">
                    <small>Showing {{ $fatwas->firstItem() }}&ndash;{{ $fatwas->lastItem() }} of {{ number_format($fatwas->total()) }}</small>
                    @if ($fatwas->hasPages())
                        {{ $fatwas->links('pagination::bootstrap-5') }}
                    @endif
                </div>
            @endif
        </section>
    </div>
</div>

{{-- Create / Edit Modal --}}
<div class="modal fade" id="fatwaModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header fw-modal-head">
                <h5 class="modal-title" id="fatwaModalTitle">New Fatwa</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="fatwaForm">
                @csrf
                <input type="hidden" id="fatwa_id">
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label">Title</label>
                            <input type="text" class="form-control" name="title" id="f_title" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Category</label>
                            <input type="text" class="form-control" name="category" id="f_category" placeholder="e.g. Worship, Marriage">
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Icon</label>
                            <div class="d-flex align-items-center gap-2">
                                <span id="f_icon_preview" class="d-inline-flex align-items-center justify-content-center flex-shrink-0"
                                      style="width:38px; height:38px; border-radius:50%; background:#f0fdf7; color:#059568; font-size:1.2rem;">
                                    <i class="bx bx-book-open"></i>
                                </span>
                                <select class="form-select" name="icon" id="f_icon">
                                    <option value="bx-book-open">Book (general ruling)</option>
                                    <option value="bx-moon">Moon (fasting / Ramadan)</option>
                                    <option value="bx-sun">Sun (prayer times)</option>
                                    <option value="bx-heart">Heart (marriage / Nikah)</option>
                                    <option value="bx-group">People (divorce / family)</option>
                                    <option value="bx-child">Child (guardianship / children)</option>
                                    <option value="bx-briefcase">Briefcase (business / trade)</option>
                                    <option value="bx-money">Money (inheritance / zakat)</option>
                                    <option value="bx-restaurant">Food (halal / dietary)</option>
                                    <option value="bx-water">Water (purification / wudu)</option>
                                    <option value="bx-calendar-check">Calendar (dates / occasions)</option>
                                    <option value="bx-shield-quarter">Shield (rights / protection)</option>
                                    <option value="bx-star">Star (worship / virtue)</option>
                                    <option value="bx-gift">Gift (charity)</option>
                                    <option value="bx-comment-detail">Speech bubble (etiquette / speech)</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Accent Color</label>
                            <input type="color" class="form-control form-control-color w-100" name="color" id="f_color" value="#059568">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Status</label>
                            <select class="form-select" name="status" id="f_status">
                                <option value="draft">Draft</option>
                                <option value="published">Published</option>
                            </select>
                        </div>

                        <div class="col-12">
                            <label class="form-label">The Question (matter being asked about)</label>
                            <textarea class="form-control" name="question" id="f_question" rows="2" required></textarea>
                        </div>

                        <div class="col-12">
                            <label class="form-label">The Ruling</label>
                            <textarea class="form-control" name="ruling" id="f_ruling" rows="6" required></textarea>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Qur'an Reference</label>
                            <textarea class="form-control" name="quran_reference" id="f_quran" rows="3" placeholder="e.g. Surah Al-Baqarah 2:183 — ..."></textarea>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Hadith Reference</label>
                            <textarea class="form-control" name="hadith_reference" id="f_hadith" rows="3" placeholder="e.g. Sahih Bukhari 1:1 — ..."></textarea>
                        </div>

                        <div class="col-12">
                            <label class="form-label">YouTube Link (optional)</label>
                            <input type="url" class="form-control" name="youtube_url" id="f_youtube" placeholder="https://www.youtube.com/watch?v=...">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success px-4">Save Fatwa</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content
        || document.querySelector('#fatwaForm input[name="_token"]')?.value;

    const modalEl = document.getElementById('fatwaModal');
    const modal = new bootstrap.Modal(modalEl);
    const form = document.getElementById('fatwaForm');
    const saveBtn = form.querySelector('button[type="submit"]');

    // Keep the header and footer visible: the body scrolls, the modal does not.
    modalEl.addEventListener('show.bs.modal', function () {
        const modalBody = this.querySelector('.modal-body');
        if (modalBody) {
            modalBody.style.maxHeight = '60vh';
            modalBody.style.overflowY = 'auto';
        }
    });

    const routes = {
        store: "{{ route('fatwa.admin.store') }}",
        base: "{{ url('fatwa-admin') }}", // /{id}/edit, /{id}, /{id}/toggle-status
    };

    const headers = { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' };

    // Every request answers JSON; turn a validation error (422) into its first message.
    async function request(url, method, body) {
        const res = await fetch(url, { method, headers, body: body ? JSON.stringify(body) : undefined });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || data.status === false) {
            const first = data.errors ? Object.values(data.errors)[0][0] : null;
            throw new Error(first || data.message || ('Request failed (' + res.status + ')'));
        }
        return data;
    }

    function updateIconPreview() {
        const iconClass = document.getElementById('f_icon').value || 'bx-book-open';
        document.getElementById('f_icon_preview').innerHTML = `<i class="bx ${iconClass}"></i>`;
    }
    document.getElementById('f_icon').addEventListener('change', updateIconPreview);

    function resetForm() {
        form.reset();
        document.getElementById('fatwa_id').value = '';
        document.getElementById('f_color').value = '#059568';
        document.getElementById('f_icon').value = 'bx-book-open';
        document.getElementById('fatwaModalTitle').textContent = 'New Fatwa';
        updateIconPreview();
    }

    // The "New fatwa" button only exists for officers who may create.
    document.getElementById('openCreateModalBtn')?.addEventListener('click', resetForm);

    // --- Create / Update ---
    form.addEventListener('submit', function (e) {
        e.preventDefault();

        const id = document.getElementById('fatwa_id').value;
        const isEdit = !!id;
        const url = isEdit ? `${routes.base}/${id}` : routes.store;

        const payload = {
            title: document.getElementById('f_title').value,
            category: document.getElementById('f_category').value,
            icon: document.getElementById('f_icon').value,
            color: document.getElementById('f_color').value,
            status: document.getElementById('f_status').value,
            question: document.getElementById('f_question').value,
            ruling: document.getElementById('f_ruling').value,
            quran_reference: document.getElementById('f_quran').value,
            hadith_reference: document.getElementById('f_hadith').value,
            youtube_url: document.getElementById('f_youtube').value,
        };
        if (isEdit) payload._method = 'PUT';

        saveBtn.disabled = true;
        request(url, 'POST', payload)
            .then(res => Swal.fire({ title: 'Saved', text: res.message, icon: 'success', timer: 1500, showConfirmButton: false }))
            .then(() => location.reload())
            .catch(err => Swal.fire('Could not save', err.message || 'Something went wrong. Please try again.', 'error'))
            .finally(() => { saveBtn.disabled = false; });
    });

    // Row buttons (delegated, so they keep working whichever ones the officer is allowed to see).
    document.addEventListener('click', function (e) {
        const edit = e.target.closest('.edit-fatwa-btn');
        const del = e.target.closest('.delete-fatwa-btn');
        const toggle = e.target.closest('.toggle-status-btn');

        if (edit) {
            const id = edit.closest('tr').dataset.id;
            request(`${routes.base}/${id}/edit`, 'GET')
                .then(res => {
                    const d = res.data;
                    document.getElementById('fatwa_id').value = d.id;
                    document.getElementById('f_title').value = d.title || '';
                    document.getElementById('f_category').value = d.category || '';
                    document.getElementById('f_icon').value = d.icon || 'bx-book-open';
                    updateIconPreview();
                    document.getElementById('f_color').value = d.color || '#059568';
                    document.getElementById('f_status').value = d.status || 'draft';
                    document.getElementById('f_question').value = d.question || '';
                    document.getElementById('f_ruling').value = d.ruling || '';
                    document.getElementById('f_quran').value = d.quran_reference || '';
                    document.getElementById('f_hadith').value = d.hadith_reference || '';
                    document.getElementById('f_youtube').value = d.youtube_url || '';
                    document.getElementById('fatwaModalTitle').textContent = 'Edit Fatwa';
                    modal.show();
                })
                .catch(err => Swal.fire('Could not open this fatwa', err.message, 'error'));
        }

        if (toggle) {
            const id = toggle.closest('tr').dataset.id;
            toggle.disabled = true;
            request(`${routes.base}/${id}/toggle-status`, 'POST')
                .then(() => location.reload())
                .catch(err => { toggle.disabled = false; Swal.fire('Could not change the status', err.message, 'error'); });
        }

        if (del) {
            const row = del.closest('tr');
            Swal.fire({
                title: 'Delete this fatwa?',
                html: 'The ruling <b>' + (row.dataset.title || '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c])) + '</b> will be removed from the public library. This cannot be undone.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc2626',
                confirmButtonText: 'Yes, delete',
                focusCancel: true,
                showLoaderOnConfirm: true,
                preConfirm: () => request(`${routes.base}/${row.dataset.id}`, 'POST', { _method: 'DELETE' })
                    .catch(err => Swal.showValidationMessage(err.message)),
            }).then(result => {
                if (result.isConfirmed && result.value) location.reload();
            });
        }
    });
});
</script>
@endsection
