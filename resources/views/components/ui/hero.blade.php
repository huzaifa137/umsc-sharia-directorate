@props(['title', 'icon' => 'bx-group', 'lede' => null, 'crumbs' => [], 'stats' => [], 'color' => null])
{{--
    Page banner shared with the recycle bin, drafts and application lists (public/css/umsc-module-list.css).
    <x-ui.hero title="Users" icon="bx-group" lede="..." :crumbs="['Dashboard' => route(..), 'Users' => null]"
               :stats="[['label' => 'Accounts', 'value' => 12, 'icon' => 'bx-group', 'tone' => 'all', 'href' => url]]">
        <a class="ml-btn ml-btn--gold">Primary action</a> <a class="ml-btn">Secondary</a>
    </x-ui.hero>
    color: optional module accent (e.g. '#8a5a9e'); sets --mod on the banner so the page below can use it
    stat tone: all | green | amber | red
--}}
@once
    <link rel="stylesheet" href="{{ asset('css/umsc-module-list.css') }}?v={{ @filemtime(public_path('css/umsc-module-list.css')) }}">
@endonce
<div class="ml"@if ($color) style="--mod: {{ $color }}"@endif>
    <section class="ml-hero" aria-label="{{ $title }}">
        <div class="ml-hero-grid">
            <div>
                @if ($crumbs)
                    <nav class="ml-crumbs" aria-label="Breadcrumb">
                        @foreach ($crumbs as $label => $href)
                            @if ($href)<a href="{{ $href }}">{{ $label }}</a><i class="bx bx-chevron-right" aria-hidden="true"></i>@else<span>{{ $label }}</span>@endif
                        @endforeach
                    </nav>
                @endif
                <h1 class="ml-title"><i class="bx {{ $icon }} ml-title-ico" aria-hidden="true"></i>{{ $title }}</h1>
                @if ($lede)<p class="ml-lede">{{ $lede }}</p>@endif
                @if (!$slot->isEmpty())<div class="ml-hero-actions">{{ $slot }}</div>@endif
            </div>

            @if ($stats)
                <div class="ml-stats">
                    @foreach ($stats as $s)
                        @php $tag = !empty($s['href']) ? 'a' : 'div'; @endphp
                        <{{ $tag }} @if ($tag === 'a') href="{{ $s['href'] }}" @endif class="ml-stat {{ !empty($s['on']) ? 'is-on' : '' }}" style="text-decoration:none">
                            <i class="bx {{ $s['icon'] ?? 'bx-group' }} ml-stat-ico t-{{ $s['tone'] ?? 'all' }}" aria-hidden="true"></i>
                            <div><b>{{ is_numeric($s['value']) ? number_format($s['value']) : $s['value'] }}</b><span>{{ $s['label'] }}</span></div>
                        </{{ $tag }}>
                    @endforeach
                </div>
            @endif
        </div>
    </section>
</div>
