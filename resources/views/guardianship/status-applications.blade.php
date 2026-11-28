@extends('layouts.app')

@section('content')
    <div class="container-xxl flex-grow-1 container-p-y">
        @include('layouts.views.module-list', ['module' => 'guardianship'])
    </div>

    {{-- Scripts behind the row buttons: quick view, status change, delete (moves to the recycle bin). --}}
    @include('layouts.views.guardianship-actions-modals')
    @include('layouts.views.shared-status-modal')
    @include('layouts.views.case-modal-styles')
@endsection
