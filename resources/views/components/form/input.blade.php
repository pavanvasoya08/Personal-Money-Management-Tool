{{--
    Text-like input. type: text | email | number | password | date | datetime-local | time | tel | search.
    Dates and times are entered in the user's own timezone and converted to UTC by the server
    (App\Support\UserTime). Passwords get a show/hide toggle and are never refilled from old input.
--}}
@props([
    'name',
    'label' => null,
    'type' => 'text',
    'value' => null,
    'required' => false,
    'help' => null,
    'id' => null,
    'col' => 'mb-3', 'wide' => false,
    'size' => null,
])
@php
    $id ??= \App\View\FormField::id($name);
    $errorKey = \App\View\FormField::errorKey($name);
    $invalid = $errors->has($errorKey);
    $describedBy = trim(($invalid ? $id.'-error ' : '').($help ? $id.'-help' : '')) ?: null;
    $current = $type === 'password' ? null : old($errorKey, $value);
    $control = $attributes->merge([
        'id' => $id,
        'name' => $name,
        'type' => $type,
        'aria-describedby' => $describedBy,
        'aria-invalid' => $invalid ? 'true' : null,
    ])->class(['form-control', 'form-control-'.$size => $size, 'is-invalid' => $invalid]);
@endphp
<x-form.field :name="$name" :id="$id" :label="$label" :required="$required" :help="$help" :error-key="$errorKey" :col="$col" :wide="$wide || ($type ?? null) === 'file'">
    @if ($type === 'password')
        <div class="input-group">
            <input {{ $control }} @required($required)>
            <button class="btn btn-default" type="button" data-toggle-password="{{ $id }}" aria-label="Show password" aria-pressed="false"><i class="icon-eye" aria-hidden="true"></i></button>
        </div>
    @else
        <input {{ $control }} value="{{ $current }}" @required($required)>
    @endif
</x-form.field>
