@props([
    'prefix',
    'label' => 'Date of birth',
    'required' => true,
    'col' => 6,
    'minAge' => 18,
    'maxAge' => 110,
    'suffix' => '_date_of_birth',
    'hint' => null,
])
{{-- One native date picker. It fills the three columns the controller already stores:
     {prefix}_day{suffix}, {prefix}_month{suffix}, {prefix}_year{suffix}. --}}
<x-form.field :for="$prefix . '_dob'" :label="$label" :required="$required" :hint="$hint" :col="$col">
    <div class="uf-control has-icon" data-dob>
        <i class="bx bx-calendar uf-icon" aria-hidden="true"></i>
        <input type="date" id="{{ $prefix }}_dob" class="form-control" data-draft="{{ $prefix }}_dob"
            data-rule="dob" data-min-age="{{ $minAge }}" data-max-age="{{ $maxAge }}"
            @if ($required) required @endif>
        <span class="uf-age" data-age hidden></span>
    </div>
    <input type="hidden" name="{{ $prefix }}_day{{ $suffix }}" data-dob-part="day" data-derived>
    <input type="hidden" name="{{ $prefix }}_month{{ $suffix }}" data-dob-part="month" data-derived>
    <input type="hidden" name="{{ $prefix }}_year{{ $suffix }}" data-dob-part="year" data-derived>
</x-form.field>
