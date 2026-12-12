{{--
    One-time code entry: six digit boxes filling one "code" field (resources/js/modules/otp.js). Works with
    a keyboard, screen readers (a labelled fieldset) and paste. Without JavaScript the single field is used.
--}}
@props(['name' => 'code', 'length' => 6, 'label' => 'Verification code', 'disabled' => false])
@php $invalid = $errors->has($name); @endphp
<fieldset class="mb-3" @disabled($disabled)>
    <legend class="form-label">{{ $label }}</legend>
    <div class="pmm-otp mb-2" data-otp>
        @for ($i = 0; $i < $length; $i++)
            <input class="form-control @if ($invalid) is-invalid @endif" data-otp-digit inputmode="numeric" maxlength="1" pattern="[0-9]" aria-label="Digit {{ $i + 1 }} of {{ $length }}" autocomplete="{{ $i === 0 ? 'one-time-code' : 'off' }}" @if ($i === 0) autofocus @endif>
        @endfor
        <input type="text" name="{{ $name }}" class="form-control pmm-otp-fallback @if ($invalid) is-invalid @endif" data-otp-value inputmode="numeric" autocomplete="one-time-code" maxlength="{{ $length }}" pattern="[0-9]{{ '{'.$length.'}' }}" aria-label="{{ $label }}" @if ($invalid) aria-invalid="true" aria-describedby="{{ $name }}-error" @endif>
    </div>
    <x-form.error :name="$name" />
</fieldset>
