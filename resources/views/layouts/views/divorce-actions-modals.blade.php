{{-- This partial renders the View/Edit modals + their JS exactly ONCE per page.
     It must be included AFTER the loop over applications, NOT inside it, or
     duplicate element IDs and duplicate event listeners break the buttons. --}}


<!-- SweetAlert2 CSS -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">

<!-- SweetAlert2 JS -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.all.min.js"></script>

{{-- View modal Information --}}

<div class="modal fade" id="viewApplicationModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 18px;">

            <!-- Header -->
            <div class="modal-header text-white"
                style="background: #00580f; border-radius: 18px 18px 0 0;">
                <div>
                    <h5 class="modal-title fw-bold mb-0"><i class="fas fa-file-contract me-2"></i>Divorce Application Details</h5>
                    <p class="small mb-0 opacity-75">Complete application information</p>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>

            <!-- Body -->
            <div class="modal-body p-4">

                <!-- Application Info Card -->
                <div class="info-card">
                    <h6 class="section-title mb-3">Application Information</h6>
                    <div class="row">
                        <div class="col-md-4">
                            <div class="info-item">
                                <label>Application ID</label>
                                <div class="value" id="divorceViewApplicationId"></div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="info-item">
                                <label>Application Date</label>
                                <div class="value" id="divorceViewDate"></div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="info-item">
                                <label>Application Status</label>
                                <div class="value" id="divorceViewStatus"></div>
                            </div>
                        </div>
                    </div>
                </div>

                <h6 class="section-title mt-4">Couple Information</h6>
                <div class="row g-4">

                    <!-- Groom -->
                    <div class="col-md-6">
                        <div class="info-card person-card h-100">
                            <h6 class="section-title mb-0" style="border:none; padding:0;">Husband</h6>
                            <div class="mt-3">
                                <p><strong>Name:</strong> <span id="groomName"></span></p>
                                <p><strong>NIN:</strong> <span id="groomNin"></span></p>
                                <p><strong>Phone:</strong> <span id="groomPhone"></span></p>
                                <p><strong>Email:</strong> <span id="groomEmail"></span></p>
                                <img id="groomPhoto" class="img-fluid rounded mt-2 d-none" style="max-height:180px;">
                            </div>
                        </div>
                    </div>

                    <!-- Bride -->
                    <div class="col-md-6">
                        <div class="info-card person-card bride-card h-100">
                            <h6 class="section-title mb-0" style="border:none; padding:0;">Wife</h6>
                            <div class="mt-3">
                                <p><strong>Name:</strong> <span id="brideName"></span></p>
                                <p><strong>NIN:</strong> <span id="brideNin"></span></p>
                                <p><strong>Phone:</strong> <span id="bridePhone"></span></p>
                                <p><strong>Email:</strong> <span id="brideEmail"></span></p>
                                <img id="bridePhoto" class="img-fluid rounded mt-2 d-none" style="max-height:180px;">
                            </div>
                        </div>
                    </div>

                    <!-- Mosque / Imam -->
                    <div class="col-12">
                        <div class="card border-0 shadow-sm">
                            <div class="card-header fw-bold bg-light">Mosque & Imam Details</div>
                            <div class="card-body row">
                                <div class="col-md-4"><strong>Imam:</strong> <span id="imamName"></span></div>
                                <div class="col-md-4"><strong>Reg No:</strong> <span id="imamReg"></span></div>
                                <div class="col-md-4"><strong>Mosque:</strong> <span id="mosqueName"></span></div>
                                <div class="col-md-4 mt-2"><strong>Qadhi Area:</strong> <span id="qadhiArea"></span>
                                </div>
                                <div class="col-md-4 mt-2"><strong>Status:</strong>
                                    <span id="applicationStatus" class="badge bg-warning text-dark"></span>
                                </div>
                                <div class="col-md-4 mt-2"><strong>Submitted:</strong> <span id="createdAt"></span>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>
            </div>

            <!-- Footer -->
            <div class="modal-footer bg-light">
                <button class="btn btn-secondary px-4" data-bs-dismiss="modal">Close</button>
            </div>

        </div>
    </div>
</div>

{{-- js for view application Information--}}
<script>
    document.addEventListener('DOMContentLoaded', function () {

        document.querySelectorAll('.view-application').forEach(btn => {
            btn.addEventListener('click', function () {

                const id = this.dataset.id;

                fetch(`/divorce/${id}/details`)
                    .then(res => res.json())
                    .then(data => {

                        document.getElementById('divorceViewApplicationId').textContent = data.application_id;
                        document.getElementById('divorceViewStatus').innerHTML =
                            `<span class="status-badge status-${data.status}">${(data.status ?? '').charAt(0).toUpperCase() + (data.status ?? '').slice(1)}</span>`;
                        document.getElementById('divorceViewDate').textContent = data.created_at
                            ? new Date(data.created_at).toLocaleDateString('en-US', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' })
                            : '-';

                        // Groom
                        document.getElementById('groomName').innerText =
                            `${data.groom_given_name} ${data.groom_surname}`;
                        document.getElementById('groomNin').innerText = data.groom_nin ?? '-';
                        document.getElementById('groomPhone').innerText = data.groom_phone ?? '-';
                        document.getElementById('groomEmail').innerText = data.groom_email ?? '-';

                        if (data.groom_photo_path) {
                            const img = document.getElementById('groomPhoto');
                            img.src = `/storage/${data.groom_photo_path}`;
                            img.classList.remove('d-none');
                        }

                        // Bride
                        document.getElementById('brideName').innerText =
                            `${data.bride_given_name} ${data.bride_surname}`;
                        document.getElementById('brideNin').innerText = data.bride_nin ?? '-';
                        document.getElementById('bridePhone').innerText = data.bride_phone ?? '-';
                        document.getElementById('brideEmail').innerText = data.bride_email ?? '-';

                        if (data.bride_photo_path) {
                            const img = document.getElementById('bridePhoto');
                            img.src = `/storage/${data.bride_photo_path}`;
                            img.classList.remove('d-none');
                        }

                        // Mosque / Imam
                        document.getElementById('imamName').innerText = data.imam_name ?? '-';
                        document.getElementById('imamReg').innerText = data.imam_reg ?? '-';
                        document.getElementById('mosqueName').innerText = data.mosque_name ?? '-';
                        document.getElementById('qadhiArea').innerText = data.qadhi_area ?? '-';
                        document.getElementById('applicationStatus').innerText = data.status;
                        document.getElementById('createdAt').innerText =
                            new Date(data.created_at).toLocaleDateString();

                        new bootstrap.Modal('#viewApplicationModal').show();
                    });

            });
        });

    });
</script>

{{-- Edit opens the full wizard (route divorce.edit.applications); delete goes to the recycle bin. --}}
@include('layouts.views.divorce-delete')
