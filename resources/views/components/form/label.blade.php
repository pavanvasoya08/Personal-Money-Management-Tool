@props(['for' => null, 'required' => false])
<label {{ $attributes->class('form-label') }} @if ($for) for="{{ $for }}" @endif>{{ $slot }}@if ($required)<span class="pmm-required" aria-hidden="true">*</span><span class="visually-hidden"> (required)</span>@endif</label>
