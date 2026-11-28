@props([
    'name',
    'label' => 'Telephone number',
    'id' => null,
    'required' => false,
    'col' => 6,
    'countries' => [],
    'defaultIso' => 'UG',
    'hint' => null,
    'showIf' => null,
])
@php $id = $id ?: $name; @endphp
{{-- Country code + local number. The hidden input named $name carries the combined
     value (for example +256772123456); the two visible controls have no name. --}}
<x-form.field :for="$id . '_number'" :label="$label" :required="$required" :hint="$hint" :col="$col" :show-if="$showIf">
    <div class="uf-phone" data-phone>
        <select class="form-select uf-search uf-phone-code" data-draft="{{ $name }}_code" aria-label="Country code">
            @foreach ($countries as $c)
                <option value="{{ $c->calling_code }}" data-iso="{{ $c->iso_3166_2 }}" title="{{ $c->name }}"
                    @selected($c->iso_3166_2 === $defaultIso)>{{ $c->name }} (+{{ $c->calling_code }})</option>
            @endforeach
        </select>
        <input type="tel" id="{{ $id }}_number" class="form-control" inputmode="numeric" autocomplete="off"
            placeholder="772 123456" maxlength="20" data-rule="phone" data-draft="{{ $name }}_number"
            @if ($required) required @endif>
    </div>
    <input type="hidden" id="{{ $id }}" name="{{ $name }}" data-derived>
</x-form.field>
