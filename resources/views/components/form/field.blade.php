@props(['label' => null, 'for' => null, 'required' => false, 'hint' => null, 'col' => 6, 'showIf' => null])
{{-- Shared wrapper for every form control: label, hint and the inline message slot the
     form kit (public/js/umsc-form-kit.js) fills during live validation. --}}
<div {{ $attributes->class(['col-12', "col-md-{$col}", 'uf-field', 'is-required' => $required]) }} data-field
    @if ($showIf) data-show-if="{{ $showIf }}" hidden @endif>
    @if ($label)
        <label class="form-label" @if ($for) for="{{ $for }}" @endif><span class="uf-label-text">{{ $label }}</span></label>
    @endif
    {{ $slot }}
    @if ($hint)
        <div class="uf-hint">{{ $hint }}</div>
    @endif
    <div class="uf-error" role="alert" aria-live="polite"></div>
</div>
