{{--
    Field wrapper used by every form control: label with required indicator, the control, validation
    error (from the server's $errors bag) and helper text, wired with aria-describedby. Inside a card the
    fields sit two to a row, as on the design canvas; wide fields (notes, long text) take the whole row.
--}}
@props(['name', 'id', 'label' => null, 'required' => false, 'help' => null, 'errorKey', 'col' => 'mb-3', 'wide' => false])
<div @class(['pmm-field', 'pmm-field-wide' => $wide, $col])>
    @if ($label)
        <x-form.label :for="$id" :required="$required">{{ $label }}</x-form.label>
    @endif
    {{ $slot }}
    <x-form.error :name="$errorKey" :id="$id.'-error'" />
    @if ($help)
        <x-form.help :id="$id.'-help'">{{ $help }}</x-form.help>
    @endif
</div>
