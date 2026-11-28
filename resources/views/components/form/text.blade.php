@props([
    'name',
    'label' => null,
    'id' => null,
    'required' => false,
    'hint' => null,
    'col' => 6,
    'type' => 'text',
    'value' => null,
    'rule' => null,
    'transform' => null,
    'icon' => null,
    'requiredIf' => null,
    'country' => null,
    'idType' => null,
    'idOptional' => false,
    'showIf' => null,
])
@php $id = $id ?: $name; @endphp
<x-form.field :for="$id" :label="$label" :required="$required" :hint="$hint" :col="$col" :show-if="$showIf">
    <div class="uf-control {{ $icon ? 'has-icon' : '' }}">
        @if ($icon)<i class="bx {{ $icon }} uf-icon" aria-hidden="true"></i>@endif
        <input type="{{ $type }}" id="{{ $id }}" name="{{ $name }}" value="{{ $value }}"
            {{ $attributes->class(['form-control']) }}
            @if ($required) required @endif
            @if ($rule) data-rule="{{ $rule }}" @endif
            @if ($transform) data-transform="{{ $transform }}" @endif
            @if ($requiredIf) data-required-if="{{ $requiredIf }}" @endif
            @if ($country) data-country="{{ $country }}" @endif
            @if ($idType) data-id-type="{{ $idType }}" @endif
            @if ($idOptional) data-id-optional @endif>
    </div>
</x-form.field>
