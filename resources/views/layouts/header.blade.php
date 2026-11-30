<!DOCTYPE html>

@php
    $htmlLocale = app()->getLocale();
    $htmlDir = \App\Support\Lang::dir();
@endphp
<html lang="{{ $htmlLocale }}" class="light-style layout-navbar-fixed layout-menu-fixed" dir="{{ $htmlDir }}"
    data-theme="theme-default" data-assets-path="{{ asset('assets/') }}" data-template="vertical-menu-template">

<head>
    <meta charset="utf-8" />
    <meta name="viewport"
        content="width=device-width, initial-scale=1.0" />

    <title>{{ Helper::app_name() }} - SHARIA</title>

    <meta name="description" content="" />
    <meta name="theme-color" content="#0a3320" />
    <meta name="robots" content="noindex" />

    <!-- Favicon -->
    <link rel="icon" type="image/x-icon" href="{{ asset('assets/img/favicon/favicon.ico') }}" />

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link
        href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&family=Amiri:wght@400;700&family=Source+Serif+4:opsz,wght@8..60,400;8..60,600;8..60,700&display=swap"
        rel="stylesheet" />
    <!-- ITEB look: Roboto (body) and Montserrat (brand accents) -->
    <link
        href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&family=Montserrat:wght@400;500;600;700&display=swap"
        rel="stylesheet" />

    <!-- Icons -->
    <link rel="stylesheet" href="{{ asset('assets/vendor/fonts/boxicons.css') }}" />
    <link rel="stylesheet" href="{{ asset('assets/vendor/fonts/fontawesome.css') }}" />
    <link rel="stylesheet" href="{{ asset('assets/vendor/fonts/flag-icons.css') }}" />

    <!-- Core CSS -->
    <link rel="stylesheet" href="{{ asset('assets/vendor/css/rtl/core.css') }}" class="template-customizer-core-css" />
    <link rel="stylesheet" href="{{ asset('assets/vendor/css/rtl/theme-default.css') }}"
        class="template-customizer-theme-css" />
    <link rel="stylesheet" href="{{ asset('assets/css/demo.css') }}" />

    <!-- Vendors CSS -->
    <link rel="stylesheet" href="{{ asset('assets/vendor/libs/perfect-scrollbar/perfect-scrollbar.css') }}" />
    <link rel="stylesheet" href="{{ asset('assets/vendor/libs/typeahead-js/typeahead.css') }}" />

    <!-- Icon CDN -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" />
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">

    <!-- Page CSS -->
    <link rel="stylesheet" href="{{ asset('assets/css/custom-admin.css') }}">
    <!-- UMSC staff shell (design system, loaded last so it wins over the template) -->
    <link rel="stylesheet" href="{{ asset('css/umsc-app.css') }}?v={{ @filemtime(public_path('css/umsc-app.css')) }}">
    <!-- UMSC shared components: calmer canvas, tables, badges, empty states, toasts -->
    <link rel="stylesheet" href="{{ asset('css/umsc-ui.css') }}">
    <!-- UMSC admin area: users, roles, import, activity log -->
    <link rel="stylesheet" href="{{ asset('css/umsc-admin.css') }}">
    <!-- UMSC final pass: accessibility, RTL, small screens, print -->
    <link rel="stylesheet" href="{{ asset('css/umsc-polish.css') }}">
    <!-- ITEB look: fonts, white sidebar/top bar, cards, buttons (loaded last so it wins) -->
    <link rel="stylesheet" href="{{ asset('css/umsc-iteb-theme.css') }}?v={{ @filemtime(public_path('css/umsc-iteb-theme.css')) }}">
    <!-- Action required: sidebar count badges + dashboard section -->
    <link rel="stylesheet" href="{{ asset('css/umsc-action-required.css') }}?v={{ @filemtime(public_path('css/umsc-action-required.css')) }}">
    <!-- Tables: #0A3320 header, white text, curved header corners, row hover (loaded after everything else) -->
    <link rel="stylesheet" href="{{ asset('css/umsc-tables.css') }}?v={{ @filemtime(public_path('css/umsc-tables.css')) }}">
    <!-- UI refresh: one pagination, modal heads, avatars, action icons, inputs, back-to-top (loaded after everything else) -->
    <link rel="stylesheet" href="{{ asset('css/umsc-refresh.css') }}?v={{ @filemtime(public_path('css/umsc-refresh.css')) }}">
    <!-- Bottom navigation for phones/tablets + lifts bottom-pinned form bars and toasts above it (loaded last) -->
    <link rel="stylesheet" href="{{ asset('css/umsc-bottom-nav.css') }}?v={{ @filemtime(public_path('css/umsc-bottom-nav.css')) }}">
    <!-- Print reports: the sheet built by umsc-print.js (letterhead, KPI tiles, aligned tables); only applies when printing -->
    <link rel="stylesheet" href="{{ asset('css/umsc-print.css') }}?v={{ @filemtime(public_path('css/umsc-print.css')) }}" media="print">

    <meta name="csrf-token" content="{{ csrf_token() }}">

    <!-- Helpers -->
    <script src="{{ asset('assets/vendor/js/helpers.js') }}"></script>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>


    <!--! Template customizer & Theme config files MUST be included after core stylesheets and helpers.js in the <head> section -->
    <!--? Template customizer: To hide customizer set displayCustomizer value false in config.js.  -->
    {{--
  <script src="{{ asset('assets/vendor/js/template-customizer.js') }}"></script> --}}
    <!--? Config:  Mandatory theme config file contain global vars & default theme options, Set your preferred theme option in this file.  -->
    <script src="{{ asset('assets/js/config.js') }}"></script>

    <style>
        .swal2-container {
            z-index: 99999 !important;
        }

        :root {
            --primary-bg: #002208;
            --primary-text: #ffffff;
            --icon-size: 1.7rem;
        }

        .btn-close {
            background-color: var(--primary-bg) !important;
            border-radius: 0.25rem !;
            padding: 0.5rem;
        }

        .btn-close::before,
        .btn-close::after {
            filter: invert(1);
        }
    </style>
    @stack('styles')
</head>

<body class="umsc-app{{ request()->boolean('embed') ? '' : ' has-bottom-nav' }}">
    @include('layouts.page-loader')
    <a href="#main-content" class="s-skip">Skip to content</a>
