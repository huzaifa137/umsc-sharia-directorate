@php $embed = request()->boolean('embed'); @endphp
@include('layouts.header')
@if ($embed)
    {{-- Opened inside the in-page document viewer (public/js/umsc-docview.js): content only, no menu or top bar. --}}
    <style>
        #layout-menu, .layout-menu, .layout-navbar, .layout-overlay, .drag-target, .s-skip, .content-footer { display: none !important; }
        .layout-page, .layout-content-navbar .layout-page { padding-left: 0 !important; padding-top: 0 !important; margin: 0 !important; }
        body.umsc-app { background: #f4f7f5; }
    </style>
@endif


<div class="layout-wrapper layout-content-navbar">
    <div class="layout-container">
        <!-- Sidebar -->
        @include('layouts.side-bar-menu')
        <!-- / Sidebar -->

        <!-- Layout page -->
        <div class="layout-page">
            <!-- Navbar -->
            @include('layouts.nav-bar')
            <!-- / Navbar -->

            <!-- Content wrapper -->
            <div class="content-wrapper" id="main-content" tabindex="-1">
                @yield('content')

                <div class="content-backdrop fade"></div>
            </div>
            <!-- / Content wrapper -->
        </div>
        <!-- / Layout page -->
    </div>

    <!-- Overlay -->
    <div class="layout-overlay layout-menu-toggle"></div>

    <!-- Drag Target -->
    <div class="drag-target"></div>
</div>

@unless ($embed)
    {{-- Phones/tablets: quick-access bottom bar (hidden from xl up by CSS). --}}
    @include('layouts.bottom-nav')
@endunless

@include('layouts.footer')
@unless ($embed)
    @include('layouts.views.credentials-warning-modal')
@endunless