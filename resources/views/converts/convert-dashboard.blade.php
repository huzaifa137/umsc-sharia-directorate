@extends('layouts.app')

{{-- Converts Registry dashboard: shared layout, green accent (see layouts/views/registry-dashboard.blade.php). --}}
@section('content')
    <div class="container-xxl flex-grow-1 container-p-y">
        @include('layouts.views.registry-dashboard', ['dash' => $dash])
    </div>
@endsection
