{{-- Checkbox, radio button or toggle switch (type="switch"). --}}
@props(['name', 'label', 'type' => 'checkbox', 'value' => '1', 'checked' => false, 'help' => null, 'id' => null])
@php
    $id ??= \App\View\FormField::id($name.($type === 'radio' ? '-'.$value : ''));
    $errorKey = \App\View\FormField::errorKey($name);
    $isChecked = old() ? (string) old($errorKey) === (string) $value || (is_array(old($errorKey)) && in_array($value, old($errorKey))) : $checked;
@endphp
<div class="form-check {{ $type === 'switch' ? 'form-switch' : '' }} mb-2">
    <input {{ $attributes->merge(['id' => $id, 'name' => $name, 'value' => $value, 'type' => $type === 'switch' ? 'checkbox' : $type])->class(['form-check-input', 'is-invalid' => $errors->has($errorKey)]) }} @if ($type === 'switch') role="switch" @endif @checked($isChecked)>
    <label class="form-check-label" for="{{ $id }}">{{ $label }}</label>
    @if ($help)<div class="form-text mt-0">{{ $help }}</div>@endif
    <x-form.error :name="$errorKey" />
</div>
