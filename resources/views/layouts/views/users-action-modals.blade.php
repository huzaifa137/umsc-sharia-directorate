{{-- View / edit modals for user accounts. Rendered ONCE per page, after the table (never inside the @foreach).
     Behaviour lives in public/js/umsc-users.js; look and feel in public/css/umsc-admin.css (.adm-modal). --}}
@php
    $roleOptions = collect($assignableRoles ?? []);
@endphp

{{-- ===================== View account ===================== --}}
<div class="modal fade adm-modal" id="viewUserModal" tabindex="-1" aria-labelledby="viewUserTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header adm-profile-head">
                <span class="adm-avatar adm-avatar--lg" id="viewAvatar" aria-hidden="true"></span>
                <div class="adm-profile-id">
                    <h5 class="modal-title" id="viewUserTitle">Account</h5>
                    <p><span id="viewUsername"></span></p>
                    <div class="adm-profile-tags"><span class="adm-role" id="viewRole"></span><span id="viewAccountStatus"></span></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <section class="info-card">
                    <h6 class="section-title">Contact</h6>
                    <dl class="adm-dl">
                        <div><dt>Email</dt><dd id="viewEmail"></dd></div>
                        <div><dt>Phone</dt><dd id="viewPhone"></dd></div>
                    </dl>
                </section>

                <section class="info-card">
                    <h6 class="section-title">Profile</h6>
                    <dl class="adm-dl">
                        <div><dt>Gender</dt><dd id="viewGender" class="text-capitalize"></dd></div>
                        <div><dt>Country</dt><dd id="viewCountry"></dd></div>
                        <div><dt>Registration</dt><dd id="viewRegistrationStatus"></dd></div>
                        <div><dt>Created</dt><dd id="viewCreatedAt"></dd></div>
                        <div><dt>Last sign-in</dt><dd id="viewLastLogin"></dd></div>
                    </dl>
                </section>

                <section class="info-card">
                    <h6 class="section-title">Jurisdiction</h6>
                    <dl class="adm-dl adm-dl--4">
                        <div><dt>Region</dt><dd id="viewRegion"></dd></div>
                        <div><dt>District</dt><dd id="viewDistrict"></dd></div>
                        <div><dt>County</dt><dd id="viewCounty"></dd></div>
                        <div><dt>Mosque</dt><dd id="viewMosque"></dd></div>
                    </dl>
                </section>

                <section class="info-card d-none" id="viewCredentialsCard">
                    <h6 class="section-title">Sign-in credentials</h6>
                    <div id="viewCredBody"></div>
                </section>
            </div>

            <div class="modal-footer">
                <button type="button" class="ui-btn" data-bs-dismiss="modal">Close</button>
                <button type="button" class="ui-btn ui-btn--primary d-none" id="viewEditBtn"><i class="bx bx-edit-alt"></i> Edit account</button>
            </div>
        </div>
    </div>
</div>

