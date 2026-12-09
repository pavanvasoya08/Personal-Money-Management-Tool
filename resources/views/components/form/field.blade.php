{{--
    Field wrapper used by every form control: label with required indicator, the control, validation
    error (from the server's $errors bag) and helper text, wired with aria-describedby.
--}}
@props(['name', 'id', 'label' => null, 'required' => false, 'help' => null, 'errorKey', 'col' => 'mb-3'])
<div class="{{ $col }}">
    @if ($label)
        <x-form.label :for="$id" :required="$required">{{ $label }}</x-form.label>
    @endif
    {{ $slot }}
    <x-form.error :name="$errorKey" :id="$id.'-error'" />
    @if ($help)
        <x-form.help :id="$id.'-help'">{{ $help }}</x-form.help>
    @endif
</div>
