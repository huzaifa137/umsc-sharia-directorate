@extends('layouts.app')

@section('content')
    <div class="container-xxl flex-grow-1 container-p-y">
        @include('layouts.views.module-list', ['module' => 'nikah'])
    </div>

    {{-- Scripts behind the row buttons: quick view, status change, delete (moves to the recycle bin). --}}
    @include('layouts.views.nikah-actions-modals')
    @include('layouts.views.shared-status-modal')
    @include('layouts.views.case-modal-styles')

    {{-- Certificate download: opens the certificate page and saves it as an image. --}}
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
    <script>
        document.addEventListener('click', function (e) {
            const btn = e.target.closest('.download-certificate');
            if (!btn) return;
            const applicationId = btn.dataset.id;
            const win = window.open(`/certificate/view/${applicationId}`, '_blank');
            if (!win) {
                Swal.fire('Pop-up blocked', 'Please allow pop-ups to download the certificate.', 'info');
                return;
            }
            win.onload = () => {
                html2canvas(win.document.querySelector('.certificate-container'), { scale: 2, useCORS: true }).then(canvas => {
                    const link = document.createElement('a');
                    link.href = canvas.toDataURL('image/png');
                    link.download = `Certificate_${applicationId}.png`;
                    link.click();
                    win.close();
                });
            };
        });
    </script>
@endsection
