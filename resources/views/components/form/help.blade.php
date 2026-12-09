@props(['id' => null])
<div {{ $attributes->class('form-text') }} @if ($id) id="{{ $id }}" @endif>{{ $slot }}</div>
