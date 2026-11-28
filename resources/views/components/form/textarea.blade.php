@props([
    'name',
    'label' => null,
    'id' => null,
    'required' => false,
    'hint' => null,
    'col' => 12,
    'rows' => 3,
    'value' => null,
    'minLength' => null,
    'maxLength' => 1000,
    'requiredIf' => null,
    'showIf' => null,
    'placeholder' => null,
])
@php $id = $id ?: $name; @endphp
{{-- Multi-line text. With :min-length the form kit checks a minimum amount of detail
     (rule "longtext"); :max-length is enforced by the browser and shown as a live counter. --}}
<x-form.field :for="$id" :label="$label" :required="$required" :hint="$hint" :col="$col" :show-if="$showIf">
    <div class="uf-control">
        <textarea id="{{ $id }}" name="{{ $name }}" rows="{{ $rows }}" maxlength="{{ $maxLength }}"
            {{ $attributes->class(['form-control']) }}
            @if ($placeholder) placeholder="{{ $placeholder }}" @endif
            @if ($required) required @endif
            @if ($minLength) data-rule="longtext" data-min="{{ $minLength }}" @endif
            @if ($requiredIf) data-required-if="{{ $requiredIf }}" @endif>{{ $value }}</textarea>
        <small class="uf-counter text-muted" data-counter data-max="{{ $maxLength }}"></small>
    </div>
</x-form.field>
