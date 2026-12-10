@props(['label' => 'Loading', 'size' => null])
<span {{ $attributes->class(['spinner-border', 'spinner-border-sm' => $size === 'sm']) }} role="status"><span class="visually-hidden">{{ $label }}</span></span>
