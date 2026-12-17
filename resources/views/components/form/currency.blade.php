{{--
    INR amount input (₹ prefix, two decimals). Grouping is shown on blur for readability; commas are
    removed before submit and the server validates and stores the exact decimal (DECIMAL(15,2)).
--}}
@props(['name', 'label' => 'Amount', 'value' => null, 'required' => false, 'help' => null, 'id' => null, 'col' => 'mb-3', 'wide' => false])
@php
    $id ??= \App\View\FormField::id($name);
    $errorKey = \App\View\FormField::errorKey($name);
    $invalid = $errors->has($errorKey);
    $describedBy = trim(($invalid ? $id.'-error ' : '').($help ? $id.'-help' : '')) ?: null;
@endphp
<x-form.field :name="$name" :id="$id" :label="$label" :required="$required" :help="$help" :error-key="$errorKey" :col="$col" :wide="$wide">
    <div class="input-group">
        <span class="input-group-text" aria-hidden="true">₹</span>
        <input {{ $attributes->merge(['id' => $id, 'name' => $name, 'type' => 'text', 'inputmode' => 'decimal', 'autocomplete' => 'off', 'placeholder' => '0.00', 'aria-describedby' => $describedBy, 'aria-invalid' => $invalid ? 'true' : null])->class(['form-control text-end', 'is-invalid' => $invalid]) }} value="{{ old($errorKey, $value) }}" data-currency @required($required)>
    </div>
</x-form.field>
