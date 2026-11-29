{{--
    Row buttons for the Nikah / Divorce / Inheritance / Converts / Guardianship / Consultancy application lists.
    Needs $module and $application. The classes below are what the modal scripts listen for:
    view-application, edit-application (Nikah only, opens its edit modal; the others link to their wizard form),
    update-status-btn, download-certificate (Nikah only), delete-application.
--}}
@php($isDirector = \App\Services\AccessControl::hasFullAccess())
<div class="ml-acts" role="group" aria-label="Actions for application {{ $application->application_id }}">

    <a href="{{ $module === 'consultancy' ? route('consultancy.show', $application->id) : url('records/' . $module . '/' . $application->id) }}" class="ml-act ml-act--open" title="Open full record" aria-label="Open full record">
        <i class="bx bx-folder-open"></i>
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

    @if ($isDirector)
        <span class="sep" aria-hidden="true"></span>

        <button type="button" class="ml-act ml-act--status update-status-btn" data-id="{{ $application->id }}"
            data-status="{{ $application->status === 'submitted' && $module === 'nikah' ? 'pending' : $application->status }}"
            data-module="{{ $module }}" title="Change status" aria-label="Change status">
            <i class="bx bx-transfer-alt"></i>
        </button>

        @if ($module === 'nikah')
            <button type="button" class="ml-act ml-act--dl download-certificate" data-id="{{ $application->id }}" title="Download certificate" aria-label="Download certificate">
                <i class="bx bx-download"></i>
            </button>
        @else
            <a href="{{ url('reports/' . $module) }}?status={{ $application->status }}" class="ml-act ml-act--dl" title="Download report" aria-label="Download report">
                <i class="bx bx-download"></i>
            </a>
        @endif

        <button type="button" class="ml-act ml-act--del delete-application" data-id="{{ $application->id }}" title="Move to recycle bin" aria-label="Move to recycle bin">
            <i class="bx bx-trash-alt"></i>
        </button>
    @endif
</div>
