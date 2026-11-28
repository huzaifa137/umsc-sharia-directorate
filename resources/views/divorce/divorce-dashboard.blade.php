@extends('layouts.app')

@section('content')
    <div class="container-xxl flex-grow-1 container-p-y">
        @include('layouts.views.module-dashboard', ['dash' => $dash])
    </div>
@endsection
