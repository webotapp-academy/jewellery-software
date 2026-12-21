{{--
    Labelled <select> with validation state. Options go in the slot.
    <x-select id="item-branch" label="Branch" name="branch_id" required>...</x-select>
--}}
@props(['label', 'id', 'scope' => null, 'labelClass' => 'block text-[11px] font-medium text-slate-600 mb-1'])
@php
    $name = $attributes->get('name');
    // On pages with several forms sharing field names, only the submitted form (hidden _form) shows its errors and old input.
    $errorKey = $name && (! $scope || old('_form') === $scope) ? str_replace(['[]', '[', ']'], ['', '.', ''], $name) : null;
    $error = $errorKey ? $errors->first($errorKey) : null;
@endphp
<div>
    <label for="{{ $id }}" class="{{ $labelClass }}">{{ $label }}@if($attributes->has('required'))<span class="text-rose-600" aria-hidden="true"> *</span>@endif</label>
    <select id="{{ $id }}"
        {{ $attributes->class(['w-full', 'border-rose-400' => $error]) }}
        @if($error) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif>
        {{ $slot }}
    </select>
    @if($error)
        <p id="{{ $id }}-error" class="mt-1 text-[11px] text-rose-600">{{ $error }}</p>
    @endif
</div>
