{{--
    Labelled <textarea> with validation state. The slot is the default value.
    <x-textarea id="customer-address" label="Address" name="address" rows="2" />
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
    <textarea id="{{ $id }}"
        {{ $attributes->class(['w-full', 'border-rose-400' => $error]) }}
        @if($error) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif>{{ ($errorKey ? old($errorKey) : null) ?? $slot }}</textarea>
    @if($error)
        <p id="{{ $id }}-error" class="mt-1 text-[11px] text-rose-600">{{ $error }}</p>
    @endif
</div>
