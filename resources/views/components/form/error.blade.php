{{-- Validation message for one field, taken from the server-side $errors bag. --}}
@props(['name', 'id' => null])
@error($name)
    <div {{ $attributes->class('invalid-feedback d-block') }} @if ($id) id="{{ $id }}" @endif>
        <i class="icon-circle-alert me-1" aria-hidden="true"></i>{{ $message }}
    </div>
@enderror
