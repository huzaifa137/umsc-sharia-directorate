@props([
    'name',
    'label' => null,
    'id' => null,
    'options' => [],
    'placeholder' => 'Select an option',
    'required' => false,
    'hint' => null,
    'col' => 6,
    'searchable' => false,
    'addable' => false,
    'value' => null,
    'requiredIf' => null,
    'addLabel' => 'Not listed, add new',
    'flags' => false,
    'showIf' => null,
])
@php
    $id = $id ?: $name;
    $isList = is_array($options) ? array_is_list($options) : false;
@endphp
<x-form.field :for="$id" :label="$label" :required="$required" :hint="$hint" :col="$col" :show-if="$showIf">
    <select id="{{ $id }}" name="{{ $name }}"
        {{ $attributes->class(['form-select', 'uf-search' => $searchable]) }}
        data-placeholder="{{ $placeholder }}"
        @if ($flags) data-flags="value" @endif
        @if ($required) required @endif
        @if ($addable) data-addable @endif
        @if ($requiredIf) data-required-if="{{ $requiredIf }}" @endif>
        <option value="">{{ $placeholder }}</option>
        @foreach ($options as $key => $text)
            @php $val = $isList ? $text : $key; @endphp
            <option value="{{ $val }}" @selected((string) $val === (string) $value)>{{ $text }}</option>
        @endforeach
        {{ $slot }}
        @if ($addable)
            <option value="__new__">+ {{ $addLabel }}</option>
        @endif
    </select>
    @if ($addable)
        <input type="text" class="form-control mt-2 d-none" data-addnew="{{ $id }}" data-draft="{{ $name }}__new"
            placeholder="Type it here" autocomplete="off">
    @endif
</x-form.field>
