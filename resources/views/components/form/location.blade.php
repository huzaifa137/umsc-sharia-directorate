@props([
    'prefix' => 'loc',
    'fields' => [],
    'required' => true,
    'col' => 4,
    'requiredIf' => null,
    'span' => 12,
])
@php
    $levels = [
        'district' => 'District',
        'county' => 'County / Municipality',
        'sub_county' => 'Sub county',
        'parish' => 'Parish / Ward',
        'village' => 'Village (LC1 / Zone)',
    ];
@endphp
{{-- Cascading Uganda location picker: district > county > sub county > parish > village.
     Pass only the levels you need, mapped to the input names to post:
     :fields="['district' => 'groom_district', 'county' => 'groom_county']" --}}
<div class="col-12 col-md-{{ $span }}" data-location="{{ $prefix }}">
    <div class="row g-3">
        @foreach ($levels as $level => $label)
            @continue(!isset($fields[$level]))
            <x-form.field :for="$prefix . '_' . $level" :label="$label" :required="$required" :col="$col">
                <select id="{{ $prefix }}_{{ $level }}" name="{{ $fields[$level] }}" class="form-select uf-search"
                    data-level="{{ $level }}" data-placeholder="Select {{ strtolower($label) }}"
                    @if ($required) required @endif
                    @if ($requiredIf) data-required-if="{{ $requiredIf }}" @endif
                    @if ($level !== 'district') disabled @endif>
                    <option value="">{{ $level === 'district' ? 'Loading...' : 'Select ' . strtolower($label) }}</option>
                </select>
            </x-form.field>
        @endforeach
    </div>
</div>
