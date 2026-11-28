@props([
    'name',
    'label' => 'Document',
    'id' => null,
    'required' => false,
    'col' => 6,
    'maxMb' => 5,
    'hint' => 'PDF, JPG or PNG, up to 5 MB',
    'existing' => null,
    'showIf' => null,
])
@php $id = $id ?: $name; @endphp
{{-- A supporting document (PDF or photo). Unlike <x-form.photo> it accepts PDFs and shows a file chip
     instead of an image preview. Pass :existing with the stored file's URL when editing so the officer can
     open the current document and only upload a new one to replace it. The "doc" rule is registered by
     public/js/umsc-inheritance-form.js. --}}
<x-form.field :for="$id" :label="$label" :required="$required" :hint="$hint" :col="$col" :show-if="$showIf">
    <div class="uf-doc" data-doc data-max-mb="{{ $maxMb }}">
        <input type="file" id="{{ $id }}" name="{{ $name }}" class="form-control" data-rule="doc"
            accept=".pdf,application/pdf,image/jpeg,image/png" @if ($required) required @endif>
        <div class="uf-doc-chip" data-doc-chip hidden>
            <i class="bx bx-file" aria-hidden="true"></i>
            <span><b data-doc-name></b><small data-doc-size></small></span>
        </div>
        @if ($existing)
            <div class="uf-doc-current">
                <i class="bx bx-paperclip" aria-hidden="true"></i>
                <a href="{{ $existing }}" data-docview="file" data-docview-title="Current document">View the current document</a>
                <small>Choose a file above only if you want to replace it.</small>
            </div>
        @endif
    </div>
</x-form.field>
