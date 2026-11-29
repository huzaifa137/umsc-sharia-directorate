{{-- Delete flow for Consultancy applications (shared by every page that lists them).
     "Delete" moves a record to the recycle bin and asks for a reason.
     Erasing for good happens from the recycle bin. Needs SweetAlert2. --}}
<script>
document.addEventListener('click', function (e) {
    const btn = e.target.closest('.delete-application');
    if (!btn) return;

    e.preventDefault();
    e.stopPropagation();
    e.stopImmediatePropagation();

    const id = btn.dataset.id;
    const row = btn.closest('tr');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

    Swal.fire({
        title: 'Delete this request?',
        html: 'It will be moved to the <b>recycle bin</b> and disappear from lists, search and certificate checks.<br>' +
              'You can restore it for {{ \App\Services\ConsultancyRecordEraser::RETENTION_DAYS }} days; after that it, its photos and its documents are erased.',
        icon: 'warning',
        input: 'textarea',
        inputLabel: 'Why is it being deleted?',
        inputPlaceholder: 'e.g. Duplicate entry, wrong applicant, entered in error',
        inputAttributes: { maxlength: 500 },
        inputValidator: v => (!v || v.trim().length < 5) ? 'Please give a reason (at least 5 characters).' : undefined,
        showCancelButton: true,
        confirmButtonText: 'Move to recycle bin',
        cancelButtonText: 'Cancel',
        reverseButtons: true,
        confirmButtonColor: '#dc2626',
        cancelButtonColor: '#6b7280',
        showLoaderOnConfirm: true,
        allowOutsideClick: () => !Swal.isLoading(),
        preConfirm: reason => fetch(`/consultancy/${id}`, {
            method: 'DELETE',
            headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json' },
            body: JSON.stringify({ reason: reason.trim() })
        }).then(async res => {
            const data = await res.json().catch(() => ({}));
            if (!res.ok || data.success === false) {
                const first = data.errors ? Object.values(data.errors)[0][0] : null;
                throw new Error(first || data.message || ('Request failed (' + res.status + ')'));
            }
            return data;
        }).catch(err => Swal.showValidationMessage(err.message))
    }).then(result => {
        if (!result.isConfirmed || !result.value) return;

        Swal.fire({
            icon: 'success',
            title: 'Moved to recycle bin',
            text: result.value.message,
            confirmButtonColor: '#16a34a'
        }).then(() => row ? row.remove() : (btn.dataset.redirect ? (location.href = btn.dataset.redirect) : location.reload()));
    });
}, true);
</script>
