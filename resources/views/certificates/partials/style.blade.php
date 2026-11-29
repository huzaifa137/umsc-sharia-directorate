{{-- Fonts, stylesheet and page size. The page size makes the browser's own
     Print produce an exact A4 sheet with no margins or headers. --}}
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link
    href="https://fonts.googleapis.com/css2?family=Amiri:wght@400;700&family=IBM+Plex+Sans:wght@400;500;600&family=Noto+Serif:wght@600;700&family=Tinos:ital,wght@0,400;0,700;1,400;1,700&family=Source+Serif+4:ital,opsz,wght@0,8..60,400;0,8..60,500;0,8..60,600;0,8..60,700;1,8..60,400;1,8..60,500;1,8..60,600&display=swap"
    rel="stylesheet">
<link rel="stylesheet" href="{{ asset('css/umsc-certificate.css') }}?v={{ @filemtime(public_path('css/umsc-certificate.css')) }}">
@if (!empty($nikah))
    {{-- Certificate of Marriage: the approved artwork layout (design-unit positioning). --}}
    <link rel="stylesheet" href="{{ asset('css/umsc-certificate-nikah.css') }}?v={{ @filemtime(public_path('css/umsc-certificate-nikah.css')) }}">
@endif
@if (!empty($inheritance))
    {{-- Certificate of Inheritance: the approved artwork layout (design-unit positioning). --}}
    <link rel="stylesheet" href="{{ asset('css/umsc-certificate-inheritance.css') }}">
@endif
@if (!empty($divorce))
    {{-- Certificate of Divorce: the approved artwork layout (design-unit positioning). --}}
    <link rel="stylesheet" href="{{ asset('css/umsc-certificate-divorce.css') }}">
@endif
@if (!empty($guardianship))
    {{-- Certificate of Guardianship: large-type artwork layout (design-unit positioning). --}}
    <link rel="stylesheet" href="{{ asset('css/umsc-certificate-guardianship.css') }}">
@endif
<style>
    @page { size: A4 {{ ($orientation ?? 'landscape') === 'portrait' ? 'portrait' : 'landscape' }}; margin: 0; }
</style>
