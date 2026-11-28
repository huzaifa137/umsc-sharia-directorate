@extends('layouts.app')

{{--
    Nikah Registry dashboard. The layout is shared with Divorce and Inheritance:
    resources/views/layouts/views/registry-dashboard.blade.php (data: ModuleDashboardData::build('nikah')).
--}}
@section('content')
    <div class="container-xxl flex-grow-1 container-p-y">
        @include('layouts.views.registry-dashboard', ['dash' => $dash])
    </div>
@endsection
