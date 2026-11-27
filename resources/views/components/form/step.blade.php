@props(['n', 'title'])
{{-- One wizard step. Holds one or more <x-form.section> cards. --}}
<div class="uf-panel" data-step="{{ $n }}" data-title="{{ $title }}" hidden>
    {{ $slot }}
</div>