{{-- ===================== Edit account ===================== --}}
<div class="modal fade adm-modal" id="editUserModal" tabindex="-1" data-bs-backdrop="static" aria-labelledby="editUserTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" id="editUserTitle">Edit account</h5>
                    <p class="small mb-0">Update this person's details, role and jurisdiction.</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <form id="editUserForm" enctype="multipart/form-data" novalidate>
                @csrf
                <input type="hidden" id="editUserId">

                <div class="modal-body">
                    <section class="info-card">
                        <h6 class="section-title">Sign-in details</h6>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label" for="editUsername">Username <span class="ui-req">*</span></label>
                                <input type="text" id="editUsername" name="username" class="form-control" autocomplete="off" required>
                                <div class="invalid-feedback" data-err="username"></div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="editEmail">Email</label>
                                <input type="email" id="editEmail" name="email" class="form-control" autocomplete="off">
                                <div class="invalid-feedback" data-err="email"></div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="editPhone">Phone</label>
                                <input type="text" id="editPhone" name="phonenumber" class="form-control" inputmode="tel">
                                <div class="invalid-feedback" data-err="phonenumber"></div>
                            </div>
                        </div>
                    </section>

                    <section class="info-card">
                        <h6 class="section-title">Personal details</h6>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label" for="editFirstname">First name <span class="ui-req">*</span></label>
                                <input type="text" id="editFirstname" name="firstname" class="form-control" required>
                                <div class="invalid-feedback" data-err="firstname"></div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="editLastname">Last name</label>
                                <input type="text" id="editLastname" name="lastname" class="form-control">
                                <div class="invalid-feedback" data-err="lastname"></div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="editGender">Gender</label>
                                <select id="editGender" name="gender" class="form-select">
                                    <option value="">Not specified</option>
                                    <option value="male">Male</option>
                                    <option value="female">Female</option>
                                    <option value="other">Other</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="editCountry">Country</label>
                                <input type="text" id="editCountry" name="country" class="form-control">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="editPhoto">Profile photo</label>
                                <input type="file" id="editPhoto" name="profile_photo" class="form-control" accept="image/jpeg,image/png,image/webp">
                                <div class="ui-hint mb-0">JPG, PNG or WebP, up to 2 MB. Leave empty to keep the current photo.</div>
                                <div class="invalid-feedback" data-err="profile_photo"></div>
                            </div>
                        </div>
                    </section>

                    <section class="info-card">
                        <h6 class="section-title">Role and jurisdiction</h6>
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label" for="editUserRole">Role <span class="ui-req">*</span></label>
                                <select id="editUserRole" name="role_id" class="form-select" required>
                                    @forelse ($roleOptions as $role)
                                        <option value="{{ $role->id }}">{{ $role->name }}: {{ $role->visibilityLabel() }}</option>
                                    @empty
                                        <option value="" disabled>No roles are available for you to assign</option>
                                    @endforelse
                                </select>
                                <div class="invalid-feedback" data-err="role_id"></div>
                                <p class="ui-hint mb-0 d-none" id="editRoleLocked">You cannot change the role of your own account.</p>
                            </div>
                            <div class="col-md-3"><label class="form-label" for="editRegion">Region</label><input type="text" id="editRegion" name="region" class="form-control"><div class="invalid-feedback" data-err="region"></div></div>
                            <div class="col-md-3"><label class="form-label" for="editDistrict">District</label><input type="text" id="editDistrict" name="district" class="form-control"></div>
                            <div class="col-md-3"><label class="form-label" for="editCounty">County</label><input type="text" id="editCounty" name="county" class="form-control"></div>
                            <div class="col-md-3"><label class="form-label" for="editMosque">Mosque</label><input type="text" id="editMosque" name="mosque_name" class="form-control"></div>
                            @if (!\App\Services\AccessControl::hasFullAccess())
                                <p class="ui-hint mb-0">Region, district and county follow your own jurisdiction when you save.</p>
                            @endif
                        </div>
                    </section>

                    <section class="info-card">
                        <h6 class="section-title">Registration</h6>
                        <div class="row g-3 align-items-end">
                            <div class="col-md-6">
                                <label class="form-label" for="editRegistrationStatus">Registration status <span class="ui-req">*</span></label>
                                <select id="editRegistrationStatus" name="registration_status" class="form-select" required>
                                    <option value="0">Incomplete</option>
                                    <option value="1">Complete</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <p class="adm-hintbox mb-0"><i class="bx bx-info-circle"></i> To suspend, activate or ban this account, use the actions menu on its row.</p>
                            </div>
                        </div>
                    </section>
                </div>

                <div class="modal-footer">
                    <button type="button" class="ui-btn" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="ui-btn ui-btn--primary" id="editUserSubmit"><i class="bx bx-save"></i> Save changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    window.UMSC_USERS = { me: {{ (int) (\App\Services\AccessControl::user()?->id ?? 0) }}, base: @json(url('users')), list: @json(route('manage.users')) };
</script>
<script src="{{ asset('js/umsc-users.js') }}?v={{ @filemtime(public_path('js/umsc-users.js')) }}"></script>
