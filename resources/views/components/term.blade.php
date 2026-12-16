{{-- A (?) next to a money word with its meaning on hover, focus and for screen readers (UX-013; App\View\Terms). --}}
@props(['name'])
@php $meaning = \App\View\Terms::meaning($name); @endphp
@if ($meaning !== '')
    <x-tooltip :text="$meaning" class="pmm-term"><i class="icon-circle-help" aria-hidden="true"></i></x-tooltip>
@endif
