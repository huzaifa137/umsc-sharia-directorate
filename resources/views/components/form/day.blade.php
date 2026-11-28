@props([
    'name',
    'label' => null,
    'id' => null,
    'required' => false,
    'hint' => null,
    'col' => 6,
    'notFuture' => true,
    'after' => null,
    'afterLabel' => null,
    'requiredIf' => null,
    'showIf' => null,
    'minYear' => null,
    'minAge' => null,
])
@php $id = $id ?: $name; @endphp
{{-- A plain calendar date stored as one YYYY-MM-DD column (unlike <x-form.date>, which is a
     date of birth split into day/month/year). :after="#other_date" makes this date unable to
     fall before another date field; :after-label names it in the error message. --}}
<x-form.field :for="$id" :label="$label" :required="$required" :hint="$hint" :col="$col" :show-if="$showIf">
    <div class="uf-control has-icon">
        <i class="bx bx-calendar uf-icon" aria-hidden="true"></i>
        <input type="date" id="{{ $id }}" name="{{ $name }}" data-rule="date"
            {{ $attributes->class(['form-control']) }}
            @if ($notFuture) data-not-future="1" max="{{ now()->format('Y-m-d') }}" @endif
            @if ($minYear) data-min-year="{{ $minYear }}" @endif
            @if ($minAge) data-min-age="{{ $minAge }}" @endif
            @if ($after) data-after="{{ $after }}" @endif
            @if ($afterLabel) data-after-label="{{ $afterLabel }}" @endif
            @if ($required) required @endif
            @if ($requiredIf) data-required-if="{{ $requiredIf }}" @endif>
    </div>
</x-form.field>
