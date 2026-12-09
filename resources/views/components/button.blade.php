{{--
    Button or link styled as a button.
    variant: primary | default (secondary) | outline-primary | outline-danger | danger | success | plain
    size: sm | lg; icon: a Bootstrap Icons class; href renders <a> (unless disabled);
    loading shows a spinner and disables the button; icon-only buttons need :label for screen readers.
--}}
@props([
    'variant' => 'primary',
    'size' => null,
    'icon' => null,
    'href' => null,
    'type' => 'button',
    'loading' => false,
    'disabled' => false,
    'iconOnly' => false,
    'label' => null,
])
@php
    $classes = ['btn', 'btn-'.$variant, $size ? 'btn-'.$size : null, $iconOnly ? 'btn-icon' : null];
    $text = $label ?? trim(strip_tags((string) $slot));
@endphp
@if ($href && ! $disabled && ! $loading)
    <a href="{{ $href }}" {{ $attributes->class($classes) }} @if ($iconOnly) title="{{ $text }}" @endif>
        @if ($icon)<i class="bi {{ $icon }}" aria-hidden="true"></i>@endif
        @if ($iconOnly)<span class="visually-hidden">{{ $text }}</span>@else<span>{{ $slot }}</span>@endif
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }} @disabled($disabled || $loading) @if ($loading) aria-busy="true" @endif @if ($iconOnly) title="{{ $text }}" @endif>
        @if ($loading)
            <span class="spinner-border" role="status" aria-hidden="true"></span>
        @elseif ($icon)
            <i class="bi {{ $icon }}" aria-hidden="true"></i>
        @endif
        @if ($iconOnly)<span class="visually-hidden">{{ $text }}</span>@else<span>{{ $slot }}</span>@endif
    </button>
@endif
