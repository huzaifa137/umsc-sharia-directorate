@extends('layouts.app')

@section('content')
    <div class="container-xxl flex-grow-1 container-p-y">
        @include('layouts.views.module-list', ['module' => 'nikah'])
    </div>

    {{-- Scripts behind the row buttons: quick view, status change, delete (moves to the recycle bin). --}}
    @include('layouts.views.nikah-actions-modals')
    @include('layouts.views.shared-status-modal')
    @include('layouts.views.case-modal-styles')

    {{-- Certificate: opens in the in-page viewer (public/js/umsc-docview.js) where it can be printed or saved as PDF. --}}
    <script>
        document.addEventListener('click', function (e) {
            const btn = e.target.closest('.download-certificate');
            if (!btn) return;
            e.preventDefault();
            UMSCDocView.open(`/certificate/view/${btn.dataset.id}`, { title: 'Nikah certificate' });
        });
    </script>
@endsection
