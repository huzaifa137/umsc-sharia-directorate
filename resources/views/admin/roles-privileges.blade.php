@extends('layouts.app')

@section('content')
    @php
        $actionOrder = ['view' => 'View', 'create' => 'Create', 'edit' => 'Edit', 'approve' => 'Approve', 'delete' => 'Delete', 'suspend' => 'Suspend', 'ban' => 'Ban', 'manage' => 'Manage', 'run' => 'Run'];
        $usedActions = collect($permissions)->flatten()->pluck('action')->unique();
        $columns = collect($actionOrder)->filter(fn ($l, $k) => $usedActions->contains($k));
        $granted = function ($role, $perm) {
            return $role->full_access || $role->permissions->contains('id', $perm->id);
        };
        $first = $roles->first();
        $maxLevel = \App\Services\AccessControl::hasFullAccess() ? 99 : max(1, (\App\Services\AccessControl::role()?->level ?? 1) - 1);
    @endphp

    <div class="container-xxl flex-grow-1 container-p-y">
        <x-ui.hero title="Roles & privileges" icon="bx-customize"
            lede="What each role can see and do. A role's scope decides which records it can see; its privileges decide which actions it can take."
            :crumbs="['Users' => route('users.dashboard'), 'Roles & privileges' => null]"
            :stats="[
                ['label' => 'Roles', 'value' => $roles->count(), 'icon' => 'bx-customize', 'tone' => 'all', 'on' => true],
                ['label' => 'Privileges in the catalogue', 'value' => collect($permissions)->flatten()->count(), 'icon' => 'bx-key', 'tone' => 'green'],
            ]">
            @can_permission('roles.manage')
                <button type="button" class="ml-btn ml-btn--gold" id="openCreateRoleBtn"><i class="bx bx-plus"></i>New role</button>
            @endcan_permission
            <a href="{{ route('users.dashboard') }}" class="ml-btn"><i class="bx bx-group"></i>Users</a>
        </x-ui.hero>

        @if ($roles->isEmpty())
            <section class="card"><x-ui.empty-state icon="bx-customize" title="No roles to display" text="There are no roles in your scope." /></section>
        @else
            <ul class="adm-tabs" role="tablist">
                <li><button type="button" class="adm-tab is-active" data-view="detail" role="tab">By role</button></li>
                <li><button type="button" class="adm-tab" data-view="compare" role="tab">Compare all roles</button></li>
            </ul>

            {{-- ===== By role ===== --}}
            <div class="adm-split" id="view-detail">
                <section class="card">
                    <ul class="adm-rolelist">
                        @foreach ($roles as $role)
                            <li>
                                <button type="button" class="adm-roleitem {{ $role->id === $first->id ? 'is-active' : '' }}" data-role="{{ $role->id }}" style="--role: {{ $role->color }}">
                                    <strong>{{ $role->name }} @if ($role->is_system)<span class="adm-chip">System</span>@endif</strong>
                                    <small>{{ $role->visibilityLabel() }} · {{ number_format($role->users_count) }} {{ \Illuminate\Support\Str::plural('account', $role->users_count) }}</small>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                </section>

                <div>
                    @foreach ($roles as $role)
                        <section class="card adm-pane" data-pane="{{ $role->id }}" style="--role: {{ $role->color }}" @if ($role->id !== $first->id) hidden @endif>
                            <div class="adm-role-head">
                                <div>
                                    <h2>{{ $role->name }}</h2>
                                    <p>{{ $role->description ?: 'No description provided.' }}</p>
                                </div>
                                @can_permission('roles.manage')
                                    <div class="d-flex gap-2">
                                        <button type="button" class="ui-btn edit-role-btn" data-id="{{ $role->id }}"><i class="bx bx-edit-alt"></i> Edit</button>
                                        @unless ($role->is_system)
                                            <button type="button" class="ui-btn delete-role-btn" data-id="{{ $role->id }}" data-name="{{ $role->name }}" aria-label="Delete {{ $role->name }}"><i class="bx bx-trash-alt"></i></button>
                                        @endunless
                                    </div>
                                @endcan_permission
                            </div>
                            <div class="adm-role-facts">
                                <dl class="adm-kv">
                                    <div><dt>Sees</dt><dd>{{ $role->visibilityLabel() }}</dd></div>
                                    <div><dt>Rank</dt><dd class="adm-num">Level {{ $role->level }}</dd></div>
                                    <div><dt>Accounts</dt><dd class="adm-num">{{ number_format($role->users_count) }}</dd></div>
                                    <div><dt>Privileges</dt><dd class="adm-num">{{ $role->full_access ? 'All' : $role->permissions->count() . ' of ' . collect($permissions)->flatten()->count() }}</dd></div>
                                </dl>
                            </div>
                            @if ($role->full_access)
                                <p class="adm-note">This role has full, unrestricted access. Every privilege below is granted automatically.</p>
                            @elseif ($role->is_system)
                                <p class="adm-note">Built-in role. Its name, scope and rank are fixed, but its privileges can be adjusted.</p>
                            @endif
                            <div class="adm-matrix-wrap">
                                <table class="adm-matrix">
                                    <thead>
                                        <tr>
                                            <th>Area</th>
                                            @foreach ($columns as $k => $l)<th>{{ $l }}</th>@endforeach
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($permissions as $module => $list)
                                            <tr>
                                                <td>{{ $module }}</td>
                                                @foreach ($columns as $k => $l)
                                                    @php $perm = $list->firstWhere('action', $k); @endphp
                                                    <td>
                                                        @if (!$perm)
                                                            <span class="adm-mark adm-mark--na" aria-label="Not applicable">·</span>
                                                        @elseif ($granted($role, $perm))
                                                            <span class="adm-mark adm-mark--on" title="{{ $perm->name }}" aria-label="Granted: {{ $perm->name }}"><i class="bx bx-check"></i></span>
                                                        @else
                                                            <span class="adm-mark adm-mark--off" title="{{ $perm->name }}" aria-label="Not granted: {{ $perm->name }}"></span>
                                                        @endif
                                                    </td>
                                                @endforeach
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </section>
                    @endforeach
                </div>
            </div>

            {{-- ===== Compare ===== --}}
            <section class="card" id="view-compare" hidden>
                <div class="adm-matrix-wrap">
                    <table class="adm-matrix adm-compare">
                        <thead>
                            <tr>
                                <th>Privilege</th>
                                @foreach ($roles as $role)
                                    <th class="role-col" style="--role: {{ $role->color }}"><i></i>{{ $role->name }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($permissions as $module => $list)
                                <tr class="adm-group"><th colspan="{{ $roles->count() + 1 }}">{{ $module }}</th></tr>
                                @foreach ($list as $perm)
                                    <tr>
                                        <td>{{ $perm->name }}</td>
                                        @foreach ($roles as $role)
                                            <td>
                                                @if ($granted($role, $perm))
                                                    <span class="adm-mark adm-mark--on" aria-label="Granted"><i class="bx bx-check"></i></span>
                                                @else
                                                    <span class="adm-mark adm-mark--off" aria-label="Not granted"></span>
                                                @endif
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    </div>

    {{-- ===== Create / edit role ===== --}}
    <div class="modal fade adm-modal" id="roleModal" tabindex="-1" data-bs-backdrop="static" aria-labelledby="roleModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="roleModalTitle">New role</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="roleForm" novalidate>
                    @csrf
                    <input type="hidden" id="roleId" name="role_id">
                    <div class="modal-body">
                        <div class="card mb-3">
                            <div class="card-body">
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label" for="roleName">Role name <span class="ui-req">*</span></label>
                                        <input type="text" id="roleName" name="name" class="form-control" required maxlength="100" autocomplete="off">
                                        <div class="invalid-feedback" data-err="name"></div>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="roleDataScope">Visibility scope <span class="ui-req">*</span></label>
                                        <select id="roleDataScope" name="data_scope" class="form-select" required>
                                            <option value="self">Own records only (e.g. an Imaam)</option>
                                            <option value="county">County-wide (e.g. a County Sheikh)</option>
                                            <option value="district">District-wide (e.g. a District Khadhi)</option>
                                            <option value="region">Region-wide (e.g. a Regional Assistant)</option>
                                            @full_access
                                                <option value="global" id="globalScopeOption">Entire system (Director only)</option>
                                            @endfull_access
                                        </select>
                                        <div class="invalid-feedback" data-err="data_scope"></div>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label" for="roleDescription">Description</label>
                                        <input type="text" id="roleDescription" name="description" class="form-control" maxlength="500" placeholder="What is this role responsible for?">
                                        <div class="invalid-feedback" data-err="description"></div>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label" for="roleColor">Marker colour</label>
                                        <input type="color" id="roleColor" name="color" class="form-control form-control-color w-100" value="#136a3b">
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label" for="roleLevel">Rank level <span class="ui-req">*</span></label>
                                        <input type="number" id="roleLevel" name="level" class="form-control" min="1" max="{{ $maxLevel }}" value="{{ min(15, $maxLevel) }}" required>
                                        <div class="invalid-feedback" data-err="level"></div>
                                        <p class="ui-hint mb-0">Higher ranks manage lower ones. Your maximum is {{ $maxLevel }}.</p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <p id="systemRoleNotice" class="adm-hintbox d-none mb-3"><b>Built-in role.</b> Its name, scope and rank are fixed. You can still adjust its privileges below.</p>

                        <div class="card adm-perm-card">
                            <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                                <div>
                                    <h3 class="h6 mb-0">Privileges</h3>
                                    <p class="ui-hint mb-0"><span id="permCount">0</span> of {{ collect($permissions)->flatten()->count() }} selected</p>
                                </div>
                                <div class="d-flex gap-2 flex-wrap align-items-center">
                                    <input type="search" id="permSearch" class="form-control form-control-sm adm-perm-search" placeholder="Search privileges…" aria-label="Search privileges" autocomplete="off">
                                    <button type="button" class="ui-btn" id="selectAllPerms">Select all</button>
                                    <button type="button" class="ui-btn" id="deselectAllPerms">Clear</button>
                                </div>
                            </div>
                            <div class="card-body">
                                <div class="adm-perm-grid" id="permissionGroups">
                                    @foreach ($permissions as $module => $modulePermissions)
                                        <div class="adm-perm-group" data-group>
                                            <header>
                                                <strong>{{ $module }}</strong>
                                                <a href="#" class="select-all-link" data-module="{{ $module }}">Toggle all</a>
                                            </header>
                                            @foreach ($modulePermissions as $permission)
                                                <div class="form-check">
                                                    <input class="form-check-input permission-checkbox" type="checkbox" value="{{ $permission->id }}"
                                                        data-module="{{ $module }}" id="perm-{{ $permission->id }}" name="permissions[]"
                                                        @unless (in_array($permission->id, $grantable ?? [], true)) data-locked="1" disabled @endunless>
                                                    <label class="form-check-label" for="perm-{{ $permission->id }}">{{ $permission->name }}@unless (in_array($permission->id, $grantable ?? [], true)) <i class="bx bx-lock-alt adm-lock" title="You do not hold this privilege, so you cannot grant it"></i>@endunless</label>
                                                </div>
                                            @endforeach
                                        </div>
                                    @endforeach
                                </div>
                                <p class="ui-hint mt-2 mb-0 d-none" id="permNoMatch">No privileges match your search.</p>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="ui-btn" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="ui-btn ui-btn--primary" id="roleSubmitBtn"><i class="bx bx-save"></i> Save role</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        window.UMSC_ROLES = { roles: @json($roles->keyBy('id')), urls: { store: @json(route('roles.store')), base: @json(url('roles')) } };
    </script>
    <script src="{{ asset('js/umsc-roles.js') }}?v={{ @filemtime(public_path('js/umsc-roles.js')) }}"></script>
@endsection
