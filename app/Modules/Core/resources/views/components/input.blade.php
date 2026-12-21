{{--
    Labelled form input with validation state.
    <x-input id="item-gross" label="Gross weight (g)" name="gross_weight" type="number" step="0.001" required />
    Every other attribute goes to the <input>. Old input is restored after a failed submit.
    scope="voucher" ties errors and old input to a form carrying <input type="hidden" name="_form" value="voucher">.
    hint="At least 6 characters" adds help text read out with the field.
--}}
@props(['label', 'id', 'scope' => null, 'hint' => null, 'labelClass' => 'block text-[11px] font-medium text-slate-600 mb-1'])
@php
    $name = $attributes->get('name');
    // On pages with several forms sharing field names, only the submitted form (hidden _form) shows its errors and old input.
    $errorKey = $name && (! $scope || old('_form') === $scope) ? str_replace(['[]', '[', ']'], ['', '.', ''], $name) : null;
    $error = $errorKey ? $errors->first($errorKey) : null;
    $type = $attributes->get('type', 'text');
    $value = $errorKey && $type !== 'password' ? old($errorKey, $attributes->get('value')) : $attributes->get('value');
    $describedBy = trim(($hint ? $id.'-hint ' : '').($error ? $id.'-error' : ''));
@endphp
<div>
    <label for="{{ $id }}" class="{{ $labelClass }}">{{ $label }}@if($attributes->has('required'))<span class="text-rose-600" aria-hidden="true"> *</span>@endif</label>
    <input id="{{ $id }}" type="{{ $type }}"
        {{ $attributes->except(['type', 'value'])->class(['w-full', 'border-rose-400' => $error]) }}
        {{-- value="{{ ... }}" on <x-input> arrives already escaped; e(.., false) keeps it from being escaped twice, like Laravel's own attribute bag. --}}
        @if(! is_null($value)) value="{!! e($value, false) !!}" @endif
        @if($error) aria-invalid="true" @endif
        @if($describedBy) aria-describedby="{{ $describedBy }}" @endif>
    @if($hint)
        <p id="{{ $id }}-hint" class="mt-1 text-[11px] text-slate-500">{{ $hint }}</p>
    @endif
    @if($error)
        <p id="{{ $id }}-error" class="mt-1 text-[11px] text-rose-600">{{ $error }}</p>
    @endif
</div>
