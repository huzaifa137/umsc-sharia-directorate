{{--
    Row actions for the Nikah / Divorce / Inheritance / Converts / Guardianship / Consultancy application tables
    (the application lists, the dashboards and the search pages all use this one partial).
    Needs $module and $application.

      [ Open ]  [quick view]  [edit]  [ ... ]
                                       |- Approval and decision   (the approval chain lives on the record page)
                                       |- Download certificate / report
                                       |- Move to recycle bin

    Class names the page scripts listen for: view-application, edit-application (Nikah only, opens its edit modal;
    the others link to their wizard form), download-certificate (Nikah only), delete-application.
    Deciding (approve / reject / send back) is no longer done from a table: it happens in the approval chain.
--}}
@php
    $isDirector = \App\Services\AccessControl::hasFullAccess();
    $recordUrl = $module === 'consultancy' ? route('consultancy.show', $application->id) : url('records/' . $module . '/' . $application->id);
    $approvalUrl = $module === 'consultancy' ? $recordUrl : $recordUrl . '#approval';
    $approvalLabel = $module === 'consultancy' ? 'Review and sign' : 'Approval and decision';
@endphp
@once
    <link rel="stylesheet" href="{{ asset('css/umsc-module-list.css') }}?v={{ @filemtime(public_path('css/umsc-module-list.css')) }}">
    <script src="{{ asset('js/umsc-row-menu.js') }}?v={{ @filemtime(public_path('js/umsc-row-menu.js')) }}" defer></script>
@endonce
<div class="ml-acts" role="group" aria-label="Actions for application {{ $application->application_id }}">

    <a href="{{ $recordUrl }}" class="ml-act ml-act--primary" title="Open full record" aria-label="Open full record">
        <i class="bx bx-folder-open"></i><span>Open</span>
    </a>

    <button type="button" class="ml-act ml-act--view view-application" data-id="{{ $application->id }}" title="Quick view" aria-label="Quick view">
        <i class="bx bx-show-alt"></i>
    </button>

    @can_permission($module . '.edit')
        @if ($module === 'nikah')
            <button type="button" class="ml-act ml-act--edit edit-application" data-id="{{ $application->id }}" title="Edit" aria-label="Edit">
                <i class="bx bx-edit-alt"></i>
            </button>
        @else
            <a href="{{ route($module === 'consultancy' ? 'consultancy.edit' : $module . '.edit.applications', $application->id) }}" class="ml-act ml-act--edit" title="Edit" aria-label="Edit">
                <i class="bx bx-edit-alt"></i>
            </a>
        @endif
    @endcan_permission

    <div class="ml-menu">
        <button type="button" class="ml-act ml-act--more" data-ml-toggle aria-haspopup="menu" aria-expanded="false" title="More actions" aria-label="More actions">
            <i class="bx bx-dots-vertical-rounded"></i>
        </button>
        <div class="ml-menu__list" role="menu" aria-label="More actions" hidden>
            <a href="{{ $approvalUrl }}" class="ml-menu__item" role="menuitem" style="--c:#7c3aed">
                <i class="bx bx-git-branch"></i><span>{{ $approvalLabel }}</span>
            </a>

            @if ($isDirector)
                @if ($module === 'nikah')
                    <button type="button" class="ml-menu__item download-certificate" role="menuitem" data-id="{{ $application->id }}" style="--c:#ea580c">
                        <i class="bx bx-download"></i><span>Download certificate</span>
                    </button>
                @else
                    <a href="{{ url('reports/' . $module) }}?status={{ $application->status }}" class="ml-menu__item" role="menuitem" style="--c:#ea580c">
                        <i class="bx bx-download"></i><span>Download report</span>
                    </a>
                @endif

                <div class="ml-menu__sep" role="separator"></div>

                <button type="button" class="ml-menu__item ml-menu__item--danger delete-application" role="menuitem" data-id="{{ $application->id }}">
                    <i class="bx bx-trash-alt"></i><span>Move to recycle bin</span>
                </button>
            @endif
        </div>
    </div>
</div>
