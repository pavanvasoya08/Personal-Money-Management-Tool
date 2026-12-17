@props(['name', 'label' => null, 'value' => null, 'rows' => 3, 'required' => false, 'help' => null, 'id' => null, 'col' => 'mb-3'])
@php
    $id ??= \App\View\FormField::id($name);
    $errorKey = \App\View\FormField::errorKey($name);
    $invalid = $errors->has($errorKey);
    $describedBy = trim(($invalid ? $id.'-error ' : '').($help ? $id.'-help' : '')) ?: null;
@endphp
<x-form.field :name="$name" :id="$id" :label="$label" :required="$required" :help="$help" :error-key="$errorKey" :col="$col" :wide="true">
    <textarea {{ $attributes->merge(['id' => $id, 'name' => $name, 'rows' => $rows, 'aria-describedby' => $describedBy, 'aria-invalid' => $invalid ? 'true' : null])->class(['form-control', 'is-invalid' => $invalid]) }} @required($required)>{{ old($errorKey, $value) }}</textarea>
</x-form.field>
