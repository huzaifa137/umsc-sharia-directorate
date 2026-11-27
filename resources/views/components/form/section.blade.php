@props(['title', 'subtitle' => null, 'icon' => 'bx-detail'])
<section {{ $attributes->class(['uf-card']) }} data-section data-title="{{ $title }}">
    <header class="uf-card-head">
        <span class="uf-card-icon"><i class="bx {{ $icon }}" aria-hidden="true"></i></span>
        <div class="uf-card-titles">
            <h2>{{ $title }}</h2>
            @if ($subtitle)<p>{{ $subtitle }}</p>@endif
        </div>
        <span class="uf-card-count" data-section-count></span>
    </header>
    <div class="uf-card-body">
        <div class="row g-3">{{ $slot }}</div>
    </div>
</section>
