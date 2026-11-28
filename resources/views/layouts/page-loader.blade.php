{{-- Global loader: overlay for saves/submits/deletes/page changes, plus a top progress bar.
     The markup is created by public/js/umsc-loader.js. Use it from any page:
       UMSCLoader.show('Saving...'); ... UMSCLoader.hide(token);
     Native forms, jQuery $.ajax and fetch writes, and internal links are handled automatically.
     Opt out with data-no-loader on a link/form, or `loader: false` in $.ajax / fetch options. --}}
<link rel="stylesheet" href="{{ asset('css/umsc-loader.css') }}?v={{ @filemtime(public_path('css/umsc-loader.css')) }}">
<script src="{{ asset('js/umsc-loader.js') }}?v={{ @filemtime(public_path('js/umsc-loader.js')) }}"></script>

{{-- In-page document viewer: certificates, print pages and uploaded files open over the current page, never in a new tab. --}}
<link rel="stylesheet" href="{{ asset('css/umsc-docview.css') }}?v={{ @filemtime(public_path('css/umsc-docview.css')) }}">
<script src="{{ asset('js/umsc-docview.js') }}?v={{ @filemtime(public_path('js/umsc-docview.js')) }}" defer></script>
