<!-- Footer -->
<footer class="content-footer footer bg-footer-theme">
    <div class="container-fluid d-flex justify-content-center align-items-center py-2">
        <div class="text-center">
            &copy;
            <script>
                document.write(new Date().getFullYear());
            </script> {{ Helper::app_name() }} - DIRECTORATE OF SHARIA.
        </div>
    </div>
</footer>


<!-- / Footer -->

<div class="content-backdrop fade"></div>
</div>
<!-- Content wrapper -->
</div>
<!-- / Layout page -->
</div>

<!-- Overlay -->
<div class="layout-overlay layout-menu-toggle"></div>

<!-- Drag Target Area To SlideIn Menu On Small Screens -->
<div class="drag-target"></div>
</div>
<!-- / Layout wrapper -->

<!-- Core JS -->
<!-- build:js assets/vendor/js/core.js -->
<script src="{{ asset('assets/vendor/libs/jquery/jquery.js') }}"></script>
<script src="{{ asset('assets/vendor/libs/popper/popper.js') }}"></script>
<script src="{{ asset('assets/vendor/js/bootstrap.js') }}"></script>
<script src="{{ asset('assets/vendor/libs/perfect-scrollbar/perfect-scrollbar.js') }}"></script>
<script src="{{ asset('assets/vendor/libs/hammer/hammer.js') }}"></script>
<script src="{{ asset('assets/vendor/libs/typeahead-js/typeahead.js') }}"></script>

<script src="{{ asset('assets/vendor/js/menu.js') }}"></script>
<!-- endbuild -->

<!-- Main JS -->
<script src="{{ asset('assets/js/main.js') }}"></script>

<!-- UMSC staff shell behaviour: search palette, language, notifications, logout -->
<script src="{{ asset('js/umsc-app.js') }}"></script>
<script src="{{ asset('js/umsc-ui.js') }}"></script>

{{-- Laravel flash messages and validation errors become SweetAlert toasts (umsc-ui.js reads data-ui-flash) --}}
@foreach (['success' => 'success', 'status' => 'success', 'error' => 'error', 'warning' => 'warning', 'info' => 'info', 'message' => 'info'] as $flashKey => $flashTone)
    @if (is_string(session($flashKey)) && session($flashKey) !== '')
        <div data-ui-flash="{{ $flashTone }}" hidden>{{ session($flashKey) }}</div>
    @endif
@endforeach
@if (isset($errors) && $errors->any())
    <div data-ui-flash="error" hidden>{{ $errors->first() }}</div>
@endif

<script src="{{ asset('js/umsc-refresh.js') }}?v={{ @filemtime(public_path('js/umsc-refresh.js')) }}"></script>
<script src="{{ asset('js/umsc-bottom-nav.js') }}?v={{ @filemtime(public_path('js/umsc-bottom-nav.js')) }}"></script>
<script src="{{ asset('js/umsc-print.js') }}?v={{ @filemtime(public_path('js/umsc-print.js')) }}"></script>

@stack('scripts')

</body>

</html>
