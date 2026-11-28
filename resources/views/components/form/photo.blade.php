@props([
    'name',
    'label' => 'Photograph',
    'id' => null,
    'required' => false,
    'col' => 6,
    'maxMb' => 5,
    'hint' => 'Passport-size photo, JPG or PNG, up to 5 MB',
    'existing' => null,
])
@php $id = $id ?: $name; @endphp
<x-form.field :for="$id" :label="$label" :required="$required" :col="$col">
    <div class="uf-photo" data-photo data-max-mb="{{ $maxMb }}"
        @if ($existing) data-existing="{{ $existing }}" @endif>
        <input type="file" id="{{ $id }}" name="{{ $name }}" accept="image/jpeg,image/png,image/webp"
            class="uf-photo-input" data-rule="file" @if ($required) required @endif>
        <label for="{{ $id }}" class="uf-photo-drop" @if ($existing) hidden @endif>
            <i class="bx bx-cloud-upload" aria-hidden="true"></i>
            <b>Click to upload</b><span>or drag and drop</span>
            <small>{{ $hint }}</small>
        </label>
        <div class="uf-photo-preview" @unless ($existing) hidden @endunless>
            <img alt="" class="uf-photo-img" @if ($existing) src="{{ $existing }}" @endif>
            <div class="uf-photo-meta">
                <b data-photo-name>{{ $existing ? 'Current photograph' : '' }}</b>
                <small data-photo-size>{{ $existing ? 'Choose Replace to upload a new one' : '' }}</small>
                <div class="uf-photo-actions">
                    <label for="{{ $id }}" class="btn btn-sm btn-outline-secondary mb-0">Replace</label>
                    <button type="button" class="btn btn-sm btn-outline-danger" data-photo-remove
                        @if ($existing) hidden @endif>{{ $existing ? 'Keep current' : 'Remove' }}</button>
                </div>
            </div>
        </div>
    </div>
</x-form.field>
