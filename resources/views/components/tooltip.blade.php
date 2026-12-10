{{-- Tooltip on keyboard focus and hover. The text is also exposed to screen readers. --}}
@props(['text', 'placement' => 'top'])
<span {{ $attributes }} tabindex="0" data-bs-toggle="tooltip" data-bs-placement="{{ $placement }}" data-bs-title="{{ $text }}" aria-label="{{ $text }}">{{ $slot }}</span>
